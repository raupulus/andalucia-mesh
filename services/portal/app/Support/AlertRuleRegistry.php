<?php

declare(strict_types=1);

namespace App\Support;

use App\Services\AlertThresholdService;
use Illuminate\Support\Str;

/**
 * Registro único declarativo (Single Source of Truth) de las 24 reglas activas
 * del detector de alertas para API pública, vistas de alertas y diagnóstico.
 */
final class AlertRuleRegistry
{
    /**
     * Catálogo canónico de niveles de severidad (riesgos) ordenados de menor a mayor.
     *
     * @return list<array{id: string, name: string, description: string}>
     */
    public static function risks(): array
    {
        return [
            ['id' => 'bajo', 'name' => 'Bajo', 'description' => 'Conviene saberlo; no hay daño inmediato'],
            ['id' => 'medio', 'name' => 'Medio', 'description' => 'Riesgo real para un nodo o una zona; conviene actuar'],
            ['id' => 'alto', 'name' => 'Alto', 'description' => 'Fallo activo o daño a la malla'],
        ];
    }

    /**
     * Catálogo canónico de tipos de alerta.
     *
     * @return list<array{id: string, name: string, description: string}>
     */
    public static function types(): array
    {
        return [
            [
                'id' => 'infraestructura',
                'name' => 'Infraestructura',
                'description' => 'Routers y gateways, y lo que degrada la malla o afecta a muchos nodos',
            ],
            [
                'id' => 'clientes',
                'name' => 'Clientes',
                'description' => 'Problemas de un nodo concreto que no es infraestructura',
            ],
        ];
    }

