<?php

declare(strict_types=1);

namespace App\Data\Ingest;

use App\Data\Fuente;
use App\Data\Resultado;
use App\Services\AlertThresholdService;
use App\Support\AlertRuleRegistry;
use Illuminate\Support\Facades\DB;
use Throwable;

class Diagnostico
{
    protected AlertThresholdService $thresholdService;

    public function __construct(?AlertThresholdService $thresholdService = null)
    {
        $this->thresholdService = $thresholdService ?? app(AlertThresholdService::class);
    }

    /**
     * Busca nodos por id, nombre corto o largo.
     */
    public function buscar(string $termino, int $limit = 20): Resultado
    {
        $limit = max(1, min(50, $limit));
        $termino = trim($termino);

        $params = [
            'termino' => $termino,
            'limit' => $limit,
        ];

        return Fuente::recordar('buscar_nodos', $params, 60, function () use ($termino, $limit) {
            $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $termino).'%';

            $driver = DB::connection('ingesta')->getDriverName();
            $likeOp = $driver === 'pgsql' ? 'ilike' : 'like';

            $items = DB::connection('ingesta')
                ->table('api_nodes')
                ->select([
                    'id',
                    'short_name',
                    'long_name',
                    'role',
                    'hw_model',
                    'firmware',
                    'province',
                    'last_seen',
                    'is_gateway',
                    'is_router',
                ])
                ->where(function ($q) use ($like, $likeOp) {
                    $q->where('id', $likeOp, $like)
                        ->orWhere('short_name', $likeOp, $like)
                        ->orWhere('long_name', $likeOp, $like);
                })
                ->orderByDesc('last_seen')
                ->limit($limit)
                ->get()
                ->toArray();

            return [
                'count' => count($items),
                'items' => $items,
            ];
        });
    }

    /**
     * Genera el diagnóstico completo de un nodo para la herramienta "Revisa tu nodo".
     */
    public function obtenerDiagnostico(string $nodeId): Resultado
    {
        $nodeId = self::normalizarId($nodeId);

        return Fuente::recordar("diagnostico:{$nodeId}", ['id' => $nodeId], 300, function () use ($nodeId) {
            // 1. Datos básicos del nodo
            $node = DB::connection('ingesta')
                ->table('api_nodes')
                ->where('id', $nodeId)
                ->first();

            if (! $node) {
                return null;
            }

            // 2. Intervalos de emisión
            $intervalos = DB::connection('ingesta')
                ->table('api_node_intervals')
                ->where('node_id', $nodeId)
                ->get()
                ->map(fn ($r) => (array) $r)
                ->toArray();

            // 3. Histórico de batería (7 días)
            $bateria = DB::connection('ingesta')
                ->table('api_node_battery_daily')
                ->where('node_id', $nodeId)
                ->orderBy('day', 'asc')
                ->get()
                ->map(fn ($r) => (array) $r)
                ->toArray();

            // 4. Reinicios diarios (7 días)
            $reinicios = DB::connection('ingesta')
                ->table('api_node_reboots_daily')
                ->where('node_id', $nodeId)
                ->orderBy('day', 'asc')
                ->get()
                ->map(fn ($r) => (array) $r)
                ->toArray();

            // 5. Análisis de hallazgos y salud del nodo con umbrales dinámicos por rol
            $hallazgos = [];
            $rol = (string) ($node->role ?? '');

            $hopCritical = (int) $this->thresholdService->getForRole($rol, 'hop_limit_critical', 7.0);
            $hopWarning = (int) $this->thresholdService->getForRole($rol, 'hop_limit_warning', 6.0);
            $hopRec = (int) $this->thresholdService->getForRole($rol, 'hop_limit_recommended', 3.0);

            $nodeinfoMin = $this->thresholdService->getForRole($rol, 'nodeinfo_interval_min_s', 43200.0);
            $nodeinfoRec = $this->thresholdService->getForRole($rol, 'nodeinfo_interval_recommended_s', 259200.0);
            $nodeinfoRecHours = (int) round($nodeinfoRec / 3600);

            $telemetryMin = $this->thresholdService->getForRole($rol, 'telemetry_interval_min_s', 3600.0);
            $telemetryRec = $this->thresholdService->getForRole($rol, 'telemetry_interval_recommended_s', 7200.0);
            $telemetryMinHours = round($telemetryMin / 3600, 1);
            $telemetryRecHours = round($telemetryRec / 3600, 1);

            $envMin = $this->thresholdService->getForRole($rol, 'environment_interval_min_s', 7200.0);
            $envRec = $this->thresholdService->getForRole($rol, 'environment_interval_recommended_s', 14400.0);
            $envRecHours = round($envRec / 3600, 1);

            $posMin = $this->thresholdService->getForRole($rol, 'position_interval_min_s', 43200.0);
            $posRec = $this->thresholdService->getForRole($rol, 'position_interval_recommended_s', 259200.0);
            $posRecHours = round($posRec / 3600, 1);

            $rebootsWeeklyWarn = (int) $this->thresholdService->getForRole($rol, 'reboots_weekly_warning', 7.0);
            $batteryWarnPct = $this->thresholdService->getForRole($rol, 'battery_warning_pct', 25.0);
            $batteryDaysWarn = (int) $this->thresholdService->getForRole($rol, 'battery_low_days_7d', 2.0);

            // A) Límite de saltos (solo si hops-high está activa)
            $hopLimit = $node->hop_start_last !== null ? (int) $node->hop_start_last : null;
            if (AlertRuleRegistry::isEnabled('hops-high', $this->thresholdService)) {
                if ($hopLimit !== null && $hopLimit >= $hopCritical) {
                    $hallazgos[] = [
                        'clave' => 'saltos_excesivos',
                        'severidad' => 'critico',
                        'titulo' => 'Límite de saltos excesivo ('.$hopLimit.')',
                        'descripcion' => 'Tu nodo tiene configurado un límite de saltos superior o igual a '.$hopCritical.', lo que propaga paquetes innecesariamente por toda Andalucía saturando el canal de radio. Se recomienda configurarlo en '.$hopRec.' saltos.',
                    ];
                } elseif ($hopLimit !== null && $hopLimit >= $hopWarning) {
                    $hallazgos[] = [
                        'clave' => 'saltos_altos',
                        'severidad' => 'aviso',
                        'titulo' => 'Límite de saltos mayor al estándar ('.$hopLimit.')',
                        'descripcion' => 'Tu nodo emite con '.$hopLimit.' saltos. El estándar de la red es '.$hopRec.' saltos, salvo en zonas remotas o aisladas.',
                    ];
                }
            }

            // B) Intervalos rápidos (solo si config-intervals está activa)
            if (AlertRuleRegistry::isEnabled('config-intervals', $this->thresholdService)) {
                foreach ($intervalos as $inv) {
                    $portnum = $inv['portnum'] ?? '';
                    $mediana = $inv['median_interval_s'] !== null ? (float) $inv['median_interval_s'] : null;

                    if ($portnum === 'nodeinfo' && $mediana !== null && $mediana < $nodeinfoMin) {
                        $hallazgos[] = [
                            'clave' => 'nodeinfo_frecuente',
                            'severidad' => 'aviso',
                            'titulo' => 'NodeInfo emitido con demasiada frecuencia',
                            'descripcion' => 'El nodo emite su información cada '.round($mediana / 3600, 1).' horas. En tu grupo de nodos se recomienda un intervalo de '.$nodeinfoRecHours.' horas para no ocupar espectro.',
                        ];
                    }

                    if ($portnum === 'telemetry' && ($inv['variant'] ?? '') === 'device_metrics' && $mediana !== null && $mediana < $telemetryMin) {
                        $hallazgos[] = [
                            'clave' => 'telemetria_rapida',
                            'severidad' => 'aviso',
                            'titulo' => 'Telemetría enviada con frecuencia elevada',
                            'descripcion' => 'Las métricas del dispositivo se transmiten cada '.round($mediana / 60).' minutos. Se aconseja al menos '.$telemetryMinHours.' a '.$telemetryRecHours.' horas en nodos solares o desactivarla si está enchufado.',
                        ];
                    }

                    if ($portnum === 'telemetry' && in_array(($inv['variant'] ?? ''), ['environment_metrics', 'power_metrics'], true) && $mediana !== null && $mediana < $envMin) {
                        $hallazgos[] = [
                            'clave' => 'telemetria_ambiental_rapida',
                            'severidad' => 'aviso',
                            'titulo' => 'Telemetría ambiental o de energía demasiado frecuente',
                            'descripcion' => 'Las métricas secundarias se transmiten cada '.round($mediana / 60).' minutos. Se aconseja al menos '.$envRecHours.' horas o desactivarlas si no hay sensor dedicado.',
                        ];
                    }

                    if ($portnum === 'position' && $mediana !== null && $mediana < $posMin) {
                        $hallazgos[] = [
                            'clave' => 'posicion_frecuente',
                            'severidad' => 'aviso',
                            'titulo' => 'Posición GPS emitida con demasiada frecuencia',
                            'descripcion' => 'El nodo difunde posición cada '.round($mediana / 60).' minutos. En tu grupo de rol se recomienda al menos '.round($posMin / 3600, 1).' horas (recomendado '.$posRecHours.' horas en nodos fijos).',
                        ];
                    }
                }
            }

            // C) Reinicios acumulados en 7 días (solo si reboot-loop está activa)
            $totalReinicios = 0;
            foreach ($reinicios as $reb) {
                $totalReinicios += (int) ($reb['reboots'] ?? 0);
            }
            if (AlertRuleRegistry::isEnabled('reboot-loop', $this->thresholdService) && $totalReinicios >= $rebootsWeeklyWarn) {
                $hallazgos[] = [
                    'clave' => 'reboot_loop',
                    'severidad' => $totalReinicios >= ($rebootsWeeklyWarn * 2) ? 'critico' : 'aviso',
                    'titulo' => 'Reinicios frecuentes en la última semana',
                    'descripcion' => "Se han registrado {$totalReinicios} reinicios en los últimos 7 días (umbral {$rebootsWeeklyWarn}). Comprueba la estabilidad de la alimentación o actualiza el firmware a la última beta estable.",
                ];
            }

            // D) Batería baja recurrente (solo si battery-low está activa)
            $diasBateriaBaja = 0;
            foreach ($bateria as $bat) {
                if (isset($bat['min_level']) && $bat['min_level'] !== null && (float) $bat['min_level'] < $batteryWarnPct) {
                    $diasBateriaBaja++;
                }
            }
            if (AlertRuleRegistry::isEnabled('battery-low', $this->thresholdService) && $diasBateriaBaja >= max(1, $batteryDaysWarn)) {
                $hallazgos[] = [
                    'clave' => 'bateria_critica',
                    'severidad' => 'aviso',
                    'titulo' => 'Batería descendiendo a niveles críticos',
                    'descripcion' => "En {$diasBateriaBaja} días de los últimos 7, la batería ha descendido por debajo del {$batteryWarnPct} %. Revisa la orientación del panel solar o la degradación de la celda.",
                ];
            }

            // E) Rol CLIENT_BASE con firmware >= versión mínima configurada (solo si client-base-fw está activa)
            $rol = strtoupper((string) ($node->role ?? ''));
            $firmware = (string) ($node->firmware ?? '');
            $minMaj = (int) $this->thresholdService->getGlobal('client_base_fw_min_major', 2.0);
            $minMin = (int) $this->thresholdService->getGlobal('client_base_fw_min_minor', 7.0);
            $minPat = (int) $this->thresholdService->getGlobal('client_base_fw_min_patch', 17.0);
            $minVerStr = "{$minMaj}.{$minMin}.{$minPat}";
            if (
                AlertRuleRegistry::isEnabled('client-base-fw', $this->thresholdService)
                && $rol === 'CLIENT_BASE'
                && preg_match('/^v?(\d+)\.(\d+)(?:\.(\d+))?/', $firmware, $mFw)
            ) {
                $fwMayor = (int) $mFw[1];
                $fwMenor = (int) $mFw[2];
                $fwParche = isset($mFw[3]) ? (int) $mFw[3] : 0;
                if ([$fwMayor, $fwMenor, $fwParche] >= [$minMaj, $minMin, $minPat]) {
                    $hallazgos[] = [
                        'clave' => 'client_base_fw',
                        'severidad' => 'aviso',
                        'titulo' => "CLIENT_BASE en firmware ≥ {$minVerStr} actúa como ROUTER_LATE",
                        'descripcion' => "A partir del firmware {$minVerStr}, el rol CLIENT_BASE introduce retardos de enrutamiento (comportamiento ROUTER_LATE), ralentizando los mensajes en la red. Se recomienda cambiar a CLIENT o CLIENT_MUTE.",
                        'solucion' => 'Config → Dispositivo → Rol → cambiar a CLIENT o CLIENT_MUTE si el nodo no necesita enrutar',
                    ];
                }
            }

            // F) Incorporar automáticamente cualquier alerta abierta activa en detector-alertas (escalabilidad regla N+1)
            $clavesCubiertas = array_column($hallazgos, 'clave');
            try {
                $alertasAbiertas = DB::connection('alertas')
                    ->table('api_alertas')
                    ->where('nodo', $nodeId)
                    ->where('estado', 'abierta')
                    ->get();

                foreach ($alertasAbiertas as $alt) {
                    $reglaId = (string) ($alt->regla ?? '');
                    if ($reglaId === '' || ! AlertRuleRegistry::isEnabled($reglaId, $this->thresholdService)) {
                        continue;
                    }
                    $claveAlerta = 'alerta_'.$reglaId;
                    if (
                        in_array($claveAlerta, $clavesCubiertas, true)
                        || ($reglaId === 'client-base-fw' && in_array('client_base_fw', $clavesCubiertas, true))
                        || ($reglaId === 'hops-high' && (in_array('saltos_excesivos', $clavesCubiertas, true) || in_array('saltos_altos', $clavesCubiertas, true)))
                    ) {
                        continue;
                    }
                    $infoR = AlertRuleRegistry::info($reglaId, $this->thresholdService);
                    $riesgo = (string) ($alt->riesgo ?? 'medio');
                    $hallazgos[] = [
                        'clave' => $claveAlerta,
                        'severidad' => $riesgo === 'alto' ? 'critico' : 'aviso',
                        'titulo' => $infoR['nombre'],
                        'descripcion' => (string) ($alt->mensaje ?: $infoR['descripcion']),
                        'solucion' => $infoR['como_solucionar'],
                    ];
                    $clavesCubiertas[] = $claveAlerta;
                }
            } catch (Throwable) {
                // Resiliencia si la base de alertas no está disponible en pruebas aisladas
            }

            return [
                'node' => [
                    'id' => (string) $node->id,
                    'short_name' => $node->short_name,
                    'long_name' => $node->long_name,
                    'role' => $node->role,
                    'hw_model' => $node->hw_model,
                    'firmware' => $node->firmware,
                    'province' => $node->province,
                    'last_seen' => $node->last_seen,
                    'hop_start_last' => $node->hop_start_last,
                    'is_gateway' => (bool) $node->is_gateway,
                    'is_router' => (bool) $node->is_router,
                    'heard_by' => $node->heard_by ?? [],
                ],
                'thresholds' => [
                    'hop_recommended' => $hopRec,
                    'hop_warning' => $hopWarning,
                    'hop_critical' => $hopCritical,
                ],
                'intervals' => $intervalos,
                'battery_daily' => $bateria,
                'reboots_daily' => $reinicios,
                'findings' => $hallazgos,
                'health_status' => empty($hallazgos) ? 'optimo' : (collect($hallazgos)->contains('severidad', 'critico') ? 'atencion_requerida' : 'mejorable'),
            ];
        });
    }

    /**
     * Normaliza un identificador de nodo al formato canónico !xxxxxxxx.
     */
    public static function normalizarId(string $id): string
    {
        $limpio = ltrim(trim($id), '!');

        return '!'.strtolower($limpio);
    }
}
