<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\AlertThreshold;
use Database\Seeders\AlertThresholdSeeder;
use Illuminate\Validation\ValidationException;

/**
 * Registro declarativo único (Single Source of Truth) de esquemas, rangos,
 * pestañas y reglas de validación de los umbrales dinámicos del ecosistema.
 */
final class AlertThresholdRegistry
{
    /**
     * Especificaciones de validación y límites por parámetro de grupo de rol (21 claves).
     * Los topes 'max' están alineados con las colas en memoria de EstadoNodo en detector-alertas.
     *
     * @var array<string, array{type: 'int'|'float', min: float, max: float}>
     */
    public const ROLE_SPECS = [
        'hop_limit_recommended' => ['type' => 'int', 'min' => 1.0, 'max' => 7.0],
        'hop_limit_warning' => ['type' => 'int', 'min' => 1.0, 'max' => 7.0],
        'hop_limit_critical' => ['type' => 'int', 'min' => 1.0, 'max' => 7.0],
        'nodeinfo_interval_min_s' => ['type' => 'int', 'min' => 60.0, 'max' => 604800.0],
        'nodeinfo_interval_recommended_s' => ['type' => 'int', 'min' => 60.0, 'max' => 2592000.0],
        'telemetry_interval_min_s' => ['type' => 'int', 'min' => 60.0, 'max' => 604800.0],
        'telemetry_interval_recommended_s' => ['type' => 'int', 'min' => 60.0, 'max' => 2592000.0],
        'environment_interval_min_s' => ['type' => 'int', 'min' => 60.0, 'max' => 604800.0],
        'environment_interval_recommended_s' => ['type' => 'int', 'min' => 60.0, 'max' => 2592000.0],
        'position_interval_min_s' => ['type' => 'int', 'min' => 60.0, 'max' => 604800.0],
        'position_interval_recommended_s' => ['type' => 'int', 'min' => 60.0, 'max' => 2592000.0],
        'battery_warning_pct' => ['type' => 'float', 'min' => 0.0, 'max' => 100.0],
        'battery_critical_pct' => ['type' => 'float', 'min' => 0.0, 'max' => 100.0],
        'battery_resolution_pct' => ['type' => 'float', 'min' => 0.0, 'max' => 100.0],
        'battery_low_days_7d' => ['type' => 'int', 'min' => 1.0, 'max' => 7.0],
        'sunset_battery_min_pct' => ['type' => 'float', 'min' => 0.0, 'max' => 100.0],
        'silence_warning_h' => ['type' => 'float', 'min' => 0.0, 'max' => 720.0],
        'silence_critical_h' => ['type' => 'float', 'min' => 0.0, 'max' => 720.0],
        'reboot_loop_count_5m' => ['type' => 'int', 'min' => 1.0, 'max' => 100.0],
        'reboot_loop_count_10m' => ['type' => 'int', 'min' => 1.0, 'max' => 150.0],
        'reboots_weekly_warning' => ['type' => 'int', 'min' => 1.0, 'max' => 500.0],
    ];

