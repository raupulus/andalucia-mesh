<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Data\Ingest\Diagnostico;
use App\Data\Ingest\MapaData;
use App\Filament\Pages\GestionUmbralesAlertas;
use App\Models\AlertThreshold;
use App\Services\AlertThresholdService;
use App\Support\AlertRuleRegistry;
use App\Support\AlertThresholdRegistry;
use Database\Seeders\AlertThresholdSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AlertContractParityTest extends TestCase
{
    use RefreshDatabase;

    public function test_paridad_1_a_1_de_umbrales_entre_portal_detector_ui_y_validacion(): void
    {
        $defaults = AlertThresholdSeeder::DEFAULTS;

        // 1. Verificar cobertura 100 % en AlertThresholdRegistry
        $this->assertSame(
            array_keys($defaults[AlertThreshold::GROUP_ROUTER]),
            array_keys(AlertThresholdRegistry::ROLE_SPECS),
            'Desajuste de claves de rol entre AlertThresholdSeeder y AlertThresholdRegistry::ROLE_SPECS'
        );
        $this->assertSame(
            array_keys($defaults[AlertThreshold::GROUP_GLOBAL]),
            array_keys(AlertThresholdRegistry::GLOBAL_SPECS),
            'Desajuste de claves globales entre AlertThresholdSeeder y AlertThresholdRegistry::GLOBAL_SPECS'
        );

        // 2. Verificar que el 100 % de las claves de rol tienen input y @error en Blade
        $blade = (string) file_get_contents(resource_path('views/filament/pages/gestion-umbrales-alertas.blade.php'));
        foreach (array_keys(AlertThresholdRegistry::ROLE_SPECS) as $roleKey) {
            $this->assertStringContainsString(
                'umbrales.{{ $activeTab }}.'.$roleKey,
                $blade,
                "Falta input wire:model en Blade para el umbral por rol '{$roleKey}'"
            );
            $this->assertStringContainsString(
                '@error("umbrales.{$activeTab}.'.$roleKey.'")',
                $blade,
                "Falta bloque @error en Blade para el umbral por rol '{$roleKey}'"
            );
        }

        // 3. Verificar que el 100 % de las claves globales están expuestas en getGlobalCards()
        $page = new GestionUmbralesAlertas;
        $uiGlobalKeys = [];
        foreach (['channel', 'antispam', 'topology'] as $tab) {
            foreach ($page->getGlobalCards($tab) as $card) {
                if (isset($card['toggle'])) {
                    $uiGlobalKeys[] = $card['toggle'];
                }
                foreach ($card['toggles'] ?? [] as $tg) {
                    $uiGlobalKeys[] = $tg['key'];
                }
                foreach ($card['fields'] as $field) {
                    $uiGlobalKeys[] = $field['key'];
                }
            }
        }
        $expectedGlobal = array_keys(AlertThresholdRegistry::GLOBAL_SPECS);
        sort($uiGlobalKeys);
        sort($expectedGlobal);
        $this->assertSame($expectedGlobal, $uiGlobalKeys, 'Faltan o sobran parámetros globales en GestionUmbralesAlertas::getGlobalCards()');

        // 4. Contraste cruzado directo contra detector/motor/umbrales.py del microservicio Python
        $pythonPath = base_path('../detector-alertas/detector/motor/umbrales.py');
        $this->assertFileExists($pythonPath);
        $pyContent = (string) file_get_contents($pythonPath);

        foreach (array_keys(AlertThresholdRegistry::GLOBAL_SPECS) as $gKey) {
            $this->assertMatchesRegularExpression(
                '/\b'.preg_quote($gKey, '/').'\s*:\s*(int|float)\s*=/',
                $pyContent,
                "El umbral global '{$gKey}' no existe en UmbralesGlobal de detector/motor/umbrales.py"
            );
        }
        foreach (array_keys(AlertThresholdRegistry::ROLE_SPECS) as $rKey) {
            $this->assertMatchesRegularExpression(
                '/\b'.preg_quote($rKey, '/').'\s*:\s*(int|float)\s*=/',
                $pyContent,
                "El umbral por rol '{$rKey}' no existe en UmbralesGrupo de detector/motor/umbrales.py"
            );
        }
    }

    public function test_paridad_1_a_1_de_reglas_entre_portal_y_reglas_yaml_del_detector(): void
    {
        $yamlPath = base_path('../detector-alertas/config/reglas.yaml');
        $this->assertFileExists($yamlPath);
        $lines = file($yamlPath, FILE_IGNORE_NEW_LINES) ?: [];

        $activeYamlRules = [];
        $currentRule = null;
        foreach ($lines as $line) {
            if (preg_match('/^([a-z0-9-]+):\s*$/', $line, $m)) {
                $candidate = $m[1];
                $currentRule = in_array($candidate, ['general', 'silencios'], true) ? null : $candidate;
            } elseif ($currentRule !== null && preg_match('/^\s+activa:\s*true\b/', $line)) {
                $activeYamlRules[] = $currentRule;
            }
        }
        sort($activeYamlRules);

        $portalDefs = AlertRuleRegistry::definitions();
        $portalRules = array_keys($portalDefs);
        sort($portalRules);

        $this->assertSame($activeYamlRules, $portalRules, 'Desajuste entre reglas activas de reglas.yaml y AlertRuleRegistry');

        // Todas las reglas deben pertenecer a una categoría temática de /alertas y tener interruptor *_enabled
        $categorized = [];
        foreach (AlertRuleRegistry::problemCategories() as $cat) {
            foreach ($cat['reglas'] as $rId) {
                $categorized[] = $rId;
            }
        }
        sort($categorized);
        $this->assertSame($portalRules, $categorized, 'Alguna regla activa quedó fuera de problemCategories() en /alertas');

        foreach ($portalDefs as $ruleId => $def) {
            $this->assertArrayHasKey(
                $def['toggle_key'],
                AlertThresholdRegistry::GLOBAL_SPECS,
                "Falta el interruptor '{$def['toggle_key']}' para la regla '{$ruleId}'"
            );
        }
    }

    public function test_seeder_no_sobrescribe_produccion_y_autoinserta_nuevos_parametros(): void
    {
        $service = app(AlertThresholdService::class);
        $service->getAllThresholds();

        // Personalizar un umbral como operador en producción
        AlertThreshold::query()
            ->where('role_group', 'router')
            ->where('parameter', 'hop_limit_warning')
            ->update(['value_numeric' => 4.0]);

        // Ejecutar el seeder estándar de despliegue: NO debe pisar el 4.0 personalizado
        (new AlertThresholdSeeder)->run();
        $this->assertDatabaseHas('alert_thresholds', [
            'role_group' => 'router',
            'parameter' => 'hop_limit_warning',
            'value_numeric' => 4.0,
        ]);

        // Simular actualización desde versión anterior a la que le falta un parámetro nuevo en DB
        AlertThreshold::query()
            ->where('role_group', 'global')
            ->where('parameter', 'client_base_fw_min_patch')
            ->delete();
        $service->invalidateDerivedCaches();

        $matrix = $service->getAllThresholds();
        $this->assertSame(17.0, $matrix['global']['client_base_fw_min_patch']);
        $this->assertDatabaseHas('alert_thresholds', [
            'role_group' => 'global',
            'parameter' => 'client_base_fw_min_patch',
            'value_numeric' => 17.0,
        ]);
        $this->assertSame(4.0, $matrix['router']['hop_limit_warning']);
    }

    public function test_propagacion_instantanea_a_catalogo_mapa_y_diagnostico_al_editar_umbral(): void
    {
        Http::fake(['*/internal/recargar-umbrales' => Http::response(['status' => 'reloaded'], 200)]);

        $service = app(AlertThresholdService::class);
        $mapaData = app(MapaData::class);

        $payloadAntes = $mapaData->obtenerNodosPayload();
        $respCatAntes = $this->getJson('/api/v1/alerts/catalog')->assertOk();
        $this->assertArrayHasKey('risks', $respCatAntes->json());
        $this->assertArrayHasKey('types', $respCatAntes->json());
        $this->assertArrayHasKey('rules', $respCatAntes->json());
        $totalAntes = (int) $respCatAntes->json('count');

        // Desactivar client-base-fw y cambiar chutil_high_pct a 47.5 %
        $service->saveThresholds([
            'global' => [
                'client_base_fw_enabled' => 0,
                'chutil_high_pct' => 47.5,
            ],
        ]);

        // 1. El catálogo API refleja inmediatamente la baja de client-base-fw y el nuevo 47.5 %
        $respCatDespues = $this->getJson('/api/v1/alerts/catalog')->assertOk();
        $this->assertSame($totalAntes - 1, $respCatDespues->json('count'));
        $chutilItem = collect($respCatDespues->json('items'))->firstWhere('rule_id', 'chutil-high');
        $this->assertNotNull($chutilItem);
        $this->assertStringContainsString('47.5 %', (string) $chutilItem['description']);

        // 2. El payload de nodos de /mapa invalida su caché y recalcula nuevo ETag
        $payloadDespues = $mapaData->obtenerNodosPayload();
        $this->assertNotSame($payloadAntes['etag'], $payloadDespues['etag']);
    }

    public function test_validacion_estricta_rechaza_vacios_pesos_invalidos_y_resuelve_pestana(): void
    {
        $service = app(AlertThresholdService::class);
        $matrix = $service->getAllThresholds();

        // 1. Campo vacío nunca pasa a 0.0 silencioso
        $badEmpty = $matrix;
        $badEmpty['global']['poll_abuse_low'] = '';
        try {
            AlertThresholdRegistry::validateMatrix($badEmpty);
            $this->fail('Debió lanzar ValidationException por campo vacío');
        } catch (ValidationException $e) {
            $firstKey = (string) array_key_first($e->errors());
            $this->assertSame('umbrales.global.poll_abuse_low', $firstKey);
            $this->assertSame('antispam', AlertThresholdRegistry::tabForErrorKey($firstKey));
        }

        // 2. Pesos de saturación provincial que no suman 1.0
        $badWeights = $matrix;
        $badWeights['global']['chutil_weight_routers'] = 0.8;
        $badWeights['global']['chutil_weight_clients'] = 0.8;
        $this->expectException(ValidationException::class);
        AlertThresholdRegistry::validateMatrix($badWeights);
    }

    public function test_diagnostico_incorpora_automaticamente_alertas_abiertas_de_api_alertas(): void
    {
        // Preparar esquema mínimo en conexiones de prueba ingesta y alertas
        DB::connection('ingesta')->statement('CREATE TABLE IF NOT EXISTS api_nodes (id TEXT PRIMARY KEY, short_name TEXT, long_name TEXT, role TEXT, hw_model TEXT, firmware TEXT, province TEXT, last_seen TEXT, hop_start_last INTEGER, is_gateway INTEGER, is_router INTEGER)');
        DB::connection('ingesta')->statement('CREATE TABLE IF NOT EXISTS api_node_intervals (node_id TEXT, portnum TEXT, variant TEXT, median_interval_s REAL)');
        DB::connection('ingesta')->statement('CREATE TABLE IF NOT EXISTS api_node_battery_daily (node_id TEXT, day TEXT, min_level REAL)');
        DB::connection('ingesta')->statement('CREATE TABLE IF NOT EXISTS api_node_reboots_daily (node_id TEXT, day TEXT, reboots INTEGER)');
        DB::connection('alertas')->statement('CREATE TABLE IF NOT EXISTS api_alertas (id TEXT PRIMARY KEY, regla TEXT, nodo TEXT, riesgo TEXT, tipo TEXT, mensaje TEXT, estado TEXT, inicio_at TEXT)');

        DB::connection('ingesta')->table('api_nodes')->updateOrInsert(
            ['id' => '!abcd1234'],
            [
                'short_name' => 'TST1',
                'long_name' => 'Nodo Test Escalabilidad',
                'role' => 'CLIENT',
                'hw_model' => 'HELTEC_V3',
                'firmware' => '2.6.11',
                'province' => 'ES-SE',
                'last_seen' => gmdate('Y-m-d\TH:i:s\Z'),
                'hop_start_last' => 3,
                'is_gateway' => 0,
                'is_router' => 0,
            ]
        );

        DB::connection('alertas')->table('api_alertas')->updateOrInsert(
            ['id' => '01JTESTNEWALERTRULE0000001'],
            [
                'regla' => 'regla-futura-25',
                'nodo' => '!abcd1234',
                'riesgo' => 'alto',
                'tipo' => 'clientes',
                'mensaje' => 'Condición futura detectada automáticamente en el nodo',
                'estado' => 'abierta',
                'inicio_at' => gmdate('Y-m-d\TH:i:s\Z'),
            ]
        );

        $diag = app(Diagnostico::class)->obtenerDiagnostico('!abcd1234');
        $datos = (array) $diag->datos;
        $claves = array_column($datos['findings'] ?? [], 'clave');
        $this->assertContains('alerta_regla-futura-25', $claves);

        // Limpiar nodo de prueba para no interferir con otras suites SQLite compartidas
        DB::connection('ingesta')->table('api_nodes')->where('id', '!abcd1234')->delete();
    }
}
