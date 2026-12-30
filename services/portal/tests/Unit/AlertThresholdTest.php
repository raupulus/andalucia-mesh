<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Data\Ingest\Diagnostico;
use App\Filament\Resources\CoordinatedRouters\Pages\ListCoordinatedRouters;
use App\Models\AlertThreshold;
use App\Services\AlertThresholdService;
use Database\Seeders\AlertThresholdSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Pruebas unitarias para el modelo AlertThreshold y el servicio AlertThresholdService.
 */
class AlertThresholdTest extends TestCase
{
    use RefreshDatabase;

    protected AlertThresholdService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(AlertThresholdService::class);
    }

    /**
     * Verifica la resolución estricta de roles Meshtastic a los 3 grupos canónicos.
     */
    public function test_resolucion_grupos_de_roles(): void
    {
        // Grupo 1: router (infraestructura)
        $this->assertSame(AlertThreshold::GROUP_ROUTER, $this->service->resolveRoleGroup('ROUTER'));
        $this->assertSame(AlertThreshold::GROUP_ROUTER, $this->service->resolveRoleGroup('router'));
        $this->assertSame(AlertThreshold::GROUP_ROUTER, $this->service->resolveRoleGroup('ROUTER_LATE'));
        $this->assertSame(AlertThreshold::GROUP_ROUTER, $this->service->resolveRoleGroup('REPEATER'));

        // Grupo 2: client (clientes fijos y estándar)
        $this->assertSame(AlertThreshold::GROUP_CLIENT, $this->service->resolveRoleGroup('CLIENT'));
        $this->assertSame(AlertThreshold::GROUP_CLIENT, $this->service->resolveRoleGroup('client_hidden'));
        $this->assertSame(AlertThreshold::GROUP_CLIENT, $this->service->resolveRoleGroup('CLIENT_BASE'));

        // Grupo 3: client_mute (personales y resto de roles auxiliares)
        $this->assertSame(AlertThreshold::GROUP_CLIENT_MUTE, $this->service->resolveRoleGroup('CLIENT_MUTE'));
        $this->assertSame(AlertThreshold::GROUP_CLIENT_MUTE, $this->service->resolveRoleGroup('TRACKER'));
        $this->assertSame(AlertThreshold::GROUP_CLIENT_MUTE, $this->service->resolveRoleGroup('LOST_AND_FOUND'));
        $this->assertSame(AlertThreshold::GROUP_CLIENT_MUTE, $this->service->resolveRoleGroup('TAK'));
        $this->assertSame(AlertThreshold::GROUP_CLIENT_MUTE, $this->service->resolveRoleGroup(null));
        $this->assertSame(AlertThreshold::GROUP_CLIENT_MUTE, $this->service->resolveRoleGroup('DESCONOCIDO'));
    }

    /**
     * Verifica que el seeder inserta la totalidad de los 164 parámetros de la matriz calibrada (roles + reglas globales).
     */
    public function test_seeder_matriz_calibrada_completa(): void
    {
        $this->seed(AlertThresholdSeeder::class);

        $this->assertDatabaseCount('alert_thresholds', 164);

        // Comprobar parámetros del grupo router
        $this->assertDatabaseHas('alert_thresholds', [
            'role_group' => 'router',
            'parameter' => 'hop_limit_warning',
            'value_numeric' => 5.0,
        ]);
        $this->assertDatabaseHas('alert_thresholds', [
            'role_group' => 'router',
            'parameter' => 'battery_warning_pct',
            'value_numeric' => 60.0,
        ]);
        $this->assertDatabaseHas('alert_thresholds', [
            'role_group' => 'router',
            'parameter' => 'reboots_weekly_warning',
            'value_numeric' => 5.0,
        ]);

        // Comprobar parámetros del grupo client
        $this->assertDatabaseHas('alert_thresholds', [
            'role_group' => 'client',
            'parameter' => 'hop_limit_warning',
            'value_numeric' => 6.0,
        ]);
        $this->assertDatabaseHas('alert_thresholds', [
            'role_group' => 'client',
            'parameter' => 'battery_warning_pct',
            'value_numeric' => 35.0,
        ]);

        // Comprobar parámetros globales de reglas operativas
        $this->assertDatabaseHas('alert_thresholds', [
            'role_group' => 'global',
            'parameter' => 'config_intervals_enabled',
            'value_numeric' => 1.0,
        ]);
        $this->assertSame(20.0, $this->service->getGlobal('chutil_low_pct'));
        $this->assertSame(4.0, $this->service->getGlobal('airtime_low_pct'));
    }

    /**
     * Verifica la lectura en memoria RAM mediante Cache y su invalidación al guardar cambios.
     */
    public function test_cache_ram_e_invalidacion_al_guardar(): void
    {
        $this->seed(AlertThresholdSeeder::class);

        // Primera llamada: puebla la caché versionada por esquema
        $cacheKey = AlertThresholdService::versionedCacheKey();
        Cache::forget($cacheKey);
        $this->assertFalse(Cache::has($cacheKey));

        $thresholds = $this->service->getAllThresholds();
        $this->assertTrue(Cache::has($cacheKey));
        $this->assertSame(5.0, $thresholds['router']['hop_limit_warning']);

        // Modificar umbral y guardar
        $nuevos = $thresholds;
        $nuevos['router']['hop_limit_warning'] = 4.0;

        $this->service->saveThresholds($nuevos);

        // La caché debe contener el nuevo valor
        $fresh = $this->service->getAllThresholds();
        $this->assertSame(4.0, $fresh['router']['hop_limit_warning']);
        $this->assertSame(4.0, $this->service->getForRole('ROUTER', 'hop_limit_warning'));
    }

    /**
     * Verifica que con CACHE_STORE=database la memoización en RAM del proceso evita
     * lecturas SQL repetitivas en bucles y se invalida al instante al guardar cambios.
     */
    public function test_memoizacion_ram_en_cache_database_evita_consultas_repetidas(): void
    {
        $this->seed(AlertThresholdSeeder::class);

        $driverAnterior = config('cache.default');
        config(['cache.default' => 'database']);
        Cache::setDefaultDriver('database');
        AlertThresholdService::flushMemoryCache();

        try {
            // Poblar caché en BD y RAM en la primera lectura
            $this->assertSame(5.0, $this->service->getForRole('ROUTER', 'hop_limit_warning'));

            DB::flushQueryLog();
            DB::enableQueryLog();

            // 50 lecturas consecutivas en bucle deben resolverse 100 % en RAM (0 consultas SQL)
            for ($i = 0; $i < 50; $i++) {
                $this->assertSame(5.0, $this->service->getForRole('ROUTER', 'hop_limit_warning'));
                $this->assertSame(20.0, $this->service->getGlobal('chutil_low_pct'));
                $this->assertIsString(AlertThresholdService::currentCacheSeed());
            }

            $consultasEnBucle = DB::getQueryLog();
            DB::disableQueryLog();

            // Como mucho 1 consulta inicial para currentCacheSeed; 0 para la matriz memoizada
            $this->assertLessThanOrEqual(
                1,
                count($consultasEnBucle),
                'Se ejecutaron consultas SQL repetitivas dentro del bucle con CACHE_STORE=database'
            );

            // Al guardar un cambio, la memoización RAM debe invalidarse al instante
            $matrix = $this->service->getAllThresholds();
            $matrix['router']['hop_limit_warning'] = 3.0;
            $this->service->saveThresholds($matrix);

            $this->assertSame(3.0, $this->service->getForRole('ROUTER', 'hop_limit_warning'));
        } finally {
            AlertThresholdService::flushMemoryCache();
            config(['cache.default' => $driverAnterior]);
            Cache::setDefaultDriver((string) $driverAnterior);
        }
    }

    /**
     * Verifica que el diagnóstico de nodo evalúa de acuerdo con los umbrales dinámicos.
     */
    public function test_diagnostico_nodo_utiliza_umbrales_dinamicos(): void
    {
        $this->seed(AlertThresholdSeeder::class);

        // Crear tablas temporales de ingesta en SQLite
        Schema::connection('ingesta')->dropIfExists('api_nodes');
        Schema::connection('ingesta')->create('api_nodes', function ($table) {
            $table->string('id')->primary();
            $table->string('short_name')->nullable();
            $table->string('long_name')->nullable();
            $table->string('role')->nullable();
            $table->string('hw_model')->nullable();
            $table->string('firmware')->nullable();
            $table->string('province')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->string('last_seen')->nullable();
            $table->integer('hop_start_last')->nullable();
            $table->boolean('is_gateway')->default(false);
            $table->boolean('is_router')->default(false);
        });

        Schema::connection('ingesta')->dropIfExists('api_node_intervals');
        Schema::connection('ingesta')->create('api_node_intervals', function ($table) {
            $table->string('node_id');
            $table->string('portnum');
            $table->string('variant')->nullable();
            $table->double('median_interval_s')->nullable();
        });

        Schema::connection('ingesta')->dropIfExists('api_node_battery_daily');
        Schema::connection('ingesta')->create('api_node_battery_daily', function ($table) {
            $table->string('node_id');
            $table->date('day');
            $table->integer('min_level')->nullable();
        });

        Schema::connection('ingesta')->dropIfExists('api_node_reboots_daily');
        Schema::connection('ingesta')->create('api_node_reboots_daily', function ($table) {
            $table->string('node_id');
            $table->date('day');
            $table->integer('reboots')->default(0);
        });

        // Simulamos un nodo cliente en ingesta
        DB::connection('ingesta')->table('api_nodes')->insert([
            'id' => '!testnode1',
            'short_name' => 'NODE',
            'long_name' => 'Test Node',
            'role' => 'CLIENT',
            'hw_model' => 'T-Beam',
            'firmware' => '2.5.0',
            'province' => 'ES-CA',
            'last_seen' => now()->toIso8601String(),
            'hop_start_last' => 6,
            'is_gateway' => false,
            'is_router' => false,
        ]);

        $diagnostico = new Diagnostico($this->service);

        // Con los umbrales por defecto para CLIENT (hop_limit_warning = 6, hop_limit_critical = 7):
        // hop_start_last = 6 debe generar aviso (saltos_altos)
        $res = $diagnostico->obtenerDiagnostico('!testnode1');
        $this->assertNotNull($res->datos);
        $hallazgos = collect($res->datos['findings']);
        $this->assertTrue($hallazgos->contains('clave', 'saltos_altos'));

        // Modificamos el umbral de aviso para CLIENT a 7 (para que 6 ya no sea aviso)
        $matrix = $this->service->getAllThresholds();
        $matrix['client']['hop_limit_warning'] = 7.0;
        $this->service->saveThresholds($matrix);

        // Limpiar caché de Fuente::recordar
        Cache::flush();

        $res2 = $diagnostico->obtenerDiagnostico('!testnode1');
        $this->assertNotNull($res2->datos);
        $hallazgos2 = collect($res2->datos['findings']);
        $this->assertFalse($hallazgos2->contains('clave', 'saltos_altos'));

        // Restaurar tablas de ejemplo SQLite para no afectar a pruebas posteriores en la misma conexión
        DB::connection('ingesta')->table('api_nodes')->where('id', '!testnode1')->delete();
        ListCoordinatedRouters::ensureApiRoutersTableExists();
        ListCoordinatedRouters::ensureApiRoutersTableExists();
    }
}
