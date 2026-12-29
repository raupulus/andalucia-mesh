<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Models\AlertThreshold;
use App\Services\AlertThresholdService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Validation\ValidationException;

/**
 * Página administrativa de calibración y centralización de umbrales de alertas y diagnósticos.
 *
 * Permite al operador configurar todos los parámetros en memoria RAM para:
 * - Los 3 grupos de roles Meshtastic (router, client, client_mute).
 * - Las 23 reglas operativas transversales (canal/airtime, anti-spam/ráfagas y gateways/topología/seguridad).
 */
class GestionUmbralesAlertas extends Page
{
    /**
     * Pestañas disponibles en la consola de calibración.
     *
     * @var list<string>
     */
    public const TABS = [
        AlertThreshold::GROUP_ROUTER,
        AlertThreshold::GROUP_CLIENT,
        AlertThreshold::GROUP_CLIENT_MUTE,
        'channel',
        'antispam',
        'topology',
    ];

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    protected static ?int $navigationSort = 3;

    protected string $view = 'filament.pages.gestion-umbrales-alertas';

    /**
     * Pestaña activa actual en la interfaz.
     */
    public string $activeTab = 'router';

    /**
     * Matriz de umbrales editables en memoria Livewire.
     *
     * @var array<string, array<string, float|int|string>>
     */
    public array $umbrales = [];

    public function getMaxContentWidth(): Width|string|null
    {
        return Width::Full;
    }

    public static function getNavigationGroup(): ?string
    {
        return __('admin.coordinated_routers.nav_group');
    }

    public static function getNavigationLabel(): string
    {
        return __('admin.alert_thresholds.nav_label');
    }

    public function getTitle(): string|Htmlable
    {
        return __('admin.alert_thresholds.title');
    }

    public function getSubheading(): ?string
    {
        return __('admin.alert_thresholds.subheading');
    }

    public function mount(AlertThresholdService $service): void
    {
        $this->umbrales = $this->normalizarMatrizFormulario($service->getAllThresholds());
    }

    /**
     * Cambia la pestaña activa.
     */
    public function setActiveTab(string $tab): void
    {
        if (in_array($tab, self::TABS, true)) {
            $this->activeTab = $tab;
        }
    }

    /**
     * Guarda los umbrales configurados tras ejecutar validación cruzada y notifica a detector-alertas.
     */
    public function save(AlertThresholdService $service): void
    {
        $this->validateThresholds();

        $resultado = $service->saveThresholds($this->umbrales);
        $this->umbrales = $this->normalizarMatrizFormulario($service->getAllThresholds());

        if ($resultado['detector_notified']) {
            Notification::make()
                ->title(__('admin.alert_thresholds.saved_success'))
                ->body($resultado['message'])
                ->success()
                ->send();
        } else {
            Notification::make()
                ->title(__('admin.alert_thresholds.saved_local'))
                ->body($resultado['message'])
                ->warning()
                ->send();
        }
    }

    /**
     * Restablece los umbrales a los valores de fábrica predefinidos.
     */
    public function resetDefaults(AlertThresholdService $service): void
    {
        $resultado = $service->resetToDefaults();
        $this->umbrales = $this->normalizarMatrizFormulario($service->getAllThresholds());

        Notification::make()
            ->title(__('admin.alert_thresholds.reset_success'))
            ->body($resultado['message'])
            ->success()
            ->send();
    }