    /**
     * Especificaciones de validación, límites y pestaña UI de los 101 parámetros globales.
     *
     * @var array<string, array{type: 'int'|'float'|'bool', min: float, max: float, tab: 'channel'|'antispam'|'topology'}>
     */
    public const GLOBAL_SPECS = [
        // Pestaña 'channel' (Motor general + Reglas por rol + Canal LoRa/Airtime)
        'tracking_window_days' => ['type' => 'int', 'min' => 1.0, 'max' => 30.0, 'tab' => 'channel'],
        'min_history_h' => ['type' => 'int', 'min' => 1.0, 'max' => 168.0, 'tab' => 'channel'],
        'reopen_window_min' => ['type' => 'int', 'min' => 0.0, 'max' => 1440.0, 'tab' => 'channel'],
        'downgrade_update_min' => ['type' => 'int', 'min' => 1.0, 'max' => 1440.0, 'tab' => 'channel'],

        'hops_high_enabled' => ['type' => 'bool', 'min' => 0.0, 'max' => 1.0, 'tab' => 'channel'],
        'hops_high_resolve_packets' => ['type' => 'int', 'min' => 1.0, 'max' => 100.0, 'tab' => 'channel'],
        'config_intervals_enabled' => ['type' => 'bool', 'min' => 0.0, 'max' => 1.0, 'tab' => 'channel'],
        'config_intervals_min_samples' => ['type' => 'int', 'min' => 2.0, 'max' => 90.0, 'tab' => 'channel'],
        'config_intervals_resolve_h' => ['type' => 'int', 'min' => 1.0, 'max' => 168.0, 'tab' => 'channel'],
        'battery_low_enabled' => ['type' => 'bool', 'min' => 0.0, 'max' => 1.0, 'tab' => 'channel'],
        'battery_low_min_samples' => ['type' => 'int', 'min' => 1.0, 'max' => 200.0, 'tab' => 'channel'],
        'sunset_battery_enabled' => ['type' => 'bool', 'min' => 0.0, 'max' => 1.0, 'tab' => 'channel'],
        'sunset_battery_hour' => ['type' => 'int', 'min' => 0.0, 'max' => 23.0, 'tab' => 'channel'],
        'infra_silent_enabled' => ['type' => 'bool', 'min' => 0.0, 'max' => 1.0, 'tab' => 'channel'],
        'infra_silent_interval_factor' => ['type' => 'float', 'min' => 1.0, 'max' => 50.0, 'tab' => 'channel'],
        'reboot_loop_enabled' => ['type' => 'bool', 'min' => 0.0, 'max' => 1.0, 'tab' => 'channel'],
        'reboot_loop_window_med_min' => ['type' => 'int', 'min' => 1.0, 'max' => 1440.0, 'tab' => 'channel'],
        'reboot_loop_window_high_min' => ['type' => 'int', 'min' => 1.0, 'max' => 1440.0, 'tab' => 'channel'],
        'reboot_loop_resolve_min' => ['type' => 'int', 'min' => 1.0, 'max' => 1440.0, 'tab' => 'channel'],
        'reboot_loop_boot_uptime_s' => ['type' => 'int', 'min' => 10.0, 'max' => 3600.0, 'tab' => 'channel'],
        'router_role_enabled' => ['type' => 'bool', 'min' => 0.0, 'max' => 1.0, 'tab' => 'channel'],

        'chutil_high_enabled' => ['type' => 'bool', 'min' => 0.0, 'max' => 1.0, 'tab' => 'channel'],
        'chutil_low_pct' => ['type' => 'float', 'min' => 0.0, 'max' => 100.0, 'tab' => 'channel'],
        'chutil_med_pct' => ['type' => 'float', 'min' => 0.0, 'max' => 100.0, 'tab' => 'channel'],
        'chutil_high_pct' => ['type' => 'float', 'min' => 0.0, 'max' => 100.0, 'tab' => 'channel'],
        'chutil_resolve_pct' => ['type' => 'float', 'min' => 0.0, 'max' => 100.0, 'tab' => 'channel'],
        'chutil_weight_routers' => ['type' => 'float', 'min' => 0.0, 'max' => 1.0, 'tab' => 'channel'],
        'chutil_weight_clients' => ['type' => 'float', 'min' => 0.0, 'max' => 1.0, 'tab' => 'channel'],

        'airtime_high_enabled' => ['type' => 'bool', 'min' => 0.0, 'max' => 1.0, 'tab' => 'channel'],
        'airtime_low_pct' => ['type' => 'float', 'min' => 0.0, 'max' => 100.0, 'tab' => 'channel'],
        'airtime_med_pct' => ['type' => 'float', 'min' => 0.0, 'max' => 100.0, 'tab' => 'channel'],
        'airtime_high_pct' => ['type' => 'float', 'min' => 0.0, 'max' => 100.0, 'tab' => 'channel'],
        'airtime_resolve_pct' => ['type' => 'float', 'min' => 0.0, 'max' => 100.0, 'tab' => 'channel'],

        // Pestaña 'spam' (Inundaciones, ráfagas y tráfico abusivo)
        'text_flood_enabled' => ['type' => 'bool', 'min' => 0.0, 'max' => 1.0, 'tab' => 'antispam'],
        'text_flood_window_s' => ['type' => 'int', 'min' => 10.0, 'max' => 600.0, 'tab' => 'antispam'],
        'text_flood_low' => ['type' => 'int', 'min' => 1.0, 'max' => 490.0, 'tab' => 'antispam'],
        'text_flood_med' => ['type' => 'int', 'min' => 1.0, 'max' => 495.0, 'tab' => 'antispam'],
        'text_flood_high' => ['type' => 'int', 'min' => 1.0, 'max' => 499.0, 'tab' => 'antispam'],
        'text_flood_resolve_min' => ['type' => 'int', 'min' => 1.0, 'max' => 1440.0, 'tab' => 'antispam'],

        'telemetry_burst_enabled' => ['type' => 'bool', 'min' => 0.0, 'max' => 1.0, 'tab' => 'antispam'],
        'telemetry_burst_1m_low' => ['type' => 'int', 'min' => 2.0, 'max' => 990.0, 'tab' => 'antispam'],
        'telemetry_burst_1h_high' => ['type' => 'int', 'min' => 2.0, 'max' => 999.0, 'tab' => 'antispam'],
        'telemetry_burst_resolve_min' => ['type' => 'int', 'min' => 1.0, 'max' => 1440.0, 'tab' => 'antispam'],

        'position_flood_enabled' => ['type' => 'bool', 'min' => 0.0, 'max' => 1.0, 'tab' => 'antispam'],
        'position_flood_5m_low' => ['type' => 'int', 'min' => 1.0, 'max' => 500.0, 'tab' => 'antispam'],
        'position_flood_10m_med' => ['type' => 'int', 'min' => 1.0, 'max' => 500.0, 'tab' => 'antispam'],
        'position_flood_15m_high' => ['type' => 'int', 'min' => 1.0, 'max' => 500.0, 'tab' => 'antispam'],
        'position_flood_resolve_min' => ['type' => 'int', 'min' => 1.0, 'max' => 1440.0, 'tab' => 'antispam'],

        'poll_abuse_enabled' => ['type' => 'bool', 'min' => 0.0, 'max' => 1.0, 'tab' => 'antispam'],
        'poll_abuse_window_min' => ['type' => 'int', 'min' => 1.0, 'max' => 60.0, 'tab' => 'antispam'],
        'poll_abuse_low' => ['type' => 'int', 'min' => 1.0, 'max' => 300.0, 'tab' => 'antispam'],
        'poll_abuse_med' => ['type' => 'int', 'min' => 1.0, 'max' => 300.0, 'tab' => 'antispam'],
        'poll_abuse_high' => ['type' => 'int', 'min' => 1.0, 'max' => 300.0, 'tab' => 'antispam'],
        'poll_abuse_resolve_min' => ['type' => 'int', 'min' => 1.0, 'max' => 1440.0, 'tab' => 'antispam'],

        'traceroute_flood_enabled' => ['type' => 'bool', 'min' => 0.0, 'max' => 1.0, 'tab' => 'antispam'],
        'traceroute_flood_window_min' => ['type' => 'int', 'min' => 1.0, 'max' => 60.0, 'tab' => 'antispam'],
        'traceroute_flood_med' => ['type' => 'int', 'min' => 1.0, 'max' => 300.0, 'tab' => 'antispam'],
        'traceroute_flood_high' => ['type' => 'int', 'min' => 1.0, 'max' => 300.0, 'tab' => 'antispam'],
        'traceroute_flood_resolve_min' => ['type' => 'int', 'min' => 1.0, 'max' => 1440.0, 'tab' => 'antispam'],

        'private_chaff_enabled' => ['type' => 'bool', 'min' => 0.0, 'max' => 1.0, 'tab' => 'antispam'],
        'private_chaff_10m_med' => ['type' => 'int', 'min' => 1.0, 'max' => 495.0, 'tab' => 'antispam'],
        'private_chaff_1h_med' => ['type' => 'int', 'min' => 1.0, 'max' => 498.0, 'tab' => 'antispam'],
        'private_chaff_1h_high' => ['type' => 'int', 'min' => 1.0, 'max' => 499.0, 'tab' => 'antispam'],
        'private_chaff_resolve_min' => ['type' => 'int', 'min' => 1.0, 'max' => 1440.0, 'tab' => 'antispam'],

        'flood_enabled' => ['type' => 'bool', 'min' => 0.0, 'max' => 1.0, 'tab' => 'antispam'],
        'flood_window_min' => ['type' => 'int', 'min' => 1.0, 'max' => 120.0, 'tab' => 'antispam'],
        'flood_med_min' => ['type' => 'int', 'min' => 1.0, 'max' => 4999.0, 'tab' => 'antispam'],
        'flood_med_factor' => ['type' => 'float', 'min' => 1.0, 'max' => 100.0, 'tab' => 'antispam'],
        'flood_high_min' => ['type' => 'int', 'min' => 1.0, 'max' => 5000.0, 'tab' => 'antispam'],
        'flood_high_factor' => ['type' => 'float', 'min' => 1.0, 'max' => 100.0, 'tab' => 'antispam'],
        'flood_resolve_min' => ['type' => 'int', 'min' => 1.0, 'max' => 1440.0, 'tab' => 'antispam'],

        'rafaga_masiva_enabled' => ['type' => 'bool', 'min' => 0.0, 'max' => 1.0, 'tab' => 'antispam'],
        'rafaga_masiva_window_s' => ['type' => 'int', 'min' => 10.0, 'max' => 3600.0, 'tab' => 'antispam'],
        'rafaga_masiva_min_nodes' => ['type' => 'int', 'min' => 2.0, 'max' => 5000.0, 'tab' => 'antispam'],
        'rafaga_masiva_baseline_factor' => ['type' => 'float', 'min' => 1.0, 'max' => 100.0, 'tab' => 'antispam'],
        'rafaga_masiva_resolve_min' => ['type' => 'int', 'min' => 1.0, 'max' => 1440.0, 'tab' => 'antispam'],

        // Pestaña 'topology' (Pasarelas, topología RF, seguridad y firmware)
        'gateway_offline_enabled' => ['type' => 'bool', 'min' => 0.0, 'max' => 1.0, 'tab' => 'topology'],
        'gateway_offline_med_min' => ['type' => 'float', 'min' => 1.0, 'max' => 10080.0, 'tab' => 'topology'],
        'gateway_offline_factor' => ['type' => 'float', 'min' => 1.0, 'max' => 50.0, 'tab' => 'topology'],
        'gateway_offline_high_min' => ['type' => 'float', 'min' => 1.0, 'max' => 10080.0, 'tab' => 'topology'],

        'gateway_no_traffic_enabled' => ['type' => 'bool', 'min' => 0.0, 'max' => 1.0, 'tab' => 'topology'],
        'gateway_no_traffic_min' => ['type' => 'float', 'min' => 1.0, 'max' => 10080.0, 'tab' => 'topology'],

        'router_moving_enabled' => ['type' => 'bool', 'min' => 0.0, 'max' => 1.0, 'tab' => 'topology'],
        'router_moving_km' => ['type' => 'float', 'min' => 0.1, 'max' => 1000.0, 'tab' => 'topology'],
        'router_moving_window_h' => ['type' => 'int', 'min' => 1.0, 'max' => 168.0, 'tab' => 'topology'],
        'router_moving_resolve_km' => ['type' => 'float', 'min' => 0.1, 'max' => 1000.0, 'tab' => 'topology'],

        'router_cluster_enabled' => ['type' => 'bool', 'min' => 0.0, 'max' => 1.0, 'tab' => 'topology'],
        'router_cluster_min_routers' => ['type' => 'int', 'min' => 2.0, 'max' => 50.0, 'tab' => 'topology'],
        'router_cluster_window_h' => ['type' => 'int', 'min' => 1.0, 'max' => 168.0, 'tab' => 'topology'],
        'router_cluster_resolve_routers' => ['type' => 'int', 'min' => 1.0, 'max' => 50.0, 'tab' => 'topology'],

        'asymmetric_link_enabled' => ['type' => 'bool', 'min' => 0.0, 'max' => 1.0, 'tab' => 'topology'],
        'asymmetric_link_delta_db' => ['type' => 'float', 'min' => 0.5, 'max' => 60.0, 'tab' => 'topology'],
        'asymmetric_link_window_h' => ['type' => 'int', 'min' => 1.0, 'max' => 168.0, 'tab' => 'topology'],
        'asymmetric_link_resolve_db' => ['type' => 'float', 'min' => 0.5, 'max' => 60.0, 'tab' => 'topology'],

        'key_security_enabled' => ['type' => 'bool', 'min' => 0.0, 'max' => 1.0, 'tab' => 'topology'],
        'key_security_min_unique_bytes' => ['type' => 'int', 'min' => 1.0, 'max' => 32.0, 'tab' => 'topology'],
        'key_security_resolve_h' => ['type' => 'int', 'min' => 1.0, 'max' => 720.0, 'tab' => 'topology'],

        'client_base_fw_enabled' => ['type' => 'bool', 'min' => 0.0, 'max' => 1.0, 'tab' => 'topology'],
        'client_base_fw_min_major' => ['type' => 'int', 'min' => 1.0, 'max' => 99.0, 'tab' => 'topology'],
        'client_base_fw_min_minor' => ['type' => 'int', 'min' => 0.0, 'max' => 99.0, 'tab' => 'topology'],
        'client_base_fw_min_patch' => ['type' => 'int', 'min' => 0.0, 'max' => 999.0, 'tab' => 'topology'],
    ];