    /**
     * Metadatos estructurales de cada regla activa (categoría obligatoria, icono, fase, riesgos y tipos).
     *
     * @return array<string, array{
     *   icon: string,
     *   category_slug: string,
     *   category_label: string,
     *   phase: 'mvp'|'ampliacion',
     *   affects_mesh: bool,
     *   risk: string,
     *   risks: list<string>,
     *   type: string,
     *   types: list<string>,
     *   toggle_key: string
     * }>
     */
    public static function definitions(): array
    {
        return [
            'hops-high' => [
                'icon' => '🔀',
                'category_slug' => 'canal',
                'category_label' => 'Configuración de nodo',
                'phase' => 'mvp',
                'affects_mesh' => false,
                'risk' => 'alto',
                'risks' => ['bajo', 'alto'],
                'type' => 'clientes',
                'types' => ['infraestructura', 'clientes'],
                'toggle_key' => 'hops_high_enabled',
            ],
            'infra-silent' => [
                'icon' => '📡',
                'category_slug' => 'infraestructura',
                'category_label' => 'Infraestructura troncal',
                'phase' => 'mvp',
                'affects_mesh' => false,
                'risk' => 'medio',
                'risks' => ['medio', 'alto'],
                'type' => 'infraestructura',
                'types' => ['infraestructura'],
                'toggle_key' => 'infra_silent_enabled',
            ],
            'battery-low' => [
                'icon' => '🪫',
                'category_slug' => 'bateria',
                'category_label' => 'Suministro y energía',
                'phase' => 'mvp',
                'affects_mesh' => false,
                'risk' => 'medio',
                'risks' => ['bajo', 'medio', 'alto'],
                'type' => 'infraestructura',
                'types' => ['infraestructura', 'clientes'],
                'toggle_key' => 'battery_low_enabled',
            ],
            'gateway-offline' => [
                'icon' => '🌐',
                'category_slug' => 'infraestructura',
                'category_label' => 'Conectividad MQTT',
                'phase' => 'mvp',
                'affects_mesh' => false,
                'risk' => 'medio',
                'risks' => ['medio', 'alto'],
                'type' => 'infraestructura',
                'types' => ['infraestructura'],
                'toggle_key' => 'gateway_offline_enabled',
            ],
            'gateway-no-traffic' => [
                'icon' => '📻',
                'category_slug' => 'infraestructura',
                'category_label' => 'Conectividad y radio',
                'phase' => 'ampliacion',
                'affects_mesh' => false,
                'risk' => 'bajo',
                'risks' => ['bajo'],
                'type' => 'infraestructura',
                'types' => ['infraestructura'],
                'toggle_key' => 'gateway_no_traffic_enabled',
            ],
            'reboot-loop' => [
                'icon' => '🔄',
                'category_slug' => 'seguridad',
                'category_label' => 'Estabilidad de hardware',
                'phase' => 'mvp',
                'affects_mesh' => false,
                'risk' => 'alto',
                'risks' => ['medio', 'alto'],
                'type' => 'infraestructura',
                'types' => ['infraestructura', 'clientes'],
                'toggle_key' => 'reboot_loop_enabled',
            ],
            'chutil-high' => [
                'icon' => '📊',
                'category_slug' => 'canal',
                'category_label' => 'Uso de canal de radio',
                'phase' => 'ampliacion',
                'affects_mesh' => false,
                'risk' => 'medio',
                'risks' => ['bajo', 'medio', 'alto'],
                'type' => 'infraestructura',
                'types' => ['infraestructura', 'clientes'],
                'toggle_key' => 'chutil_high_enabled',
            ],
            'airtime-high' => [
                'icon' => '⏱️',
                'category_slug' => 'canal',
                'category_label' => 'Uso de canal de radio',
                'phase' => 'ampliacion',
                'affects_mesh' => false,
                'risk' => 'medio',
                'risks' => ['bajo', 'medio', 'alto'],
                'type' => 'infraestructura',
                'types' => ['infraestructura', 'clientes'],
                'toggle_key' => 'airtime_high_enabled',
            ],
            'text-flood' => [
                'icon' => '💬',
                'category_slug' => 'spam',
                'category_label' => 'Tráfico de usuario',
                'phase' => 'ampliacion',
                'affects_mesh' => false,
                'risk' => 'medio',
                'risks' => ['bajo', 'medio', 'alto'],
                'type' => 'clientes',
                'types' => ['infraestructura', 'clientes'],
                'toggle_key' => 'text_flood_enabled',
            ],
            'telemetry-burst' => [
                'icon' => '📈',
                'category_slug' => 'telemetria',
                'category_label' => 'Intervalos de telemetría',
                'phase' => 'ampliacion',
                'affects_mesh' => false,
                'risk' => 'bajo',
                'risks' => ['bajo', 'alto'],
                'type' => 'clientes',
                'types' => ['infraestructura', 'clientes'],
                'toggle_key' => 'telemetry_burst_enabled',
            ],
            'config-intervals' => [
                'icon' => '⏲️',
                'category_slug' => 'telemetria',
                'category_label' => 'Intervalos de telemetría',
                'phase' => 'ampliacion',
                'affects_mesh' => false,
                'risk' => 'bajo',
                'risks' => ['bajo', 'medio'],
                'type' => 'clientes',
                'types' => ['infraestructura', 'clientes'],
                'toggle_key' => 'config_intervals_enabled',
            ],
            'poll-abuse' => [
                'icon' => '🔍',
                'category_slug' => 'telemetria',
                'category_label' => 'Consultas de red',
                'phase' => 'ampliacion',
                'affects_mesh' => false,
                'risk' => 'medio',
                'risks' => ['bajo', 'medio', 'alto'],
                'type' => 'clientes',
                'types' => ['infraestructura', 'clientes'],
                'toggle_key' => 'poll_abuse_enabled',
            ],
            'sunset-battery' => [
                'icon' => '🌇',
                'category_slug' => 'bateria',
                'category_label' => 'Suministro y energía',
                'phase' => 'ampliacion',
                'affects_mesh' => false,
                'risk' => 'medio',
                'risks' => ['medio', 'alto'],
                'type' => 'infraestructura',
                'types' => ['infraestructura'],
                'toggle_key' => 'sunset_battery_enabled',
            ],
            'traceroute-flood' => [
                'icon' => '🗺️',
                'category_slug' => 'traceroutes',
                'category_label' => 'Herramientas de diagnóstico',
                'phase' => 'ampliacion',
                'affects_mesh' => false,
                'risk' => 'medio',
                'risks' => ['medio', 'alto'],
                'type' => 'clientes',
                'types' => ['infraestructura', 'clientes'],
                'toggle_key' => 'traceroute_flood_enabled',
            ],
            'private-chaff' => [
                'icon' => '🔒',
                'category_slug' => 'spam',
                'category_label' => 'Uso del canal público',
                'phase' => 'ampliacion',
                'affects_mesh' => false,
                'risk' => 'medio',
                'risks' => ['medio', 'alto'],
                'type' => 'clientes',
                'types' => ['infraestructura', 'clientes'],
                'toggle_key' => 'private_chaff_enabled',
            ],
            'position-flood' => [
                'icon' => '📍',
                'category_slug' => 'posicion',
                'category_label' => 'Geolocalización',
                'phase' => 'ampliacion',
                'affects_mesh' => false,
                'risk' => 'medio',
                'risks' => ['bajo', 'medio', 'alto'],
                'type' => 'clientes',
                'types' => ['infraestructura', 'clientes'],
                'toggle_key' => 'position_flood_enabled',
            ],
            'router-role' => [
                'icon' => '⚠️',
                'category_slug' => 'infraestructura',
                'category_label' => 'Topología y arquitectura',
                'phase' => 'ampliacion',
                'affects_mesh' => false,
                'risk' => 'medio',
                'risks' => ['medio'],
                'type' => 'infraestructura',
                'types' => ['infraestructura'],
                'toggle_key' => 'router_role_enabled',
            ],
            'router-moving' => [
                'icon' => '🚚',
                'category_slug' => 'posicion',
                'category_label' => 'Topología e infraestructura',
                'phase' => 'ampliacion',
                'affects_mesh' => false,
                'risk' => 'alto',
                'risks' => ['alto'],
                'type' => 'infraestructura',
                'types' => ['infraestructura'],
                'toggle_key' => 'router_moving_enabled',
            ],
            'router-cluster' => [
                'icon' => '👥',
                'category_slug' => 'infraestructura',
                'category_label' => 'Topología e infraestructura',
                'phase' => 'ampliacion',
                'affects_mesh' => false,
                'risk' => 'medio',
                'risks' => ['medio'],
                'type' => 'infraestructura',
                'types' => ['infraestructura'],
                'toggle_key' => 'router_cluster_enabled',
            ],
            'asymmetric-link' => [
                'icon' => '⚖️',
                'category_slug' => 'seguridad',
                'category_label' => 'Radiofrecuencia y enlaces',
                'phase' => 'ampliacion',
                'affects_mesh' => false,
                'risk' => 'medio',
                'risks' => ['medio'],
                'type' => 'infraestructura',
                'types' => ['infraestructura'],
                'toggle_key' => 'asymmetric_link_enabled',
            ],
            'key-security' => [
                'icon' => '🔐',
                'category_slug' => 'seguridad',
                'category_label' => 'Seguridad e identidad',
                'phase' => 'ampliacion',
                'affects_mesh' => false,
                'risk' => 'alto',
                'risks' => ['medio', 'alto'],
                'type' => 'infraestructura',
                'types' => ['infraestructura', 'clientes'],
                'toggle_key' => 'key_security_enabled',
            ],
            'flood' => [
                'icon' => '🌊',
                'category_slug' => 'spam',
                'category_label' => 'Uso de canal de radio',
                'phase' => 'mvp',
                'affects_mesh' => true,
                'risk' => 'medio',
                'risks' => ['medio', 'alto'],
                'type' => 'infraestructura',
                'types' => ['infraestructura'],
                'toggle_key' => 'flood_enabled',
            ],
            'rafaga-masiva' => [
                'icon' => '⚡',
                'category_slug' => 'spam',
                'category_label' => 'Evento colectivo de red',
                'phase' => 'mvp',
                'affects_mesh' => true,
                'risk' => 'alto',
                'risks' => ['alto'],
                'type' => 'infraestructura',
                'types' => ['infraestructura'],
                'toggle_key' => 'rafaga_masiva_enabled',
            ],
            'client-base-fw' => [
                'icon' => '🟡',
                'category_slug' => 'canal',
                'category_label' => 'Configuración de nodo',
                'phase' => 'ampliacion',
                'affects_mesh' => false,
                'risk' => 'bajo',
                'risks' => ['bajo'],
                'type' => 'clientes',
                'types' => ['clientes'],
                'toggle_key' => 'client_base_fw_enabled',
            ],
        ];
    }