    /**
     * Devuelve la definición estructurada de tarjetas y campos para las pestañas globales.
     *
     * @return list<array{
     *   title: string,
     *   desc: string,
     *   toggle?: string,
     *   toggles?: list<array{key: string, label: string}>,
     *   fields: list<array{key: string, label: string, unit: string, step?: string, min?: string, max?: string}>
     * }>
     */
    public function getGlobalCards(string $tab): array
    {
        return match ($tab) {
            'channel' => [
                [
                    'title' => 'Motor General y Ciclo de Vida',
                    'desc' => 'Ventanas globales de seguimiento, aprendizaje de líneas base, reapertura e histéresis de bajada.',
                    'fields' => [
                        ['key' => 'tracking_window_days', 'label' => 'Ventana de seguimiento de routers/gateways', 'unit' => 'días', 'step' => '1', 'min' => '1'],
                        ['key' => 'min_history_h', 'label' => 'Historia mínima para líneas base dinámicas', 'unit' => 'horas', 'step' => '1', 'min' => '1'],
                        ['key' => 'reopen_window_min', 'label' => 'Ventana de reapertura con mismo ID', 'unit' => 'min', 'step' => '1', 'min' => '0'],
                        ['key' => 'downgrade_update_min', 'label' => 'Intervalo mínimo de actualización a la baja', 'unit' => 'min', 'step' => '1', 'min' => '1'],
                    ],
                ],
                [
                    'title' => 'Interruptores e Histéresis de Reglas por Rol',
                    'desc' => 'Activación global y parámetros transversales de las 7 reglas cuyos umbrales dependen del rol del nodo.',
                    'toggles' => [
                        ['key' => 'hops_high_enabled', 'label' => 'hops-high (Saltos excesivos)'],
                        ['key' => 'config_intervals_enabled', 'label' => 'config-intervals (Cadencia sostenida broadcast)'],
                        ['key' => 'battery_low_enabled', 'label' => 'battery-low (Batería baja)'],
                        ['key' => 'sunset_battery_enabled', 'label' => 'sunset-battery (Batería solar al anochecer)'],
                        ['key' => 'infra_silent_enabled', 'label' => 'infra-silent (Router silente)'],
                        ['key' => 'reboot_loop_enabled', 'label' => 'reboot-loop (Bucle de reinicio)'],
                        ['key' => 'router_role_enabled', 'label' => 'router-role (Router no reconocido en Andalucía)'],
                    ],
                    'fields' => [
                        ['key' => 'hops_high_resolve_packets', 'label' => 'Paquetes válidos consecutivos para resolver saltos', 'unit' => 'paquetes', 'step' => '1', 'min' => '1'],
                        ['key' => 'config_intervals_min_samples', 'label' => 'Intervalos broadcast consecutivos mínimos (config-intervals)', 'unit' => 'intervalos', 'step' => '1', 'min' => '2'],
                        ['key' => 'config_intervals_resolve_h', 'label' => 'Plazo máximo de resolución de config-intervals', 'unit' => 'horas', 'step' => '1', 'min' => '1'],
                        ['key' => 'battery_low_min_samples', 'label' => 'Muestras consecutivas mínimas de batería baja', 'unit' => 'muestras', 'step' => '1', 'min' => '1'],
                        ['key' => 'sunset_battery_hour', 'label' => 'Hora local peninsular de control al anochecer', 'unit' => 'hora (0-23)', 'step' => '1', 'min' => '0', 'max' => '23'],
                        ['key' => 'infra_silent_interval_factor', 'label' => 'Factor multiplicador sobre intervalo típico en infra-silent', 'unit' => 'factor ×', 'step' => '0.5', 'min' => '1'],
                        ['key' => 'reboot_loop_window_med_min', 'label' => 'Ventana corta de bucle de reinicio', 'unit' => 'min', 'step' => '1', 'min' => '1'],
                        ['key' => 'reboot_loop_window_high_min', 'label' => 'Ventana crítica de bucle de reinicio', 'unit' => 'min', 'step' => '1', 'min' => '1'],
                        ['key' => 'reboot_loop_resolve_min', 'label' => 'Minutos sin reinicios para resolver reboot-loop', 'unit' => 'min', 'step' => '1', 'min' => '1'],
                        ['key' => 'reboot_loop_boot_uptime_s', 'label' => 'Uptime máximo considerado arranque reciente', 'unit' => 'segundos', 'step' => '10', 'min' => '30'],
                    ],
                ],
                [
                    'title' => 'Saturación de Canal LoRa (chutil-high)',
                    'desc' => 'Ocupación del espectro radioeléctrico y pesos de saturación provincial (semáforos de mapa, routers y alertas).',
                    'toggle' => 'chutil_high_enabled',
                    'fields' => [
                        ['key' => 'chutil_low_pct', 'label' => 'Umbral de riesgo bajo / semáforo ámbar', 'unit' => '%', 'step' => '0.5', 'min' => '0', 'max' => '100'],
                        ['key' => 'chutil_med_pct', 'label' => 'Umbral de riesgo medio', 'unit' => '%', 'step' => '0.5', 'min' => '0', 'max' => '100'],
                        ['key' => 'chutil_high_pct', 'label' => 'Umbral de riesgo alto / semáforo rojo', 'unit' => '%', 'step' => '0.5', 'min' => '0', 'max' => '100'],
                        ['key' => 'chutil_resolve_pct', 'label' => 'Histéresis de resolución', 'unit' => '%', 'step' => '0.5', 'min' => '0', 'max' => '100'],
                        ['key' => 'chutil_weight_routers', 'label' => 'Peso de routers en saturación provincial', 'unit' => 'proporción', 'step' => '0.05', 'min' => '0', 'max' => '1'],
                        ['key' => 'chutil_weight_clients', 'label' => 'Peso de clientes en saturación provincial', 'unit' => 'proporción', 'step' => '0.05', 'min' => '0', 'max' => '1'],
                    ],
                ],
                [
                    'title' => 'Tiempo de Aire TX Propio (airtime-high)',
                    'desc' => 'Porcentaje de ciclo de trabajo de transmisión propio (air_util_tx) empleado por un nodo.',
                    'toggle' => 'airtime_high_enabled',
                    'fields' => [
                        ['key' => 'airtime_low_pct', 'label' => 'Umbral de riesgo bajo / semáforo ámbar', 'unit' => '%', 'step' => '0.5', 'min' => '0', 'max' => '100'],
                        ['key' => 'airtime_med_pct', 'label' => 'Umbral de riesgo medio', 'unit' => '%', 'step' => '0.5', 'min' => '0', 'max' => '100'],
                        ['key' => 'airtime_high_pct', 'label' => 'Umbral de riesgo alto / semáforo rojo', 'unit' => '%', 'step' => '0.5', 'min' => '0', 'max' => '100'],
                        ['key' => 'airtime_resolve_pct', 'label' => 'Histéresis de resolución', 'unit' => '%', 'step' => '0.5', 'min' => '0', 'max' => '100'],
                    ],
                ],
            ],
            'antispam' => [
                [
                    'title' => 'Ráfaga de Mensajes de Texto (text-flood)',
                    'desc' => 'Control de envío masivo de mensajes de chat en ventana corta.',
                    'toggle' => 'text_flood_enabled',
                    'fields' => [
                        ['key' => 'text_flood_window_s', 'label' => 'Ventana de evaluación', 'unit' => 'segundos', 'step' => '5', 'min' => '10'],
                        ['key' => 'text_flood_low', 'label' => 'Superar mensajes para riesgo bajo (> N)', 'unit' => 'mensajes', 'step' => '1', 'min' => '1'],
                        ['key' => 'text_flood_med', 'label' => 'Mensajes para riesgo medio (≥ N)', 'unit' => 'mensajes', 'step' => '1', 'min' => '1'],
                        ['key' => 'text_flood_high', 'label' => 'Superar mensajes para riesgo alto (> N)', 'unit' => 'mensajes', 'step' => '1', 'min' => '1'],
                        ['key' => 'text_flood_resolve_min', 'label' => 'Minutos de calma para resolver', 'unit' => 'min', 'step' => '1', 'min' => '1'],
                    ],
                ],
                [
                    'title' => 'Ráfaga de Telemetría (telemetry-burst)',
                    'desc' => 'Detección de ráfagas combinadas o emisiones aceleradas de telemetría/nodeinfo.',
                    'toggle' => 'telemetry_burst_enabled',
                    'fields' => [
                        ['key' => 'telemetry_burst_1m_low', 'label' => 'Emisiones en 1 minuto para riesgo bajo (≥ N)', 'unit' => 'emisiones', 'step' => '1', 'min' => '2'],
                        ['key' => 'telemetry_burst_1h_high', 'label' => 'Superar emisiones en 1 hora para riesgo alto (> N)', 'unit' => 'emisiones', 'step' => '1', 'min' => '5'],
                        ['key' => 'telemetry_burst_resolve_min', 'label' => 'Minutos de calma para resolver', 'unit' => 'min', 'step' => '1', 'min' => '1'],
                    ],
                ],
                [
                    'title' => 'Posicionamiento Hiperactivo (position-flood)',
                    'desc' => 'Control de balizas GPS repetitivas que saturan el canal compartido.',
                    'toggle' => 'position_flood_enabled',
                    'fields' => [
                        ['key' => 'position_flood_5m_low', 'label' => 'Balizas en 5 min para riesgo bajo (≥ N)', 'unit' => 'balizas', 'step' => '1', 'min' => '2'],
                        ['key' => 'position_flood_10m_med', 'label' => 'Balizas en 10 min para riesgo medio (≥ N)', 'unit' => 'balizas', 'step' => '1', 'min' => '2'],
                        ['key' => 'position_flood_15m_high', 'label' => 'Balizas en 15 min para riesgo alto (≥ N)', 'unit' => 'balizas', 'step' => '1', 'min' => '3'],
                        ['key' => 'position_flood_resolve_min', 'label' => 'Minutos con máx. 1 baliza para resolver', 'unit' => 'min', 'step' => '1', 'min' => '1'],
                    ],
                ],
                [
                    'title' => 'Abuso de Sondeos Broadcast (poll-abuse)',
                    'desc' => 'Peticiones indiscriminadas a ^all con want_response que desencadenan tormentas de respuestas.',
                    'toggle' => 'poll_abuse_enabled',
                    'fields' => [
                        ['key' => 'poll_abuse_window_min', 'label' => 'Ventana de evaluación', 'unit' => 'min', 'step' => '1', 'min' => '1'],
                        ['key' => 'poll_abuse_low', 'label' => 'Sondeos broadcast para riesgo bajo (≥ N)', 'unit' => 'sondeos', 'step' => '1', 'min' => '1'],
                        ['key' => 'poll_abuse_med', 'label' => 'Sondeos broadcast para riesgo medio (≥ N)', 'unit' => 'sondeos', 'step' => '1', 'min' => '1'],
                        ['key' => 'poll_abuse_high', 'label' => 'Sondeos broadcast para riesgo alto (≥ N)', 'unit' => 'sondeos', 'step' => '1', 'min' => '1'],
                        ['key' => 'poll_abuse_resolve_min', 'label' => 'Minutos sin sondeos para resolver', 'unit' => 'min', 'step' => '1', 'min' => '1'],
                    ],
                ],
                [
                    'title' => 'Abuso de Traceroutes (traceroute-flood)',
                    'desc' => 'Lanzamiento excesivo de trazas de ruta multihop.',
                    'toggle' => 'traceroute_flood_enabled',
                    'fields' => [
                        ['key' => 'traceroute_flood_window_min', 'label' => 'Ventana de evaluación', 'unit' => 'min', 'step' => '1', 'min' => '1'],
                        ['key' => 'traceroute_flood_med', 'label' => 'Traceroutes en ventana para riesgo medio (≥ N)', 'unit' => 'trazas', 'step' => '1', 'min' => '1'],
                        ['key' => 'traceroute_flood_high', 'label' => 'Traceroutes en ventana para riesgo alto (≥ N)', 'unit' => 'trazas', 'step' => '1', 'min' => '1'],
                        ['key' => 'traceroute_flood_resolve_min', 'label' => 'Minutos sin traceroutes para resolver', 'unit' => 'min', 'step' => '1', 'min' => '1'],
                    ],
                ],
                [
                    'title' => 'Tráfico Cifrado Privado en Malla Pública (private-chaff)',
                    'desc' => 'Paquetes no descifrables con claves privadas emitidos sobre la frecuencia comunitaria.',
                    'toggle' => 'private_chaff_enabled',
                    'fields' => [
                        ['key' => 'private_chaff_10m_med', 'label' => 'Superar paquetes en 10 min para riesgo medio (> N)', 'unit' => 'paquetes', 'step' => '1', 'min' => '1'],
                        ['key' => 'private_chaff_1h_med', 'label' => 'Superar paquetes en 1 hora para riesgo medio (> N)', 'unit' => 'paquetes', 'step' => '1', 'min' => '1'],
                        ['key' => 'private_chaff_1h_high', 'label' => 'Superar paquetes en 1 hora para riesgo alto (> N)', 'unit' => 'paquetes', 'step' => '1', 'min' => '1'],
                        ['key' => 'private_chaff_resolve_min', 'label' => 'Minutos de calma para resolver', 'unit' => 'min', 'step' => '1', 'min' => '1'],
                    ],
                ],
                [
                    'title' => 'Inundación General de Paquetes (flood)',
                    'desc' => 'Volumen anómalo de paquetes propios respecto al mínimo absoluto y ritmo histórico del nodo.',
                    'toggle' => 'flood_enabled',
                    'fields' => [
                        ['key' => 'flood_window_min', 'label' => 'Ventana móvil de evaluación', 'unit' => 'min', 'step' => '1', 'min' => '1'],
                        ['key' => 'flood_med_min', 'label' => 'Mínimo absoluto para riesgo medio', 'unit' => 'paquetes', 'step' => '1', 'min' => '5'],
                        ['key' => 'flood_med_factor', 'label' => 'Multiplicador sobre ritmo basal (medio)', 'unit' => 'factor ×', 'step' => '0.5', 'min' => '1'],
                        ['key' => 'flood_high_min', 'label' => 'Mínimo absoluto para riesgo alto', 'unit' => 'paquetes', 'step' => '1', 'min' => '10'],
                        ['key' => 'flood_high_factor', 'label' => 'Multiplicador sobre ritmo basal (alto)', 'unit' => 'factor ×', 'step' => '0.5', 'min' => '1'],
                        ['key' => 'flood_resolve_min', 'label' => 'Minutos bajo umbral para resolver', 'unit' => 'min', 'step' => '1', 'min' => '1'],
                    ],
                ],
                [
                    'title' => 'Ráfaga Masiva Simultánea (rafaga-masiva)',
                    'desc' => 'Coincidencia anómala de múltiples nodos emitiendo simultáneamente en la malla.',
                    'toggle' => 'rafaga_masiva_enabled',
                    'fields' => [
                        ['key' => 'rafaga_masiva_window_s', 'label' => 'Ventana de coincidencia simultánea', 'unit' => 'segundos', 'step' => '10', 'min' => '10'],
                        ['key' => 'rafaga_masiva_min_nodes', 'label' => 'Mínimo absoluto de nodos simultáneos', 'unit' => 'nodos', 'step' => '1', 'min' => '5'],
                        ['key' => 'rafaga_masiva_baseline_factor', 'label' => 'Multiplicador sobre línea base horaria', 'unit' => 'factor ×', 'step' => '0.5', 'min' => '1'],
                        ['key' => 'rafaga_masiva_resolve_min', 'label' => 'Minutos bajo umbral para resolver', 'unit' => 'min', 'step' => '1', 'min' => '1'],
                    ],
                ],
            ],
            'topology' => [
                [
                    'title' => 'Pasarela MQTT Desconectada (gateway-offline)',
                    'desc' => 'Detección de gateways que dejan de publicar recepciones en el broker MQTT.',
                    'toggle' => 'gateway_offline_enabled',
                    'fields' => [
                        ['key' => 'gateway_offline_med_min', 'label' => 'Silencio mínimo para riesgo medio', 'unit' => 'min', 'step' => '1', 'min' => '1'],
                        ['key' => 'gateway_offline_factor', 'label' => 'Multiplicador sobre intervalo típico del gateway', 'unit' => 'factor ×', 'step' => '0.5', 'min' => '1'],
                        ['key' => 'gateway_offline_high_min', 'label' => 'Silencio para riesgo alto', 'unit' => 'min', 'step' => '1', 'min' => '5'],
                    ],
                ],
                [
                    'title' => 'Pasarela sin Tráfico LoRa (gateway-no-traffic)',
                    'desc' => 'Pasarela conectada a MQTT que deja de recibir paquetes por radiofrecuencia (posible radio bloqueada).',
                    'toggle' => 'gateway_no_traffic_enabled',
                    'fields' => [
                        ['key' => 'gateway_no_traffic_min', 'label' => 'Minutos sin recepciones LoRa para alerta', 'unit' => 'min', 'step' => '5', 'min' => '10'],
                    ],
                ],
                [
                    'title' => 'Repetidor en Movimiento Físico (router-moving)',
                    'desc' => 'Desplazamiento geográfico impropio de un nodo configurado como infraestructura fija.',
                    'toggle' => 'router_moving_enabled',
                    'fields' => [
                        ['key' => 'router_moving_km', 'label' => 'Desplazamiento máximo admisible', 'unit' => 'km', 'step' => '0.5', 'min' => '0.5'],
                        ['key' => 'router_moving_window_h', 'label' => 'Ventana temporal de observación GPS', 'unit' => 'horas', 'step' => '1', 'min' => '1'],
                        ['key' => 'router_moving_resolve_km', 'label' => 'Histéresis de dispersión para resolver', 'unit' => 'km', 'step' => '0.5', 'min' => '0.1'],
                    ],
                ],
                [
                    'title' => 'Clúster Redundante de Routers (router-cluster)',
                    'desc' => 'Concentración excesiva de routers con visión directa simultánea (excluye ROUTER_LATE).',
                    'toggle' => 'router_cluster_enabled',
                    'fields' => [
                        ['key' => 'router_cluster_min_routers', 'label' => 'Routers vecinos directos para alertar (≥ N)', 'unit' => 'routers', 'step' => '1', 'min' => '2'],
                        ['key' => 'router_cluster_window_h', 'label' => 'Ventana temporal de vecindad RF', 'unit' => 'horas', 'step' => '1', 'min' => '1'],
                        ['key' => 'router_cluster_resolve_routers', 'label' => 'Vecinos por debajo del cual se resuelve (< N)', 'unit' => 'routers', 'step' => '1', 'min' => '1'],
                    ],
                ],
                [
                    'title' => 'Enlace RF Asimétrico (asymmetric-link)',
                    'desc' => 'Discrepancia severa de SNR bidireccional entre routers y clientes fijos.',
                    'toggle' => 'asymmetric_link_enabled',
                    'fields' => [
                        ['key' => 'asymmetric_link_delta_db', 'label' => 'Diferencia de SNR bidireccional para alerta (> dB)', 'unit' => 'dB', 'step' => '0.5', 'min' => '1'],
                        ['key' => 'asymmetric_link_window_h', 'label' => 'Ventana temporal del enlace', 'unit' => 'horas', 'step' => '1', 'min' => '1'],
                        ['key' => 'asymmetric_link_resolve_db', 'label' => 'Histéresis de diferencia SNR para resolver (≤ dB)', 'unit' => 'dB', 'step' => '0.5', 'min' => '0.5'],
                    ],
                ],
                [
                    'title' => 'Seguridad de Claves Públicas (key-security)',
                    'desc' => 'Detección de claves Curve25519 de baja entropía o sustituciones inesperadas.',
                    'toggle' => 'key_security_enabled',
                    'fields' => [
                        ['key' => 'key_security_min_unique_bytes', 'label' => 'Bytes únicos mínimos sobre 32 en clave pública', 'unit' => 'bytes', 'step' => '1', 'min' => '1', 'max' => '32'],
                        ['key' => 'key_security_resolve_h', 'label' => 'Horas sin reincidencia para resolver cambio de clave', 'unit' => 'horas', 'step' => '1', 'min' => '1'],
                    ],
                ],
                [
                    'title' => 'Firmware en CLIENT_BASE (client-base-fw)',
                    'desc' => 'Aviso en nodos CLIENT_BASE con firmware que introduce retardo tipo ROUTER_LATE.',
                    'toggle' => 'client_base_fw_enabled',
                    'fields' => [
                        ['key' => 'client_base_fw_min_major', 'label' => 'Versión mayor mínima afectada', 'unit' => 'mayor', 'step' => '1', 'min' => '1'],
                        ['key' => 'client_base_fw_min_minor', 'label' => 'Versión menor mínima afectada', 'unit' => 'menor', 'step' => '1', 'min' => '0'],
                        ['key' => 'client_base_fw_min_patch', 'label' => 'Parche mínimo afectado', 'unit' => 'parche', 'step' => '1', 'min' => '0'],
                    ],
                ],
            ],
            default => [],
        };
    }

