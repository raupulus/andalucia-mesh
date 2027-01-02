<?php

declare(strict_types=1);

namespace App\Data\Ingest;

use App\Data\Fuente;
use App\Data\Resultado;
use App\Models\AlertThreshold;
use App\Services\AlertThresholdService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

class Routers
{
    /**
     * Provincias oficiales de la comunidad de Andalucía (ISO 3166-2:ES).
     *
     * @var list<string>
     */
    public const PROVINCIAS_ANDALUCIA = [
        'ES-AL', 'ES-CA', 'ES-CO', 'ES-GR', 'ES-H', 'ES-HU', 'ES-J', 'ES-JA', 'ES-MA', 'ES-SE',
    ];

    /**
     * Obtiene el listado de routers de infraestructura y su telemetría.
     *
     * @param  string|null  $province  Filtro opcional por código ISO provincial
     * @param  string  $sort  battery_asc, last_seen_desc, chutil_desc
     * @param  string  $ambito  'andalucia', 'espana', 'global'
     */
    public function obtenerResultado(?string $province = null, string $sort = 'battery_asc', string $ambito = 'andalucia'): Resultado
    {
        $params = [
            'province' => $province,
            'sort' => $sort,
            'ambito' => $ambito,
        ];

        return Fuente::recordar('routers', $params, 60, function () use ($province, $sort, $ambito) {
            $connection = DB::connection('ingesta');
            $schema = Schema::connection('ingesta');

            $hasDirectCoords = false;
            $hasMapNodes = false;
            try {
                $hasDirectCoords = $schema->hasColumn('api_routers', 'latitude');
                if (! $hasDirectCoords) {
                    $hasMapNodes = $schema->hasTable('api_map_nodes') || $schema->hasView('api_map_nodes');
                }
            } catch (Throwable) {
                $hasDirectCoords = false;
                $hasMapNodes = false;
            }

            $query = $connection->table('api_routers');

            if ($hasDirectCoords) {
                $query->select([
                    'api_routers.id',
                    'api_routers.short_name',
                    'api_routers.long_name',
                    'api_routers.role',
                    'api_routers.province',
                    'api_routers.latitude',
                    'api_routers.longitude',
                    'api_routers.hw_model',
                    'api_routers.battery_level',
                    'api_routers.voltage',
                    'api_routers.powered',
                    'api_routers.battery_at',
                    'api_routers.channel_utilization',
                    'api_routers.air_util_tx',
                    'api_routers.metrics_at',
                    'api_routers.last_seen',
                    'api_routers.is_gateway',
                    'api_routers.last_reboot_at',
                ]);
            } elseif ($hasMapNodes) {
                $query->leftJoin('api_map_nodes as m', 'api_routers.id', '=', 'm.id')
                    ->select([
                        'api_routers.id',
                        'api_routers.short_name',
                        'api_routers.long_name',
                        'api_routers.role',
                        'api_routers.province',
                        'api_routers.hw_model',
                        'api_routers.battery_level',
                        'api_routers.voltage',
                        'api_routers.powered',
                        'api_routers.battery_at',
                        'api_routers.channel_utilization',
                        'api_routers.air_util_tx',
                        'api_routers.metrics_at',
                        'api_routers.last_seen',
                        'api_routers.is_gateway',
                        'api_routers.last_reboot_at',
                        'm.latitude',
                        'm.longitude',
                    ]);
            } else {
                $query->select([
                    'api_routers.id',
                    'api_routers.short_name',
                    'api_routers.long_name',
                    'api_routers.role',
                    'api_routers.province',
                    'api_routers.hw_model',
                    'api_routers.battery_level',
                    'api_routers.voltage',
                    'api_routers.powered',
                    'api_routers.battery_at',
                    'api_routers.channel_utilization',
                    'api_routers.air_util_tx',
                    'api_routers.metrics_at',
                    'api_routers.last_seen',
                    'api_routers.is_gateway',
                    'api_routers.last_reboot_at',
                ]);
            }

            if ($province !== null) {
                $query->where('api_routers.province', $province);
            } elseif ($ambito === 'andalucia') {
                $query->whereIn('api_routers.province', self::PROVINCIAS_ANDALUCIA);
            } elseif ($ambito === 'espana') {
                $query->where(function ($q) {
                    $q->whereNotIn('api_routers.province', self::PROVINCIAS_ANDALUCIA)
                        ->orWhereNull('api_routers.province');
                });
            } elseif ($ambito === 'ambos' || $ambito === 'global') {
                // Sin restricción de provincia: incluye Andalucía y resto de la red
            }

            switch ($sort) {
                case 'last_seen_desc':
                    $query->orderByDesc('api_routers.last_seen');
                    break;
                case 'chutil_desc':
                    $query->orderByDesc('api_routers.channel_utilization');
                    break;
                case 'battery_asc':
                default:
                    // Primero los que tienen menor batería, luego los alimentados a red
                    $query->orderBy('api_routers.battery_level', 'asc');
                    break;
            }

            $items = $query->get()->map(function ($r) {
                $rawBattery = $r->battery_level !== null ? (int) $r->battery_level : null;
                $powered = (bool) $r->powered || ($rawBattery !== null && $rawBattery > 100);
                // No publicar el valor centinela > 100 de Meshtastic como porcentaje de batería
                $batteryLevel = $powered ? null : $rawBattery;

                $rawVoltage = $r->voltage !== null ? (float) $r->voltage : null;
                // Descartar valores centinela negativos o cero (ej. -0.001 sin sensor ADC/INA)
                $voltage = ($rawVoltage !== null && $rawVoltage > 0.0) ? round($rawVoltage, 2) : null;

                $chutil = $r->channel_utilization !== null ? round((float) $r->channel_utilization, 1) : null;
                $airTx = $r->air_util_tx !== null ? round((float) $r->air_util_tx, 1) : null;

                return [
                    'id' => (string) $r->id,
                    'short' => $r->short_name,
                    'short_name' => $r->short_name,
                    'long' => $r->long_name,
                    'long_name' => $r->long_name,
                    'role' => (string) $r->role,
                    'province' => $r->province,
                    'latitude' => isset($r->latitude) && $r->latitude !== null ? (float) $r->latitude : null,
                    'longitude' => isset($r->longitude) && $r->longitude !== null ? (float) $r->longitude : null,
                    'hw_model' => $r->hw_model,
                    'battery' => [
                        'level' => $batteryLevel,
                        'voltage' => $voltage,
                        'powered' => $powered,
                        'at' => $r->battery_at,
                    ],
                    'battery_level' => $batteryLevel,
                    'voltage' => $voltage,
                    'powered' => $powered,
                    'battery_at' => $r->battery_at,
                    'chutil' => $chutil,
                    'channel_utilization' => $chutil,
                    'tx' => $airTx,
                    'air_util_tx' => $airTx,
                    'metrics_at' => $r->metrics_at,
                    'last_seen' => (string) $r->last_seen,
                    'is_gateway' => (bool) $r->is_gateway,
                    'last_reboot_at' => $r->last_reboot_at,
                ];
            })->toArray();

            $thresholds = [
                'battery_warning_pct' => 60.0,
                'battery_critical_pct' => 40.0,
                'chutil_low_pct' => 20.0,
                'chutil_high_pct' => 40.0,
                'airtime_low_pct' => 4.0,
                'airtime_high_pct' => 8.0,
                'silence_warning_h' => 6.0,
            ];
            try {
                /** @var AlertThresholdService $ts */
                $ts = app(AlertThresholdService::class);
                $thresholds = [
                    'battery_warning_pct' => $ts->getForGroup(AlertThreshold::GROUP_ROUTER, 'battery_warning_pct', 60.0),
                    'battery_critical_pct' => $ts->getForGroup(AlertThreshold::GROUP_ROUTER, 'battery_critical_pct', 40.0),
                    'chutil_low_pct' => $ts->getGlobal('chutil_low_pct', 20.0),
                    'chutil_high_pct' => $ts->getGlobal('chutil_high_pct', 40.0),
                    'airtime_low_pct' => $ts->getGlobal('airtime_low_pct', 4.0),
                    'airtime_high_pct' => $ts->getGlobal('airtime_high_pct', 8.0),
                    'silence_warning_h' => $ts->getForGroup(AlertThreshold::GROUP_ROUTER, 'silence_warning_h', 6.0),
                ];
            } catch (Throwable) {
                // Conservar valores por defecto si la tabla aún no está inicializada
            }

            return [
                'count' => count($items),
                'thresholds' => $thresholds,
                'items' => $items,
            ];
        });
    }
}
