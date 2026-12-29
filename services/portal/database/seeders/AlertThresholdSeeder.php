<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\AlertThreshold;
use Illuminate\Database\Seeder;

/**
 * Seeder para inicializar la matriz completa de umbrales calibrados por defecto
 * para los 3 grupos de roles Meshtastic y las 23 reglas globales del ecosistema.
 */
class AlertThresholdSeeder extends Seeder
{
    /**
     * Matriz de calibración por defecto para Andalucía Mesh (164 parámetros).
     *
     * @var array<string, array<string, array{value: float, unit: string, description: string}>>
     */
    public const DEFAULTS = [
        AlertThreshold::GROUP_ROUTER => [
            'hop_limit_recommended' => ['value' => 3.0, 'unit' => 'hops', 'description' => 'Saltos estándar recomendados por la red'],
            'hop_limit_warning' => ['value' => 5.0, 'unit' => 'hops', 'description' => 'Límite a partir del cual se genera aviso (Riesgo Bajo)'],
            'hop_limit_critical' => ['value' => 7.0, 'unit' => 'hops', 'description' => 'Límite a partir del cual se genera alerta grave (Riesgo Alto)'],
            'nodeinfo_interval_min_s' => ['value' => 86400.0, 'unit' => 'seconds', 'description' => 'Intervalo mínimo aceptable de NodeInfo (24h)'],
            'nodeinfo_interval_recommended_s' => ['value' => 259200.0, 'unit' => 'seconds', 'description' => 'Intervalo recomendado de NodeInfo en guías (72h)'],
            'telemetry_interval_min_s' => ['value' => 7200.0, 'unit' => 'seconds', 'description' => 'Intervalo mínimo admisible de telemetría de dispositivo (2h)'],
            'telemetry_interval_recommended_s' => ['value' => 14400.0, 'unit' => 'seconds', 'description' => 'Intervalo recomendado de telemetría de dispositivo (4h)'],
            'environment_interval_min_s' => ['value' => 14400.0, 'unit' => 'seconds', 'description' => 'Intervalo mínimo admisible de telemetría ambiental o energía (4h)'],
            'environment_interval_recommended_s' => ['value' => 14400.0, 'unit' => 'seconds', 'description' => 'Intervalo recomendado de telemetría ambiental o energía (4h)'],
            'position_interval_min_s' => ['value' => 86400.0, 'unit' => 'seconds', 'description' => 'Intervalo mínimo admisible de posición fija en routers (24h)'],
            'position_interval_recommended_s' => ['value' => 259200.0, 'unit' => 'seconds', 'description' => 'Intervalo recomendado de posición fija en routers (72h)'],
            'battery_warning_pct' => ['value' => 60.0, 'unit' => 'percent', 'description' => 'Umbral de batería para aviso de riesgo medio'],
            'battery_critical_pct' => ['value' => 40.0, 'unit' => 'percent', 'description' => 'Umbral de batería para alerta de riesgo alto'],
            'battery_resolution_pct' => ['value' => 70.0, 'unit' => 'percent', 'description' => 'Histéresis mínima de recarga para resolver alerta'],
            'battery_low_days_7d' => ['value' => 2.0, 'unit' => 'days', 'description' => 'Días con batería baja en una semana para aviso en diagnóstico'],
            'sunset_battery_min_pct' => ['value' => 60.0, 'unit' => 'percent', 'description' => 'Carga mínima al anochecer (20:00h peninsulares)'],
            'silence_warning_h' => ['value' => 6.0, 'unit' => 'hours', 'description' => 'Horas de silencio antes de alerta de repetidor caído'],
            'silence_critical_h' => ['value' => 24.0, 'unit' => 'hours', 'description' => 'Horas de silencio para riesgo alto'],
            'reboot_loop_count_5m' => ['value' => 3.0, 'unit' => 'count', 'description' => 'Reinicios en ventana corta para sospecha de bucle'],
            'reboot_loop_count_10m' => ['value' => 5.0, 'unit' => 'count', 'description' => 'Reinicios en ventana crítica para alerta roja'],
            'reboots_weekly_warning' => ['value' => 5.0, 'unit' => 'count', 'description' => 'Reinicios acumulados en 7 días para aviso en diagnóstico'],
        ],
        AlertThreshold::GROUP_CLIENT => [
            'hop_limit_recommended' => ['value' => 3.0, 'unit' => 'hops', 'description' => 'Saltos estándar recomendados por la red'],
            'hop_limit_warning' => ['value' => 6.0, 'unit' => 'hops', 'description' => 'Límite a partir del cual se genera aviso (Riesgo Bajo)'],
            'hop_limit_critical' => ['value' => 7.0, 'unit' => 'hops', 'description' => 'Límite a partir del cual se genera alerta grave (Riesgo Alto)'],
            'nodeinfo_interval_min_s' => ['value' => 43200.0, 'unit' => 'seconds', 'description' => 'Intervalo mínimo aceptable de NodeInfo (12h)'],
            'nodeinfo_interval_recommended_s' => ['value' => 259200.0, 'unit' => 'seconds', 'description' => 'Intervalo recomendado de NodeInfo en guías (72h)'],
            'telemetry_interval_min_s' => ['value' => 3600.0, 'unit' => 'seconds', 'description' => 'Intervalo mínimo admisible de telemetría de dispositivo (1h)'],
            'telemetry_interval_recommended_s' => ['value' => 7200.0, 'unit' => 'seconds', 'description' => 'Intervalo recomendado de telemetría de dispositivo (2h)'],
            'environment_interval_min_s' => ['value' => 7200.0, 'unit' => 'seconds', 'description' => 'Intervalo mínimo admisible de telemetría ambiental o energía (2h)'],
            'environment_interval_recommended_s' => ['value' => 14400.0, 'unit' => 'seconds', 'description' => 'Intervalo recomendado de telemetría ambiental o energía (4h)'],
            'position_interval_min_s' => ['value' => 43200.0, 'unit' => 'seconds', 'description' => 'Intervalo mínimo admisible de posición en clientes fijos (12h)'],
            'position_interval_recommended_s' => ['value' => 259200.0, 'unit' => 'seconds', 'description' => 'Intervalo recomendado de posición en clientes fijos (72h)'],
            'battery_warning_pct' => ['value' => 35.0, 'unit' => 'percent', 'description' => 'Umbral de batería para aviso de riesgo bajo'],
            'battery_critical_pct' => ['value' => 15.0, 'unit' => 'percent', 'description' => 'Umbral de batería para alerta de riesgo medio'],
            'battery_resolution_pct' => ['value' => 45.0, 'unit' => 'percent', 'description' => 'Histéresis mínima de recarga para resolver alerta'],
            'battery_low_days_7d' => ['value' => 2.0, 'unit' => 'days', 'description' => 'Días con batería baja en una semana para aviso en diagnóstico'],
            'sunset_battery_min_pct' => ['value' => 0.0, 'unit' => 'percent', 'description' => 'Carga mínima al anochecer (inactivo en clientes)'],
            'silence_warning_h' => ['value' => 0.0, 'unit' => 'hours', 'description' => 'Horas de silencio antes de alerta (inactivo en clientes)'],
            'silence_critical_h' => ['value' => 0.0, 'unit' => 'hours', 'description' => 'Horas de silencio para riesgo alto (inactivo en clientes)'],
            'reboot_loop_count_5m' => ['value' => 3.0, 'unit' => 'count', 'description' => 'Reinicios en ventana corta para sospecha de bucle'],
            'reboot_loop_count_10m' => ['value' => 5.0, 'unit' => 'count', 'description' => 'Reinicios en ventana crítica para alerta roja'],
            'reboots_weekly_warning' => ['value' => 7.0, 'unit' => 'count', 'description' => 'Reinicios acumulados en 7 días para aviso en diagnóstico'],
        ],
        AlertThreshold::GROUP_CLIENT_MUTE => [
            'hop_limit_recommended' => ['value' => 3.0, 'unit' => 'hops', 'description' => 'Saltos estándar recomendados por la red'],
            'hop_limit_warning' => ['value' => 6.0, 'unit' => 'hops', 'description' => 'Límite a partir del cual se genera aviso (Riesgo Bajo)'],
            'hop_limit_critical' => ['value' => 7.0, 'unit' => 'hops', 'description' => 'Límite a partir del cual se genera alerta grave (Riesgo Alto)'],
            'nodeinfo_interval_min_s' => ['value' => 21600.0, 'unit' => 'seconds', 'description' => 'Intervalo mínimo aceptable de NodeInfo (6h)'],
            'nodeinfo_interval_recommended_s' => ['value' => 86400.0, 'unit' => 'seconds', 'description' => 'Intervalo recomendado de NodeInfo en portátiles (24h)'],
            'telemetry_interval_min_s' => ['value' => 1800.0, 'unit' => 'seconds', 'description' => 'Intervalo mínimo admisible de telemetría de dispositivo (30m)'],
            'telemetry_interval_recommended_s' => ['value' => 3600.0, 'unit' => 'seconds', 'description' => 'Intervalo recomendado de telemetría de dispositivo (1h)'],
            'environment_interval_min_s' => ['value' => 3600.0, 'unit' => 'seconds', 'description' => 'Intervalo mínimo admisible de telemetría ambiental o energía (1h)'],
            'environment_interval_recommended_s' => ['value' => 14400.0, 'unit' => 'seconds', 'description' => 'Intervalo recomendado de telemetría ambiental o energía (4h)'],
            'position_interval_min_s' => ['value' => 3600.0, 'unit' => 'seconds', 'description' => 'Intervalo mínimo admisible de posición GPS en movilidad (1h)'],
            'position_interval_recommended_s' => ['value' => 21600.0, 'unit' => 'seconds', 'description' => 'Intervalo recomendado de posición GPS en portátiles (6h)'],
            'battery_warning_pct' => ['value' => 25.0, 'unit' => 'percent', 'description' => 'Umbral de batería para aviso de riesgo bajo'],
            'battery_critical_pct' => ['value' => 10.0, 'unit' => 'percent', 'description' => 'Umbral de batería para alerta de riesgo medio'],
            'battery_resolution_pct' => ['value' => 30.0, 'unit' => 'percent', 'description' => 'Histéresis mínima de recarga para resolver alerta'],
            'battery_low_days_7d' => ['value' => 3.0, 'unit' => 'days', 'description' => 'Días con batería baja en una semana para aviso en diagnóstico'],
            'sunset_battery_min_pct' => ['value' => 0.0, 'unit' => 'percent', 'description' => 'Carga mínima al anochecer (inactivo en dispositivos mudos)'],
            'silence_warning_h' => ['value' => 0.0, 'unit' => 'hours', 'description' => 'Horas de silencio antes de alerta (inactivo en dispositivos mudos)'],
            'silence_critical_h' => ['value' => 0.0, 'unit' => 'hours', 'description' => 'Horas de silencio para riesgo alto (inactivo en dispositivos mudos)'],
            'reboot_loop_count_5m' => ['value' => 4.0, 'unit' => 'count', 'description' => 'Reinicios en ventana corta para sospecha de bucle'],
            'reboot_loop_count_10m' => ['value' => 6.0, 'unit' => 'count', 'description' => 'Reinicios en ventana crítica para alerta roja'],
            'reboots_weekly_warning' => ['value' => 10.0, 'unit' => 'count', 'description' => 'Reinicios acumulados en 7 días para aviso en diagnóstico'],
        ],
        AlertThreshold::GROUP_GLOBAL => [
            // 1. Motor general y ciclo de vida (4)
            'tracking_window_days' => ['value' => 7.0, 'unit' => 'days', 'description' => 'Días máximos de seguimiento de routers y gateways inactivos'],
            'min_history_h' => ['value' => 24.0, 'unit' => 'hours', 'description' => 'Historia mínima requerida para aplicar líneas base aprendidas'],
            'reopen_window_min' => ['value' => 60.0, 'unit' => 'minutes', 'description' => 'Ventana de reapertura conservando el mismo ID de alerta'],
            'downgrade_update_min' => ['value' => 15.0, 'unit' => 'minutes', 'description' => 'Intervalo mínimo entre actualizaciones de severidad a la baja'],

            // 2. Interruptores y ajustes comunes de reglas por rol (17)
            'hops_high_enabled' => ['value' => 1.0, 'unit' => 'boolean', 'description' => 'Activar supervisión de saltos excesivos (hops-high)'],
            'hops_high_resolve_packets' => ['value' => 2.0, 'unit' => 'count', 'description' => 'Paquetes consecutivos válidos necesarios para resolver hops-high'],
            'config_intervals_enabled' => ['value' => 1.0, 'unit' => 'boolean', 'description' => 'Activar supervisión de cadencia sostenida broadcast (config-intervals)'],
            'config_intervals_min_samples' => ['value' => 4.0, 'unit' => 'count', 'description' => 'Intervalos broadcast consecutivos mínimos para confirmar cadencia agresiva'],
            'config_intervals_resolve_h' => ['value' => 24.0, 'unit' => 'hours', 'description' => 'Plazo máximo sin cadencia agresiva para resolver config-intervals'],
            'battery_low_enabled' => ['value' => 1.0, 'unit' => 'boolean', 'description' => 'Activar supervisión de batería baja (battery-low)'],
            'battery_low_min_samples' => ['value' => 2.0, 'unit' => 'count', 'description' => 'Muestras consecutivas mínimas de telemetría para confirmar batería baja'],
            'sunset_battery_enabled' => ['value' => 1.0, 'unit' => 'boolean', 'description' => 'Activar control de batería solar al anochecer (sunset-battery)'],
            'sunset_battery_hour' => ['value' => 20.0, 'unit' => 'hours', 'description' => 'Hora local peninsular (0-23) de evaluación nocturna en routers'],
            'infra_silent_enabled' => ['value' => 1.0, 'unit' => 'boolean', 'description' => 'Activar detección de routers silentes (infra-silent)'],
            'infra_silent_interval_factor' => ['value' => 3.0, 'unit' => 'factor', 'description' => 'Multiplicador sobre el intervalo típico del router antes de alertar'],
            'reboot_loop_enabled' => ['value' => 1.0, 'unit' => 'boolean', 'description' => 'Activar detección de bucles de reinicio (reboot-loop)'],
            'reboot_loop_window_med_min' => ['value' => 5.0, 'unit' => 'minutes', 'description' => 'Ventana corta de evaluación de bucle de reinicio (minutos)'],
            'reboot_loop_window_high_min' => ['value' => 10.0, 'unit' => 'minutes', 'description' => 'Ventana crítica de evaluación de bucle de reinicio (minutos)'],
            'reboot_loop_resolve_min' => ['value' => 30.0, 'unit' => 'minutes', 'description' => 'Minutos de estabilidad sin reinicios para resolver reboot-loop'],
            'reboot_loop_boot_uptime_s' => ['value' => 180.0, 'unit' => 'seconds', 'description' => 'Uptime máximo en segundos considerado arranque reciente'],
            'router_role_enabled' => ['value' => 1.0, 'unit' => 'boolean', 'description' => 'Activar detección de routers no reconocidos en Andalucía (router-role)'],

            // 3. Canal LoRa y tiempo de aire (12)
            'chutil_high_enabled' => ['value' => 1.0, 'unit' => 'boolean', 'description' => 'Activar supervisión de saturación de canal (chutil-high)'],
            'chutil_low_pct' => ['value' => 20.0, 'unit' => 'percent', 'description' => 'Ocupación de canal LoRa para riesgo bajo y semáforo ámbar (%)'],
            'chutil_med_pct' => ['value' => 30.0, 'unit' => 'percent', 'description' => 'Ocupación de canal LoRa para riesgo medio (%)'],
            'chutil_high_pct' => ['value' => 40.0, 'unit' => 'percent', 'description' => 'Ocupación de canal LoRa para riesgo alto y semáforo rojo (%)'],
            'chutil_resolve_pct' => ['value' => 18.0, 'unit' => 'percent', 'description' => 'Histéresis de ocupación de canal para resolver alerta (%)'],
            'chutil_weight_routers' => ['value' => 0.6, 'unit' => 'ratio', 'description' => 'Peso de los routers en el cálculo de saturación provincial (0-1)'],
            'chutil_weight_clients' => ['value' => 0.4, 'unit' => 'ratio', 'description' => 'Peso de los clientes en el cálculo de saturación provincial (0-1)'],
            'airtime_high_enabled' => ['value' => 1.0, 'unit' => 'boolean', 'description' => 'Activar supervisión de tiempo de aire TX propio (airtime-high)'],
            'airtime_low_pct' => ['value' => 4.0, 'unit' => 'percent', 'description' => 'Tiempo de aire TX propio para riesgo bajo y semáforo ámbar (%)'],
            'airtime_med_pct' => ['value' => 6.0, 'unit' => 'percent', 'description' => 'Tiempo de aire TX propio para riesgo medio (%)'],
            'airtime_high_pct' => ['value' => 8.0, 'unit' => 'percent', 'description' => 'Tiempo de aire TX propio para riesgo alto y semáforo rojo (%)'],
            'airtime_resolve_pct' => ['value' => 3.0, 'unit' => 'percent', 'description' => 'Histéresis de tiempo de aire TX para resolver alerta (%)'],

            // 4. Anti-spam, inundaciones y ráfagas (43)
            'text_flood_enabled' => ['value' => 1.0, 'unit' => 'boolean', 'description' => 'Activar detección de ráfagas de mensajes de texto (text-flood)'],
            'text_flood_window_s' => ['value' => 60.0, 'unit' => 'seconds', 'description' => 'Ventana de evaluación de mensajes de texto (segundos)'],
            'text_flood_low' => ['value' => 5.0, 'unit' => 'count', 'description' => 'Mensajes en ventana a superar para riesgo bajo (> N)'],
            'text_flood_med' => ['value' => 6.0, 'unit' => 'count', 'description' => 'Mensajes en ventana para riesgo medio (>= N)'],
            'text_flood_high' => ['value' => 10.0, 'unit' => 'count', 'description' => 'Mensajes en ventana a superar para riesgo alto (> N)'],
            'text_flood_resolve_min' => ['value' => 5.0, 'unit' => 'minutes', 'description' => 'Minutos con ritmo normal para resolver text-flood'],

            'telemetry_burst_enabled' => ['value' => 1.0, 'unit' => 'boolean', 'description' => 'Activar detección de ráfagas de telemetría (telemetry-burst)'],
            'telemetry_burst_1m_low' => ['value' => 2.0, 'unit' => 'count', 'description' => 'Emisiones de telemetría en 1 minuto para riesgo bajo (>= N)'],
            'telemetry_burst_1h_high' => ['value' => 50.0, 'unit' => 'count', 'description' => 'Emisiones de telemetría en 1 hora a superar para riesgo alto (> N)'],
            'telemetry_burst_resolve_min' => ['value' => 15.0, 'unit' => 'minutes', 'description' => 'Minutos de calma para resolver telemetry-burst'],

            'position_flood_enabled' => ['value' => 1.0, 'unit' => 'boolean', 'description' => 'Activar detección de posicionamiento hiperactivo (position-flood)'],
            'position_flood_5m_low' => ['value' => 4.0, 'unit' => 'count', 'description' => 'Balizas de posición en 5 minutos para riesgo bajo (>= N)'],
            'position_flood_10m_med' => ['value' => 8.0, 'unit' => 'count', 'description' => 'Balizas de posición en 10 minutos para riesgo medio (>= N)'],
            'position_flood_15m_high' => ['value' => 20.0, 'unit' => 'count', 'description' => 'Balizas de posición en 15 minutos para riesgo alto (>= N)'],
            'position_flood_resolve_min' => ['value' => 30.0, 'unit' => 'minutes', 'description' => 'Minutos con máximo 1 baliza para resolver position-flood'],

            'poll_abuse_enabled' => ['value' => 1.0, 'unit' => 'boolean', 'description' => 'Activar detección de sondeos broadcast indiscriminados (poll-abuse)'],
            'poll_abuse_window_min' => ['value' => 15.0, 'unit' => 'minutes', 'description' => 'Ventana de evaluación de sondeos broadcast (minutos)'],
            'poll_abuse_low' => ['value' => 1.0, 'unit' => 'count', 'description' => 'Sondeos broadcast en ventana para riesgo bajo (>= N)'],
            'poll_abuse_med' => ['value' => 3.0, 'unit' => 'count', 'description' => 'Sondeos broadcast en ventana para riesgo medio (>= N)'],
            'poll_abuse_high' => ['value' => 5.0, 'unit' => 'count', 'description' => 'Sondeos broadcast en ventana para riesgo alto (>= N)'],
            'poll_abuse_resolve_min' => ['value' => 30.0, 'unit' => 'minutes', 'description' => 'Minutos sin sondeos broadcast para resolver poll-abuse'],

            'traceroute_flood_enabled' => ['value' => 1.0, 'unit' => 'boolean', 'description' => 'Activar detección de abuso de traceroutes (traceroute-flood)'],
            'traceroute_flood_window_min' => ['value' => 30.0, 'unit' => 'minutes', 'description' => 'Ventana de evaluación de traceroutes (minutos)'],
            'traceroute_flood_med' => ['value' => 10.0, 'unit' => 'count', 'description' => 'Traceroutes en ventana para riesgo medio (>= N)'],
            'traceroute_flood_high' => ['value' => 20.0, 'unit' => 'count', 'description' => 'Traceroutes en ventana para riesgo alto (>= N)'],
            'traceroute_flood_resolve_min' => ['value' => 30.0, 'unit' => 'minutes', 'description' => 'Minutos sin traceroutes para resolver traceroute-flood'],

            'private_chaff_enabled' => ['value' => 1.0, 'unit' => 'boolean', 'description' => 'Activar detección de tráfico cifrado privado intensivo (private-chaff)'],
            'private_chaff_10m_med' => ['value' => 10.0, 'unit' => 'count', 'description' => 'Paquetes privados en 10 min a superar para riesgo medio (> N)'],
            'private_chaff_1h_med' => ['value' => 30.0, 'unit' => 'count', 'description' => 'Paquetes privados en 1 hora a superar para riesgo medio (> N)'],
            'private_chaff_1h_high' => ['value' => 60.0, 'unit' => 'count', 'description' => 'Paquetes privados en 1 hora a superar para riesgo alto (> N)'],
            'private_chaff_resolve_min' => ['value' => 30.0, 'unit' => 'minutes', 'description' => 'Minutos de calma para resolver private-chaff'],

            'flood_enabled' => ['value' => 1.0, 'unit' => 'boolean', 'description' => 'Activar detección de inundación general de paquetes (flood)'],
            'flood_window_min' => ['value' => 10.0, 'unit' => 'minutes', 'description' => 'Ventana móvil de evaluación de inundación (minutos)'],
            'flood_med_min' => ['value' => 30.0, 'unit' => 'count', 'description' => 'Mínimo absoluto de paquetes en ventana para riesgo medio'],
            'flood_med_factor' => ['value' => 5.0, 'unit' => 'factor', 'description' => 'Multiplicador sobre ritmo basal del nodo para riesgo medio'],
            'flood_high_min' => ['value' => 100.0, 'unit' => 'count', 'description' => 'Mínimo absoluto de paquetes en ventana para riesgo alto'],
            'flood_high_factor' => ['value' => 15.0, 'unit' => 'factor', 'description' => 'Multiplicador sobre ritmo basal del nodo para riesgo alto'],
            'flood_resolve_min' => ['value' => 30.0, 'unit' => 'minutes', 'description' => 'Minutos bajo el umbral para resolver flood'],

            'rafaga_masiva_enabled' => ['value' => 1.0, 'unit' => 'boolean', 'description' => 'Activar detección de emisión simultánea masiva (rafaga-masiva)'],
            'rafaga_masiva_window_s' => ['value' => 120.0, 'unit' => 'seconds', 'description' => 'Ventana de coincidencia simultánea de nodos (segundos)'],
            'rafaga_masiva_min_nodes' => ['value' => 50.0, 'unit' => 'count', 'description' => 'Mínimo absoluto de nodos simultáneos para alertar ráfaga'],
            'rafaga_masiva_baseline_factor' => ['value' => 5.0, 'unit' => 'factor', 'description' => 'Multiplicador sobre línea base horaria de actividad'],
            'rafaga_masiva_resolve_min' => ['value' => 15.0, 'unit' => 'minutes', 'description' => 'Minutos bajo el umbral de nodos para resolver rafaga-masiva'],

            // 5. Gateways, topología RF y seguridad (25)
            'gateway_offline_enabled' => ['value' => 1.0, 'unit' => 'boolean', 'description' => 'Activar detección de desconexión MQTT de pasarelas (gateway-offline)'],
            'gateway_offline_med_min' => ['value' => 15.0, 'unit' => 'minutes', 'description' => 'Minutos mínimos sin publicar en MQTT para riesgo medio'],
            'gateway_offline_factor' => ['value' => 3.0, 'unit' => 'factor', 'description' => 'Multiplicador sobre intervalo típico de recepción de la pasarela'],
            'gateway_offline_high_min' => ['value' => 120.0, 'unit' => 'minutes', 'description' => 'Minutos sin publicar en MQTT para riesgo alto'],

            'gateway_no_traffic_enabled' => ['value' => 1.0, 'unit' => 'boolean', 'description' => 'Activar detección de pasarelas sin recepciones LoRa (gateway-no-traffic)'],
            'gateway_no_traffic_min' => ['value' => 60.0, 'unit' => 'minutes', 'description' => 'Minutos sin tráfico LoRa en pasarela activa para riesgo bajo'],

            'router_moving_enabled' => ['value' => 1.0, 'unit' => 'boolean', 'description' => 'Activar detección de repetidor en movimiento físico (router-moving)'],
            'router_moving_km' => ['value' => 5.0, 'unit' => 'km', 'description' => 'Desplazamiento máximo admisible de un router en la ventana (km)'],
            'router_moving_window_h' => ['value' => 24.0, 'unit' => 'hours', 'description' => 'Ventana temporal de observación GPS de routers (horas)'],
            'router_moving_resolve_km' => ['value' => 3.0, 'unit' => 'km', 'description' => 'Histéresis de dispersión máxima para resolver router-moving (km)'],

            'router_cluster_enabled' => ['value' => 1.0, 'unit' => 'boolean', 'description' => 'Activar detección de clúster redundante de routers (router-cluster)'],
            'router_cluster_min_routers' => ['value' => 3.0, 'unit' => 'count', 'description' => 'Routers vecinos directos simultáneos para alertar clúster'],
            'router_cluster_window_h' => ['value' => 24.0, 'unit' => 'hours', 'description' => 'Ventana temporal de vecindad directa RF (horas)'],
            'router_cluster_resolve_routers' => ['value' => 2.0, 'unit' => 'count', 'description' => 'Umbral de vecinos por debajo del cual se resuelve el clúster'],

            'asymmetric_link_enabled' => ['value' => 1.0, 'unit' => 'boolean', 'description' => 'Activar detección de enlaces RF asimétricos (asymmetric-link)'],
            'asymmetric_link_delta_db' => ['value' => 6.0, 'unit' => 'dB', 'description' => 'Diferencia de SNR bidireccional a superar para alerta (dB)'],
            'asymmetric_link_window_h' => ['value' => 24.0, 'unit' => 'hours', 'description' => 'Ventana temporal de observación del enlace bidireccional (horas)'],
            'asymmetric_link_resolve_db' => ['value' => 4.0, 'unit' => 'dB', 'description' => 'Histéresis de diferencia SNR máxima para resolver alerta (dB)'],

            'key_security_enabled' => ['value' => 1.0, 'unit' => 'boolean', 'description' => 'Activar supervisión de entropía y cambios de claves (key-security)'],
            'key_security_min_unique_bytes' => ['value' => 16.0, 'unit' => 'bytes', 'description' => 'Bytes únicos mínimos sobre 32 exigidos en clave pública Curve25519'],
            'key_security_resolve_h' => ['value' => 24.0, 'unit' => 'hours', 'description' => 'Horas sin reincidencia para resolver alerta de cambio de clave'],

            'client_base_fw_enabled' => ['value' => 1.0, 'unit' => 'boolean', 'description' => 'Activar aviso de rol CLIENT_BASE en firmware moderno (client-base-fw)'],
            'client_base_fw_min_major' => ['value' => 2.0, 'unit' => 'version', 'description' => 'Versión mayor mínima de firmware afectada en CLIENT_BASE'],
            'client_base_fw_min_minor' => ['value' => 7.0, 'unit' => 'version', 'description' => 'Versión menor mínima de firmware afectada en CLIENT_BASE'],
            'client_base_fw_min_patch' => ['value' => 17.0, 'unit' => 'version', 'description' => 'Parche mínimo de firmware afectado en CLIENT_BASE'],
        ],
    ];