    /**
     * Normaliza los interruptores booleanos (1/0) para que los controles select coincidan estrictamente.
     *
     * @param  array<string, array<string, float>>  $matrix
     * @return array<string, array<string, float|int>>
     */
    private function normalizarMatrizFormulario(array $matrix): array
    {
        $resultado = [];
        foreach ($matrix as $grp => $params) {
            $resultado[$grp] = [];
            foreach ($params as $key => $val) {
                if (str_ends_with($key, '_enabled')) {
                    $resultado[$grp][$key] = ((int) round($val)) !== 0 ? 1 : 0;
                } else {
                    $resultado[$grp][$key] = $val;
                }
            }
        }

        return $resultado;
    }

    /**
     * Realiza validaciones lógicas cruzadas en los umbrales por rol y reglas globales.
     */
    protected function validateThresholds(): void
    {
        // 1. Ningún parámetro numérico de ningún bloque puede ser negativo
        foreach (AlertThreshold::GROUPS as $group) {
            foreach (($this->umbrales[$group] ?? []) as $paramKey => $val) {
                if (is_numeric($val) && (float) $val < 0) {
                    throw ValidationException::withMessages([
                        "umbrales.{$group}.{$paramKey}" => __('admin.alert_thresholds.validation_positive'),
                    ]);
                }
            }
        }

        // 2. Validación cruzada de los 3 grupos de roles
        foreach (AlertThreshold::ROLE_GROUPS as $group) {
            $params = $this->umbrales[$group] ?? [];

            $hopRec = (float) ($params['hop_limit_recommended'] ?? 0);
            $hopWarn = (float) ($params['hop_limit_warning'] ?? 0);
            $hopCrit = (float) ($params['hop_limit_critical'] ?? 0);

            foreach ([
                'hop_limit_recommended' => $hopRec,
                'hop_limit_warning' => $hopWarn,
                'hop_limit_critical' => $hopCrit,
            ] as $hopKey => $hopVal) {
                if ($hopVal < 1 || $hopVal > 7) {
                    throw ValidationException::withMessages([
                        "umbrales.{$group}.{$hopKey}" => __('admin.alert_thresholds.validation_hops_range'),
                    ]);
                }
            }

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

            $batWarn = (float) ($params['battery_warning_pct'] ?? 0);
            $batCrit = (float) ($params['battery_critical_pct'] ?? 0);
            $batRes = (float) ($params['battery_resolution_pct'] ?? 0);
            $sunset = (float) ($params['sunset_battery_min_pct'] ?? 0);

            foreach ([
                'battery_warning_pct' => $batWarn,
                'battery_critical_pct' => $batCrit,
                'battery_resolution_pct' => $batRes,
                'sunset_battery_min_pct' => $sunset,
            ] as $batKey => $batVal) {
                if ($batVal < 0 || $batVal > 100) {
                    throw ValidationException::withMessages([
                        "umbrales.{$group}.{$batKey}" => __('admin.alert_thresholds.validation_percent_range'),
                    ]);
                }
            }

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
            if ($silCrit > 0 && $silWarn > $silCrit) {
                throw ValidationException::withMessages([
                    "umbrales.{$group}.silence_warning_h" => __('admin.alert_thresholds.validation_silence_order'),
                ]);
            }

            $reb5m = (float) ($params['reboot_loop_count_5m'] ?? 0);
            $reb10m = (float) ($params['reboot_loop_count_10m'] ?? 0);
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
                $minVal = (float) ($params[$minKey] ?? 0);
                $recVal = (float) ($params[$recKey] ?? 0);
                if ($minVal > $recVal) {
                    throw ValidationException::withMessages([
                        "umbrales.{$group}.{$minKey}" => __("admin.alert_thresholds.{$msgKey}"),
                    ]);
                }
            }
        }