    /**
     * Comprueba si una regla operativa está activada en los umbrales vigentes.
     */
    public static function isEnabled(string $ruleId, ?AlertThresholdService $thresholds = null): bool
    {
        $defs = self::definitions();
        if (! isset($defs[$ruleId])) {
            return true;
        }
        $svc = $thresholds ?? app(AlertThresholdService::class);

        return ((int) round($svc->getGlobal($defs[$ruleId]['toggle_key'], 1.0))) !== 0;
    }

    /**
     * Devuelve las categorías temáticas de /alertas generadas dinámicamente desde definitions().
     *
     * @return array<string, array{nombre: string, icono: string, reglas: list<string>}>
     */
    public static function problemCategories(): array
    {
        $base = [
            'bateria' => ['nombre' => 'Batería y Energía', 'icono' => '🪫', 'reglas' => []],
            'posicion' => ['nombre' => 'Posición y GPS', 'icono' => '📍', 'reglas' => []],
            'telemetria' => ['nombre' => 'Telemetría y Nodeinfo', 'icono' => '📈', 'reglas' => []],
            'traceroutes' => ['nombre' => 'Traceroutes', 'icono' => '🗺️', 'reglas' => []],
            'spam' => ['nombre' => 'Spam e Inundación', 'icono' => '💬', 'reglas' => []],
            'canal' => ['nombre' => 'Canal y Saltos', 'icono' => '📊', 'reglas' => []],
            'infraestructura' => ['nombre' => 'Gateways e Infraestructura', 'icono' => '🌐', 'reglas' => []],
            'seguridad' => ['nombre' => 'Hardware y Seguridad', 'icono' => '🔐', 'reglas' => []],
        ];

        foreach (self::definitions() as $ruleId => $def) {
            $slug = $def['category_slug'];
            if (isset($base[$slug])) {
                $base[$slug]['reglas'][] = $ruleId;
            }
        }

        return $base;
    }