    /**
     * Pares de ordenación monótona (menor_o_igual => mayor_o_igual) en parámetros globales.
     *
     * @var list<array{0: string, 1: string}>
     */
    public const GLOBAL_LADDER_PAIRS = [
        ['reboot_loop_window_med_min', 'reboot_loop_window_high_min'],
        ['text_flood_low', 'text_flood_med'],
        ['text_flood_med', 'text_flood_high'],
        ['telemetry_burst_1m_low', 'telemetry_burst_1h_high'],
        ['position_flood_5m_low', 'position_flood_10m_med'],
        ['position_flood_10m_med', 'position_flood_15m_high'],
        ['poll_abuse_low', 'poll_abuse_med'],
        ['poll_abuse_med', 'poll_abuse_high'],
        ['traceroute_flood_med', 'traceroute_flood_high'],
        ['private_chaff_10m_med', 'private_chaff_1h_med'],
        ['private_chaff_1h_med', 'private_chaff_1h_high'],
        ['flood_med_min', 'flood_high_min'],
        ['flood_med_factor', 'flood_high_factor'],
        ['gateway_offline_med_min', 'gateway_offline_high_min'],
        ['router_moving_resolve_km', 'router_moving_km'],
        ['router_cluster_resolve_routers', 'router_cluster_min_routers'],
        ['asymmetric_link_resolve_db', 'asymmetric_link_delta_db'],
    ];