        // 3. Validación cruzada de reglas globales
        $g = $this->umbrales[AlertThreshold::GROUP_GLOBAL] ?? [];
        if ($g === []) {
            return;
        }

        foreach ([
            'chutil_low_pct', 'chutil_med_pct', 'chutil_high_pct', 'chutil_resolve_pct',
            'airtime_low_pct', 'airtime_med_pct', 'airtime_high_pct', 'airtime_resolve_pct',
        ] as $pctKey) {
            $pctVal = (float) ($g[$pctKey] ?? 0);
            if ($pctVal < 0 || $pctVal > 100) {
                throw ValidationException::withMessages([
                    "umbrales.global.{$pctKey}" => __('admin.alert_thresholds.validation_percent_range'),
                ]);
            }
        }

        if (
            (float) ($g['chutil_resolve_pct'] ?? 0) > (float) ($g['chutil_low_pct'] ?? 0)
            || (float) ($g['chutil_low_pct'] ?? 0) > (float) ($g['chutil_med_pct'] ?? 0)
            || (float) ($g['chutil_med_pct'] ?? 0) > (float) ($g['chutil_high_pct'] ?? 0)
        ) {
            throw ValidationException::withMessages([
                'umbrales.global.chutil_low_pct' => __('admin.alert_thresholds.validation_global_ladder'),
            ]);
        }