    /**
     * Ejecuta el seeder de forma segura e idempotente (no sobrescribe calibraciones previas en producción).
     */
    public function run(): void
    {
        foreach (self::DEFAULTS as $group => $parameters) {
            foreach ($parameters as $parameter => $data) {
                AlertThreshold::firstOrCreate(
                    [
                        'role_group' => $group,
                        'parameter' => $parameter,
                    ],
                    [
                        'value_numeric' => $data['value'],
                        'unit' => $data['unit'],
                        'description' => $data['description'],
                    ]
                );
            }
        }
    }

    /**
     * Restablece forzosamente todos los valores a fábrica y elimina parámetros obsoletos.
     */
    public function forceResetDefaults(): void
    {
        foreach (self::DEFAULTS as $group => $parameters) {
            $validParams = array_keys($parameters);
            AlertThreshold::query()
                ->where('role_group', $group)
                ->whereNotIn('parameter', $validParams)
                ->delete();

            foreach ($parameters as $parameter => $data) {
                AlertThreshold::updateOrCreate(
                    [
                        'role_group' => $group,
                        'parameter' => $parameter,
                    ],
                    [
                        'value_numeric' => $data['value'],
                        'unit' => $data['unit'],
                        'description' => $data['description'],
                    ]
                );
            }
        }
    }
}