    /**
     * Genera la ficha descriptiva de una regla interpolando en tiempo real los umbrales vigentes.
     *
     * @return array{nombre: string, icono: string, categoria: string, descripcion: string, por_que: string, como_solucionar: string}
     */
    public static function info(string $ruleId, ?AlertThresholdService $thresholds = null): array
    {
        $svc = $thresholds ?? app(AlertThresholdService::class);
        $defs = self::definitions();
        $def = $defs[$ruleId] ?? null;

        $hopRec = (int) $svc->getForGroup('client', 'hop_limit_recommended', 3.0);
        $hopWarn = (int) $svc->getForGroup('client', 'hop_limit_warning', 6.0);
        $hopMaxValido = max($hopRec, $hopWarn - 1);
        $hopCrit = (int) $svc->getForGroup('client', 'hop_limit_critical', 7.0);
        $hopResolve = (int) $svc->getGlobal('hops_high_resolve_packets', 2.0);

        $fwMaj = (int) $svc->getGlobal('client_base_fw_min_major', 2.0);
        $fwMin = (int) $svc->getGlobal('client_base_fw_min_minor', 7.0);
        $fwPat = (int) $svc->getGlobal('client_base_fw_min_patch', 17.0);
        $fwVer = "{$fwMaj}.{$fwMin}.{$fwPat}";

        $silWarn = self::fmt($svc->getForGroup('router', 'silence_warning_h', 6.0));
        $silCrit = self::fmt($svc->getForGroup('router', 'silence_critical_h', 24.0));

        $batRtrWarn = self::fmt($svc->getForGroup('router', 'battery_warning_pct', 60.0));
        $batRtrCrit = self::fmt($svc->getForGroup('router', 'battery_critical_pct', 40.0));
        $batRtrRes = self::fmt($svc->getForGroup('router', 'battery_resolution_pct', 70.0));
        $batCliWarn = self::fmt($svc->getForGroup('client', 'battery_warning_pct', 35.0));
        $batCliCrit = self::fmt($svc->getForGroup('client', 'battery_critical_pct', 15.0));
        $batCliRes = self::fmt($svc->getForGroup('client', 'battery_resolution_pct', 45.0));
        $batSamples = (int) $svc->getGlobal('battery_low_min_samples', 2.0);

        $gwMed = self::fmt($svc->getGlobal('gateway_offline_med_min', 15.0));
        $gwHigh = self::fmt($svc->getGlobal('gateway_offline_high_min', 120.0));
        $gwNoTraffic = self::fmt($svc->getGlobal('gateway_no_traffic_min', 60.0));

        $reb5 = (int) $svc->getForGroup('router', 'reboot_loop_count_5m', 3.0);
        $reb10 = (int) $svc->getForGroup('router', 'reboot_loop_count_10m', 5.0);
        $rebWinMed = (int) $svc->getGlobal('reboot_loop_window_med_min', 5.0);
        $rebWinHigh = (int) $svc->getGlobal('reboot_loop_window_high_min', 10.0);
        $rebRes = (int) $svc->getGlobal('reboot_loop_resolve_min', 30.0);

        $chLow = self::fmt($svc->getGlobal('chutil_low_pct', 20.0));
        $chMed = self::fmt($svc->getGlobal('chutil_med_pct', 30.0));
        $chHigh = self::fmt($svc->getGlobal('chutil_high_pct', 40.0));
        $chWRouter = (int) round($svc->getGlobal('chutil_weight_routers', 0.6) * 100);
        $chWClient = (int) round($svc->getGlobal('chutil_weight_clients', 0.4) * 100);

        $airLow = self::fmt($svc->getGlobal('airtime_low_pct', 4.0));
        $airMed = self::fmt($svc->getGlobal('airtime_med_pct', 6.0));
        $airHigh = self::fmt($svc->getGlobal('airtime_high_pct', 8.0));
        $airRes = self::fmt($svc->getGlobal('airtime_resolve_pct', 3.0));

        $txtLow = (int) $svc->getGlobal('text_flood_low', 5.0);
        $txtMed = (int) $svc->getGlobal('text_flood_med', 6.0);
        $txtHigh = (int) $svc->getGlobal('text_flood_high', 10.0);

        $tel1m = (int) $svc->getGlobal('telemetry_burst_1m_low', 2.0);
        $tel1h = (int) $svc->getGlobal('telemetry_burst_1h_high', 50.0);

        $pollWin = (int) $svc->getGlobal('poll_abuse_window_min', 15.0);
        $pollLow = (int) $svc->getGlobal('poll_abuse_low', 1.0);
        $pollMed = (int) $svc->getGlobal('poll_abuse_med', 3.0);
        $pollHigh = (int) $svc->getGlobal('poll_abuse_high', 5.0);

        $sunsetHour = sprintf('%02d:00', (int) $svc->getGlobal('sunset_battery_hour', 20.0));
        $sunsetMin = self::fmt($svc->getForGroup('router', 'sunset_battery_min_pct', 60.0));

        $trWin = (int) $svc->getGlobal('traceroute_flood_window_min', 30.0);
        $trMed = (int) $svc->getGlobal('traceroute_flood_med', 10.0);
        $trHigh = (int) $svc->getGlobal('traceroute_flood_high', 20.0);

        $chaff10m = (int) $svc->getGlobal('private_chaff_10m_med', 10.0);
        $chaff1hMed = (int) $svc->getGlobal('private_chaff_1h_med', 30.0);
        $chaff1hHigh = (int) $svc->getGlobal('private_chaff_1h_high', 60.0);

        $pos5 = (int) $svc->getGlobal('position_flood_5m_low', 4.0);
        $pos10 = (int) $svc->getGlobal('position_flood_10m_med', 8.0);
        $pos15 = (int) $svc->getGlobal('position_flood_15m_high', 20.0);

        $movKm = self::fmt($svc->getGlobal('router_moving_km', 5.0));
        $movWin = (int) $svc->getGlobal('router_moving_window_h', 24.0);
        $movRes = self::fmt($svc->getGlobal('router_moving_resolve_km', 3.0));

        $cluMin = (int) $svc->getGlobal('router_cluster_min_routers', 3.0);
        $cluWin = (int) $svc->getGlobal('router_cluster_window_h', 24.0);
        $cluRes = (int) $svc->getGlobal('router_cluster_resolve_routers', 2.0);

        $asymDelta = self::fmt($svc->getGlobal('asymmetric_link_delta_db', 6.0));
        $asymRes = self::fmt($svc->getGlobal('asymmetric_link_resolve_db', 4.0));

        $floodWin = (int) $svc->getGlobal('flood_window_min', 10.0);
        $rafWin = (int) $svc->getGlobal('rafaga_masiva_window_s', 120.0);
        $rafMinNodes = (int) $svc->getGlobal('rafaga_masiva_min_nodes', 50.0);

        $niRecS = (int) $svc->getForGroup('client', 'nodeinfo_interval_recommended_s', 259200.0);
        $niRecH = (int) round($niRecS / 3600);
        $telRecRtrS = (int) $svc->getForGroup('router', 'telemetry_interval_recommended_s', 14400.0);
        $telRecRtrH = round($telRecRtrS / 3600, 1);
        $posMinMobS = (int) $svc->getForGroup('client_mute', 'position_interval_min_s', 3600.0);
        $posMinMobH = round($posMinMobS / 3600, 1);

        $catalogo = [
            'hops-high' => [
                'nombre' => 'Saltos excesivos (hop_start)',
                'descripcion' => "Un nodo transmite con un número de saltos superior a lo recomendado en la red ({$hopRec} recomendado, máx. {$hopMaxValido}; {$hopWarn} bajo, >= {$hopCrit} alto).",
                'por_que' => "En una red mallada como Meshtastic, cada salto provoca retransmisiones en todos los repetidores cercanos. Emitir con {$hopWarn} o {$hopCrit} saltos multiplica el tiempo de aire ocupado y bloquea otras comunicaciones.",
                'como_solucionar' => "Abre la app Meshtastic → Ajustes de Radio → Configuración LoRa → cambia \"Hop Limit\" a {$hopRec} (máximo {$hopMaxValido} en zonas muy aisladas). La alerta se resolverá tras emitir {$hopResolve} paquetes válidos.",
            ],
            'client-base-fw' => [
                'nombre' => "CLIENT_BASE en firmware >= {$fwVer}",
                'descripcion' => "Nodo emitiendo con rol CLIENT_BASE en versión de firmware {$fwVer} o superior.",
                'por_que' => "A partir del firmware {$fwVer}, el rol CLIENT_BASE se comporta internamente como ROUTER_LATE introduciendo esperas forzadas antes de retransmitir paquetes.",
                'como_solucionar' => 'Abre la app Meshtastic → Ajustes de Dispositivo → Rol del Dispositivo: cambia el rol a "CLIENT" o "CLIENT_MUTE" si el nodo no necesita retransmitir.',
            ],
            'config-intervals' => [
                'nombre' => 'Intervalos de emisión agresivos',
                'descripcion' => 'Cadencia sostenida de difusión broadcast (NodeInfo, telemetría o posición GPS) inferior al mínimo permitido según el rol del nodo.',
                'por_que' => 'Difundir paquetes periódicos a intervalos cortos consume tiempo de aire de los repetidores cercanos las 24 horas del día, degradando la capacidad del canal SFNarrow.',
                'como_solucionar' => "Ajusta los intervalos en la app Meshtastic:\n• NodeInfo Broadcast Interval: {$niRecS} s ({$niRecH} h).\n• Device Metrics Interval: {$telRecRtrS} s ({$telRecRtrH} h en solares, o desactivado si está enchufado).\n• Position Broadcast: {$niRecS} s ({$niRecH} h con posición fija) o mínimo {$posMinMobS} s ({$posMinMobH} h) en movilidad sin Smart Position.",
            ],
            'infra-silent' => [
                'nombre' => 'Router de infraestructura silente',
                'descripcion' => "Un repetidor o router de infraestructura deja de emitir paquetes periódicos (> {$silWarn} h medio, > {$silCrit} h alto).",
                'por_que' => 'Los repetidores forman la columna vertebral de la malla. Si uno deja de emitir, puede dejar sin enlace a comarcas o valles enteros.',
                'como_solucionar' => 'Comprueba la alimentación del repetidor (batería, panel solar o red) y el sistema radiante. La alerta se resuelve automáticamente en cuanto vuelva a emitir.',
            ],
            'battery-low' => [
                'nombre' => 'Batería baja',
                'descripcion' => "Nivel de batería crítico en routers (< {$batRtrWarn} % medio, < {$batRtrCrit} % alto) o clientes (< {$batCliWarn} % bajo, < {$batCliCrit} % medio) confirmado en {$batSamples} lecturas consecutivas.",
                'por_que' => "El nodo ha transmitido telemetría por debajo del umbral de seguridad (routers < {$batRtrWarn} % / < {$batRtrCrit} %; clientes < {$batCliWarn} % / < {$batCliCrit} %).",
                'como_solucionar' => "Conecta el dispositivo a cargar o revisa el sistema fotovoltaico. La alerta se resuelve al superar el {$batRtrRes} % en routers o el {$batCliRes} % en clientes, o con alimentación externa.",
            ],
            'gateway-offline' => [
                'nombre' => 'Pasarela (Gateway) desconectada',
                'descripcion' => "Una pasarela MQTT ha dejado de subir recepciones al broker regional (> {$gwMed} min medio, > {$gwHigh} min alto).",
                'por_que' => 'Las pasarelas suben los paquetes oídos por radio a la plataforma; si caen, su zona pierde visibilidad en el mapa e internet.',
                'como_solucionar' => 'Comprueba la conexión de red (WiFi, Ethernet o 4G) y la autenticación MQTT del gateway.',
            ],
            'gateway-no-traffic' => [
                'nombre' => 'Pasarela sin tráfico LoRa (Radio sorda)',
                'descripcion' => "Pasarela conectada al broker MQTT sin recibir tráfico de radiofrecuencia durante más de {$gwNoTraffic} min pese a haber tenido actividad previa.",
                'por_que' => 'El gateway sigue conectado a internet pero su transceptor LoRa ha dejado de recibir tramas (bloqueo SPI, antena o etapa RF).',
                'como_solucionar' => 'Reinicia la alimentación de la pasarela, revisa conectores SMA/N y verifica en los logs la inicialización del módulo LoRa.',
            ],
            'reboot-loop' => [
                'nombre' => 'Bucle de reinicios anómalo',
                'descripcion' => "Un nodo sufre {$reb5} reinicios en {$rebWinMed} min (medio) o {$reb10} o más en {$rebWinHigh} min (alto).",
                'por_que' => 'Los reinicios continuos saturan la frecuencia con balizas de arranque y suelen deberse a caídas de tensión (brownout) al transmitir.',
                'como_solucionar' => "Revisa fuente de alimentación, cableado y batería, o reflashea limpio. Se resuelve tras {$rebRes} minutos sin nuevos reinicios.",
            ],
            'chutil-high' => [
                'nombre' => 'Saturación del canal LoRa',
                'descripcion' => "Ocupación de canal elevada ponderando {$chWRouter} % routers y {$chWClient} % clientes (> {$chLow} % bajo, > {$chMed} % medio, > {$chHigh} % alto).",
                'por_que' => "Superar el {$chLow}–{$chMed} % de ocupación en LoRa 868 MHz provoca colisiones severas y pérdida de paquetes en la provincia afectada.",
                'como_solucionar' => "Espacia los intervalos de telemetría y posición, fija Hop Limit en {$hopRec} y evita sondeos broadcast (^all).",
            ],
            'airtime-high' => [
                'nombre' => 'Uso de tiempo de aire excesivo (Airtime)',
                'descripcion' => "Emisiones de tiempo de aire propio por encima de límites operativos (> {$airLow} % bajo, > {$airMed} % medio, > {$airHigh} % alto).",
                'por_que' => "Consumir más del {$airLow} al {$airHigh} % del ciclo horario satura la frecuencia y activa protecciones de duty cycle.",
                'como_solucionar' => "Aumenta intervalos de telemetría y posición y ajusta Hop Limit a {$hopRec}. Se resuelve al bajar al {$airRes} % o menos.",
            ],
            'text-flood' => [
                'nombre' => 'Inundación de mensajes de texto',
                'descripcion' => "Cadencia abusiva de mensajes de texto en canales públicos (> {$txtLow} bajo, >= {$txtMed} medio, > {$txtHigh} alto).",
                'por_que' => 'Los mensajes en canales públicos se retransmiten por todos los repetidores cercanos, agotando su ciclo de trabajo.',
                'como_solucionar' => 'Evita ráfagas continuas o automatizaciones de texto en canales públicos LoRa.',
            ],
            'telemetry-burst' => [
                'nombre' => 'Ráfaga excesiva de telemetría',
                'descripcion' => "Emisiones repetitivas de métricas (≥ {$tel1m} en 1 min o > {$tel1h} transmisiones por hora).",
                'por_que' => 'Transmitir métricas invariables cada pocos minutos acapara innecesariamente el canal regional.',
                'como_solucionar' => "Configura Device Metrics en {$telRecRtrS} s ({$telRecRtrH} h) o desactívalo si está enchufado, y NodeInfo en {$niRecS} s ({$niRecH} h).",
            ],
            'poll-abuse' => [
                'nombre' => 'Sondeos repetitivos a la red',
                'descripcion' => "Peticiones de sondeo masivas a broadcast (^all) ({$pollLow} bajo, >= {$pollMed} en {$pollWin} min medio, >= {$pollHigh} alto).",
                'por_que' => 'Un sondeo a ^all obliga a todos los nodos en cobertura a responder a la vez, colapsando el canal.',
                'como_solucionar' => 'Realiza consultas puntuales únicamente de forma directa (unicast) al identificador del nodo concreto.',
            ],
            'sunset-battery' => [
                'nombre' => 'Batería insuficiente al anochecer',
                'descripcion' => "Router solar en Andalucía que llega a las {$sunsetHour} h peninsulares con carga insuficiente (< {$sunsetMin} % medio, < {$batRtrCrit} % alto).",
                'por_que' => "Afrontar la noche con menos del {$sunsetMin} % en un repetidor solar implica alto riesgo de apagón antes del amanecer.",
                'como_solucionar' => 'Revisa la capacidad del banco de baterías, limpieza e inclinación del panel solar (35–40° sur) y regulador de carga.',
            ],
            'traceroute-flood' => [
                'nombre' => 'Abuso de Traceroute',
                'descripcion' => "Ejecución masiva de consultas traceroute en una ventana móvil de {$trWin} min (>= {$trMed} medio, >= {$trHigh} alto).",
                'por_que' => 'Cada traceroute genera múltiples tramas de ida y vuelta en nodos intermedios, saturando las colas de retransmisión.',
                'como_solucionar' => 'Usa traceroute solo para diagnóstico puntual y nunca mediante scripts periódicos.',
            ],
            'private-chaff' => [
                'nombre' => 'Tráfico privado o sensores en malla pública',
                'descripcion' => "Ráfagas de paquetes cifrados privados sobre la frecuencia pública (> {$chaff10m}/10m o > {$chaff1hMed}/h medio, > {$chaff1hHigh}/h alto).",
                'por_que' => 'Los repetidores comunitarios retransmiten obligatoriamente estos paquetes opacos de uso privado consumiendo su ciclo de trabajo.',
                'como_solucionar' => 'Mueve sensores privados a otro slot de frecuencia o fija Hop Limit en 0 para que no salgan de tu emplazamiento.',
            ],
            'position-flood' => [
                'nombre' => 'Posiciones GPS aceleradas',
                'descripcion' => "Emisión de posición geográfica con cadencia excesiva (>= {$pos5} en 5m bajo, >= {$pos10} en 10m medio, >= {$pos15} en 15m alto).",
                'por_que' => 'Difundir coordenadas cada pocos minutos satura los repetidores sin aportar valor en redes LoRa de baja tasa.',
                'como_solucionar' => "Desactiva Smart Position y fija el intervalo en {$niRecS} s ({$niRecH} h) en nodos fijos o al menos {$posMinMobS} s ({$posMinMobH} h) en móviles.",
            ],
            'router-role' => [
                'nombre' => 'Rol ROUTER no coordinado en Andalucía',
                'descripcion' => 'Nodo ubicado en Andalucía con rol ROUTER o REPEATER sin figurar en la infraestructura reconocida por la comunidad.',
                'por_que' => 'Los roles ROUTER y REPEATER tienen prioridad de retransmisión; activarlos sin coordinación compite con repetidores de alta cota.',
                'como_solucionar' => "Cambia el rol a CLIENT o CLIENT_MUTE (evitando CLIENT_BASE en firmware >= {$fwVer}) salvo coordinación previa.",
            ],
            'router-moving' => [
                'nombre' => 'Repetidor en movimiento físico',
                'descripcion' => "Router o repetidor de infraestructura con desplazamiento geográfico superior a {$movKm} km en {$movWin} horas.",
                'por_que' => "Los roles de infraestructura están reservados a ubicaciones fijas; moverse más de {$movKm} km indica un nodo móvil mal configurado o traslado.",
                'como_solucionar' => "Si es móvil, cambia su rol a CLIENT o CLIENT_MUTE. Se resuelve cuando el desplazamiento sea <= {$movRes} km en {$movWin} h.",
            ],
            'router-cluster' => [
                'nombre' => 'Concentración redundante de routers',
                'descripcion' => "Router enlazado directamente con {$cluMin} o más routers simultáneamente en {$cluWin} h (excluye ROUTER_LATE).",
                'por_que' => 'Varios ROUTER con línea de vista directa compiten por retransmitir el mismo paquete causando colisiones y eco redundante.',
                'como_solucionar' => "Mantén como ROUTER solo el nodo de mejor cota y pasa los secundarios a ROUTER_LATE o CLIENT. Se resuelve con < {$cluRes} vecinos.",
            ],
            'asymmetric-link' => [
                'nombre' => 'Enlace RF asimétrico severo',
                'descripcion' => "Discrepancia severa de señal (|SNR A→B − SNR B→A| > {$asymDelta} dB) entre dos nodos fijos de infraestructura o clientes.",
                'por_que' => "Una diferencia > {$asymDelta} dB suele indicar conectores atenuados, cables dañados, ruido local o potencias desbalanceadas.",
                'como_solucionar' => "Revisa línea coaxial, conectores e interferencias locales en ambos extremos. Se resuelve al bajar a <= {$asymRes} dB.",
            ],
            'key-security' => [
                'nombre' => 'Seguridad y alteración de clave pública',
                'descripcion' => 'Detección de claves Curve25519 con entropía defectuosa o sustitución imprevista de clave pública en el mismo nodo.',
                'por_que' => 'Patrones débiles indican fallo de RNG o flash corrupta; un cambio repentino de clave en el mismo ID puede ser suplantación o cambio de hardware.',
                'como_solucionar' => 'Regenera el par de claves o reflashea borrando flash si es débil, o confirma la sustitución legítima del nodo.',
            ],
            'flood' => [
                'nombre' => 'Inundación de paquetes (Flood)',
                'descripcion' => "Un nodo emite tráfico propio muy por encima de su línea base habitual en una ventana móvil de {$floodWin} minutos.",
                'por_que' => 'Emitir paquetes de forma descontrolada congestiona los repetidores y agota el duty cycle legal de 868 MHz.',
                'como_solucionar' => 'Revisa automatizaciones y ajusta los intervalos de difusión conforme a las recomendaciones de Andalucía Mesh.',
            ],
            'rafaga-masiva' => [
                'nombre' => 'Ráfaga masiva simultánea',
                'descripcion' => "Al menos {$rafMinNodes} nodos (o múltiplo de la base horaria) emiten simultáneamente en la malla en {$rafWin} segundos.",
                'por_que' => 'Suele producirse por tormentas de respuestas a un sondeo broadcast o tras reactivarse un enlace troncal.',
                'como_solucionar' => 'Incidencia colectiva supervisada automáticamente; evita responder en cadena o lanzar sondeos durante la ráfaga.',
            ],
        ];

        $texto = $catalogo[$ruleId] ?? [
            'nombre' => Str::headline(str_replace('-', ' ', $ruleId)),
            'descripcion' => 'Anomalía operativa detectada automáticamente por el motor de alertas de la malla.',
            'por_que' => 'El comportamiento registrado en los paquetes de radiofrecuencia supera los umbrales de salud de la red.',
            'como_solucionar' => 'Revisa la configuración del nodo y consulta la guía oficial de Andalucía Mesh.',
        ];

        return [
            'nombre' => $texto['nombre'],
            'icono' => $def['icon'] ?? '🚨',
            'categoria' => $def['category_label'] ?? 'Supervisión de red',
            'descripcion' => $texto['descripcion'],
            'por_que' => $texto['por_que'],
            'como_solucionar' => $texto['como_solucionar'],
        ];
    }