        if (
            (float) ($g['airtime_resolve_pct'] ?? 0) > (float) ($g['airtime_low_pct'] ?? 0)
            || (float) ($g['airtime_low_pct'] ?? 0) > (float) ($g['airtime_med_pct'] ?? 0)
            || (float) ($g['airtime_med_pct'] ?? 0) > (float) ($g['airtime_high_pct'] ?? 0)
        ) {
            throw ValidationException::withMessages([
                'umbrales.global.airtime_low_pct' => __('admin.alert_thresholds.validation_global_ladder'),
            ]);
        }

        $sunsetHour = (float) ($g['sunset_battery_hour'] ?? 20);
        if ($sunsetHour < 0 || $sunsetHour > 23) {
            throw ValidationException::withMessages([
                'umbrales.global.sunset_battery_hour' => __('admin.alert_thresholds.validation_hour_range'),
            ]);
        }

        $uniqueBytes = (float) ($g['key_security_min_unique_bytes'] ?? 16);
        if ($uniqueBytes < 1 || $uniqueBytes > 32) {
            throw ValidationException::withMessages([
                'umbrales.global.key_security_min_unique_bytes' => __('admin.alert_thresholds.validation_key_bytes_range'),
            ]);
        }

        foreach ([
            ['reboot_loop_window_med_min', 'reboot_loop_window_high_min'],
            ['text_flood_low', 'text_flood_med'],
            ['text_flood_med', 'text_flood_high'],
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
        ] as [$lowerKey, $higherKey]) {
            if ((float) ($g[$lowerKey] ?? 0) > (float) ($g[$higherKey] ?? 0)) {
                throw ValidationException::withMessages([
                    "umbrales.global.{$lowerKey}" => __('admin.alert_thresholds.validation_global_ladder'),
                ]);
            }
        }
    }

    /**
     * Acciones de cabecera en la página.
     *
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('resetDefaultsAction')
                ->label(__('admin.alert_thresholds.btn_reset'))
                ->icon('heroicon-o-arrow-path')
                ->color('danger')
                ->requiresConfirmation()
                ->modalHeading(__('admin.alert_thresholds.reset_modal_heading'))
                ->modalDescription(__('admin.alert_thresholds.reset_modal_desc'))
                ->modalSubmitActionLabel(__('admin.alert_thresholds.btn_reset'))
                ->action(fn (AlertThresholdService $service) => $this->resetDefaults($service)),
        ];
    }
}