    /**
     * Devuelve un hash corto determinista del esquema de claves para autoinvalidar cachés tras desplegar.
     */
    public static function schemaHash(): string
    {
        $partes = [];
        foreach (AlertThresholdSeeder::DEFAULTS as $group => $params) {
            $keys = array_keys($params);
            sort($keys);
            $partes[] = $group.':'.implode(',', $keys);
        }
        sort($partes);

        return substr(sha1(implode('|', $partes)), 0, 12);
    }

    /**
     * Comprueba si una pareja (grupo, parámetro) pertenece a la lista blanca canónica.
     */
    public static function isValidKey(string $group, string $parameter): bool
    {
        return isset(AlertThresholdSeeder::DEFAULTS[$group][$parameter]);
    }

    /**
     * Resuelve a qué pestaña de la UI pertenece una clave de error de validación 'umbrales.<grupo>.<clave>'.
     */
    public static function tabForErrorKey(string $errorKey): ?string
    {
        $partes = explode('.', $errorKey);
        if (count($partes) < 3 || $partes[0] !== 'umbrales') {
            return null;
        }

        $group = $partes[1];
        $param = $partes[2];

        if (in_array($group, AlertThreshold::ROLE_GROUPS, true)) {
            return $group;
        }

        if ($group === AlertThreshold::GROUP_GLOBAL && isset(self::GLOBAL_SPECS[$param])) {
            return self::GLOBAL_SPECS[$param]['tab'];
        }

        return null;
    }