    /**
     * Devuelve el catálogo público de reglas para /api/v1/alerts/catalog y vistas.
     *
     * @return list<array{
     *   id: string,
     *   rule_id: string,
     *   name: string,
     *   risk: string,
     *   risks: list<string>,
     *   type: string,
     *   types: list<string>,
     *   phase: string,
     *   affects_mesh: bool,
     *   description: string
     * }>
     */
    public static function catalog(?AlertThresholdService $thresholds = null, bool $onlyEnabled = false): array
    {
        $svc = $thresholds ?? app(AlertThresholdService::class);
        $items = [];

        foreach (self::definitions() as $ruleId => $def) {
            if ($onlyEnabled && ! self::isEnabled($ruleId, $svc)) {
                continue;
            }
            $info = self::info($ruleId, $svc);
            $items[] = [
                'id' => $ruleId,
                'rule_id' => $ruleId,
                'name' => $info['nombre'],
                'risk' => $def['risk'],
                'risks' => $def['risks'],
                'type' => $def['type'],
                'types' => $def['types'],
                'phase' => $def['phase'],
                'affects_mesh' => $def['affects_mesh'],
                'description' => $info['descripcion'],
            ];
        }

        return $items;
    }

    private static function fmt(float $value): string
    {
        return floor($value) === $value ? (string) (int) $value : (string) round($value, 1);
    }
}