    /**
     * Valida de forma exhaustiva una matriz de umbrales enviada desde el panel.
     *
     * @param  array<string, array<string, mixed>>  $umbrales
     *
     * @throws ValidationException
     */
    public static function validateMatrix(array $umbrales): void
    {
        // 1. Validar presencia, tipado numérico y rango [min, max] de cada clave enviada o requerida
        foreach (AlertThreshold::ROLE_GROUPS as $group) {
            if (! isset($umbrales[$group]) || ! is_array($umbrales[$group])) {
                continue;
            }
            $params = $umbrales[$group];

            foreach (self::ROLE_SPECS as $paramKey => $spec) {
                if (! array_key_exists($paramKey, $params)) {
                    continue;
                }
                $raw = $params[$paramKey];
                if ($raw === '' || $raw === null || ! is_numeric($raw)) {
                    throw ValidationException::withMessages([
                        "umbrales.{$group}.{$paramKey}" => __('admin.alert_thresholds.validation_required_numeric'),
                    ]);
                }
                $val = (float) $raw;
                if ($val < 0.0) {
                    throw ValidationException::withMessages([
                        "umbrales.{$group}.{$paramKey}" => __('admin.alert_thresholds.validation_positive'),
                    ]);
                }
                if (in_array($paramKey, ['hop_limit_recommended', 'hop_limit_warning', 'hop_limit_critical'], true)) {
                    if ($val < $spec['min'] || $val > $spec['max']) {
                        throw ValidationException::withMessages([
                            "umbrales.{$group}.{$paramKey}" => __('admin.alert_thresholds.validation_hops_range'),
                        ]);
                    }
                } elseif (str_ends_with($paramKey, '_pct')) {
                    if ($val < $spec['min'] || $val > $spec['max']) {
                        throw ValidationException::withMessages([
                            "umbrales.{$group}.{$paramKey}" => __('admin.alert_thresholds.validation_percent_range'),
                        ]);
                    }
                } elseif ($val < $spec['min'] || $val > $spec['max']) {
                    throw ValidationException::withMessages([
                        "umbrales.{$group}.{$paramKey}" => __('admin.alert_thresholds.validation_range', [
                            'min' => $spec['min'],
                            'max' => $spec['max'],
                        ]),
                    ]);
                }
            }

            // Relaciones cruzadas dentro de cada grupo de rol
            $hopRec = (float) ($params['hop_limit_recommended'] ?? 3);
            $hopWarn = (float) ($params['hop_limit_warning'] ?? 6);
            $hopCrit = (float) ($params['hop_limit_critical'] ?? 7);

            if ($hopRec > $hopWarn) {
                throw ValidationException::withMessages([
                    "umbrales.{$group}.hop_limit_recommended" => __('admin.alert_thresholds.validation_hops_rec_order'),
                ]);
            }
            if ($hopWarn > $hopCrit) {
                throw ValidationException::withMessages([
                    "umbrales.{$group}.hop_limit_warning" => __('admin.alert_thresholds.validation_hops_order'),
                ]);
            }

            $batWarn = (float) ($params['battery_warning_pct'] ?? 35);
            $batCrit = (float) ($params['battery_critical_pct'] ?? 15);
            $batRes = (float) ($params['battery_resolution_pct'] ?? 45);

            if ($batWarn < $batCrit) {
                throw ValidationException::withMessages([
                    "umbrales.{$group}.battery_warning_pct" => __('admin.alert_thresholds.validation_battery_order'),
                ]);
            }
            if ($batRes < $batWarn) {
                throw ValidationException::withMessages([
                    "umbrales.{$group}.battery_resolution_pct" => __('admin.alert_thresholds.validation_battery_res'),
                ]);
            }

            $silWarn = (float) ($params['silence_warning_h'] ?? 0);
            $silCrit = (float) ($params['silence_critical_h'] ?? 0);
            if ($silWarn > 0 && ($silCrit <= 0 || $silWarn > $silCrit)) {
                throw ValidationException::withMessages([
                    "umbrales.{$group}.silence_warning_h" => __('admin.alert_thresholds.validation_silence_order'),
                ]);
            }

            $reb5m = (float) ($params['reboot_loop_count_5m'] ?? 3);
            $reb10m = (float) ($params['reboot_loop_count_10m'] ?? 5);
            if ($reb5m > $reb10m) {
                throw ValidationException::withMessages([
                    "umbrales.{$group}.reboot_loop_count_5m" => __('admin.alert_thresholds.validation_reboots_order'),
                ]);
            }

            foreach ([
                ['nodeinfo_interval_min_s', 'nodeinfo_interval_recommended_s', 'validation_nodeinfo_order'],
                ['telemetry_interval_min_s', 'telemetry_interval_recommended_s', 'validation_telemetry_order'],
                ['environment_interval_min_s', 'environment_interval_recommended_s', 'validation_environment_order'],
                ['position_interval_min_s', 'position_interval_recommended_s', 'validation_position_order'],
            ] as [$minKey, $recKey, $msgKey]) {
                if (isset($params[$minKey], $params[$recKey]) && (float) $params[$minKey] > (float) $params[$recKey]) {
                    throw ValidationException::withMessages([
                        "umbrales.{$group}.{$minKey}" => __("admin.alert_thresholds.{$msgKey}"),
                    ]);
                }
            }
        }

        // 2. Validar parámetros globales
        $g = $umbrales[AlertThreshold::GROUP_GLOBAL] ?? [];
        if (! is_array($g) || $g === []) {
            return;
        }

        foreach (self::GLOBAL_SPECS as $paramKey => $spec) {
            if (! array_key_exists($paramKey, $g)) {
                continue;
            }
            $raw = $g[$paramKey];
            if (is_bool($raw)) {
                $raw = $raw ? 1 : 0;
            }
            if ($raw === '' || $raw === null || ! is_numeric($raw)) {
                throw ValidationException::withMessages([
                    "umbrales.global.{$paramKey}" => __('admin.alert_thresholds.validation_required_numeric'),
                ]);
            }
            $val = (float) $raw;
            if ($val < 0.0) {
                throw ValidationException::withMessages([
                    "umbrales.global.{$paramKey}" => __('admin.alert_thresholds.validation_positive'),
                ]);
            }
            if ($spec['type'] === 'bool') {
                $intVal = (int) round($val);
                if (! in_array($intVal, [0, 1], true) || abs($val - (float) $intVal) > 0.001) {
                    throw ValidationException::withMessages([
                        "umbrales.global.{$paramKey}" => __('admin.alert_thresholds.validation_boolean'),
                    ]);
                }
            } elseif (str_ends_with($paramKey, '_pct')) {
                if ($val < $spec['min'] || $val > $spec['max']) {
                    throw ValidationException::withMessages([
                        "umbrales.global.{$paramKey}" => __('admin.alert_thresholds.validation_percent_range'),
                    ]);
                }
            } elseif ($paramKey === 'sunset_battery_hour' && ($val < 0.0 || $val > 23.0)) {
                throw ValidationException::withMessages([
                    'umbrales.global.sunset_battery_hour' => __('admin.alert_thresholds.validation_hour_range'),
                ]);
            } elseif ($paramKey === 'key_security_min_unique_bytes' && ($val < 1.0 || $val > 32.0)) {
                throw ValidationException::withMessages([
                    'umbrales.global.key_security_min_unique_bytes' => __('admin.alert_thresholds.validation_key_bytes_range'),
                ]);
            } elseif ($val < $spec['min'] || $val > $spec['max']) {
                throw ValidationException::withMessages([
                    "umbrales.global.{$paramKey}" => __('admin.alert_thresholds.validation_range', [
                        'min' => $spec['min'],
                        'max' => $spec['max'],
                    ]),
                ]);
            }
        }

        // Suma de pesos de saturación provincial ChUtil == 1.0
        if (isset($g['chutil_weight_routers'], $g['chutil_weight_clients'])) {
            $sumaPesos = (float) $g['chutil_weight_routers'] + (float) $g['chutil_weight_clients'];
            if (abs($sumaPesos - 1.0) > 0.001) {
                throw ValidationException::withMessages([
                    'umbrales.global.chutil_weight_routers' => __('admin.alert_thresholds.validation_chutil_weights_sum'),
                ]);
            }
        }

        // Escaleras de porcentajes ChUtil y Airtime
        if (
            isset($g['chutil_resolve_pct'], $g['chutil_low_pct'], $g['chutil_med_pct'], $g['chutil_high_pct'])
            && (
                (float) $g['chutil_resolve_pct'] > (float) $g['chutil_low_pct']
                || (float) $g['chutil_low_pct'] > (float) $g['chutil_med_pct']
                || (float) $g['chutil_med_pct'] > (float) $g['chutil_high_pct']
            )
        ) {
            throw ValidationException::withMessages([
                'umbrales.global.chutil_low_pct' => __('admin.alert_thresholds.validation_global_ladder'),
            ]);
        }

        if (
            isset($g['airtime_resolve_pct'], $g['airtime_low_pct'], $g['airtime_med_pct'], $g['airtime_high_pct'])
            && (
                (float) $g['airtime_resolve_pct'] > (float) $g['airtime_low_pct']
                || (float) $g['airtime_low_pct'] > (float) $g['airtime_med_pct']
                || (float) $g['airtime_med_pct'] > (float) $g['airtime_high_pct']
            )
        ) {
            throw ValidationException::withMessages([
                'umbrales.global.airtime_low_pct' => __('admin.alert_thresholds.validation_global_ladder'),
            ]);
        }

        foreach (self::GLOBAL_LADDER_PAIRS as [$lowerKey, $higherKey]) {
            if (isset($g[$lowerKey], $g[$higherKey]) && (float) $g[$lowerKey] > (float) $g[$higherKey]) {
                throw ValidationException::withMessages([
                    "umbrales.global.{$lowerKey}" => __('admin.alert_thresholds.validation_global_ladder'),
                ]);
            }
        }
    }
}
