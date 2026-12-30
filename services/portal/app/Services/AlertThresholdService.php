<?php

declare(strict_types=1);

namespace App\Services;

use App\Data\Ingest\MapaData;
use App\Models\AlertThreshold;
use App\Models\CoordinatedRouter;
use App\Support\AlertThresholdRegistry;
use Database\Seeders\AlertThresholdSeeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Servicio centralizado para la lectura en memoria RAM, calibración y sincronización
 * de los umbrales de alertas y diagnóstico entre servicios.
 */
class AlertThresholdService
{
    public const CACHE_KEY = 'alert_thresholds_matrix';

    public const CACHE_SEED_KEY = 'alert_thresholds_cache_seed';

    private const MEMORY_TTL_SECONDS = 5.0;

    /** @var array<string, array<string, float>>|null */
    private static ?array $memoryMatrix = null;

    private static string $memoryMatrixKey = '';

    private static float $memoryMatrixExpiresAt = 0.0;

    private static ?string $memorySeed = null;

    private static float $memorySeedExpiresAt = 0.0;

    /**
     * Limpia la memoización en RAM del proceso PHP actual.
     */
    public static function flushMemoryCache(): void
    {
        self::$memoryMatrix = null;
        self::$memoryMatrixKey = '';
        self::$memoryMatrixExpiresAt = 0.0;
        self::$memorySeed = null;
        self::$memorySeedExpiresAt = 0.0;
    }

    /**
     * Indica si conviene memoizar en memoria del proceso (cuando el store externo no es 'array').
     */
    private static function shouldUseProcessMemory(): bool
    {
        return config('cache.default') !== 'array';
    }

    /**
     * Devuelve la clave de caché versionada por hash de esquema para autoinvalidarse tras despliegues.
     */
    public static function versionedCacheKey(): string
    {
        return self::CACHE_KEY.':'.AlertThresholdRegistry::schemaHash();
    }

    /**
     * Devuelve la semilla actual de invalidación para cachés derivadas (Fuente::recordar, MapaData).
     * Devuelve cadena vacía mientras no se haya producido una edición o restauración explícita.
     */
    public static function currentCacheSeed(): string
    {
        $now = microtime(true);
        if (self::shouldUseProcessMemory() && self::$memorySeed !== null && $now < self::$memorySeedExpiresAt) {
            return self::$memorySeed;
        }

        try {
            $seed = (string) Cache::get(self::CACHE_SEED_KEY, '');
        } catch (Throwable) {
            $seed = '';
        }

        if (self::shouldUseProcessMemory()) {
            self::$memorySeed = $seed;
            self::$memorySeedExpiresAt = $now + self::MEMORY_TTL_SECONDS;
        }

        return $seed;
    }

    /**
     * Invalida tanto la matriz de umbrales como todas las cachés derivadas del portal y del mapa.
     */
    public function invalidateDerivedCaches(): void
    {
        self::flushMemoryCache();
        Cache::forget(self::CACHE_KEY);
        Cache::forget(self::versionedCacheKey());
        Cache::forever(self::CACHE_SEED_KEY, uniqid('th_', true));
        MapaData::invalidateCache();
    }

    /**
     * Resuelve el grupo operativo de roles correspondiente a un rol de Meshtastic.
     *
     * Grupo 1 (router): ROUTER, ROUTER_LATE, REPEATER.
     * Grupo 2 (client): CLIENT, CLIENT_HIDDEN, CLIENT_BASE.
     * Grupo 3 (client_mute): CLIENT_MUTE y resto de roles auxiliares (TRACKER, LOST_AND_FOUND, TAK, etc.).
     */
    public function resolveRoleGroup(?string $role): string
    {
        if ($role === null) {
            return AlertThreshold::GROUP_CLIENT_MUTE;
        }

        $rolNormalizado = strtoupper(trim($role));

        return match ($rolNormalizado) {
            'ROUTER', 'ROUTER_LATE', 'REPEATER' => AlertThreshold::GROUP_ROUTER,
            'CLIENT', 'CLIENT_HIDDEN', 'CLIENT_BASE' => AlertThreshold::GROUP_CLIENT,
            default => AlertThreshold::GROUP_CLIENT_MUTE,
        };
    }

    /**
     * Obtiene la matriz completa de umbrales desde la caché en memoria RAM.
     * Si la caché está vacía, la reconstruye desde la base de datos o carga los valores por defecto.
     *
     * @return array<string, array<string, float>>
     */
    public function getAllThresholds(): array
    {
        $cacheKey = self::versionedCacheKey();
        $now = microtime(true);

        if (
            self::shouldUseProcessMemory()
            && self::$memoryMatrix !== null
            && self::$memoryMatrixKey === $cacheKey
            && $now < self::$memoryMatrixExpiresAt
        ) {
            return self::$memoryMatrix;
        }

        $matrix = Cache::rememberForever($cacheKey, function (): array {
            $matrix = [];
            foreach (AlertThreshold::GROUPS as $group) {
                $matrix[$group] = [];
            }

            $dbAccessible = false;
            try {
                $thresholds = AlertThreshold::all();
                $dbAccessible = true;

                if ($thresholds->isEmpty()) {
                    $seeder = new AlertThresholdSeeder;
                    $seeder->run();
                    $thresholds = AlertThreshold::all();
                }

                foreach ($thresholds as $t) {
                    $matrix[$t->role_group][$t->parameter] = (float) $t->value_numeric;
                }
            } catch (Throwable $e) {
                Log::warning('No se pudieron leer los umbrales de base de datos; usando valores por defecto', [
                    'error' => $e->getMessage(),
                ]);
            }

            // Completar e insertar de forma no destructiva cualquier parámetro nuevo añadido en despliegues
            foreach (AlertThresholdSeeder::DEFAULTS as $group => $parameters) {
                foreach ($parameters as $parameter => $def) {
                    if (! isset($matrix[$group][$parameter])) {
                        $matrix[$group][$parameter] = (float) $def['value'];
                        if ($dbAccessible) {
                            try {
                                AlertThreshold::firstOrCreate(
                                    [
                                        'role_group' => $group,
                                        'parameter' => $parameter,
                                    ],
                                    [
                                        'value_numeric' => (float) $def['value'],
                                        'unit' => $def['unit'],
                                        'description' => $def['description'],
                                    ]
                                );
                            } catch (Throwable) {
                                // Ignorar fallos de escritura concurrente
                            }
                        }
                    }
                }
            }

            return $matrix;
        });

        if (self::shouldUseProcessMemory()) {
            self::$memoryMatrix = $matrix;
            self::$memoryMatrixKey = $cacheKey;
            self::$memoryMatrixExpiresAt = $now + self::MEMORY_TTL_SECONDS;
        }

        return $matrix;
    }

    /**
     * Obtiene un parámetro numérico específico para el rol Meshtastic dado.
     */
    public function getForRole(?string $role, string $parameter, ?float $default = null): float
    {
        $group = $this->resolveRoleGroup($role);

        return $this->getForGroup($group, $parameter, $default);
    }

    /**
     * Obtiene un parámetro numérico específico para un grupo de roles concreto.
     */
    public function getForGroup(string $group, string $parameter, ?float $default = null): float
    {
        $all = $this->getAllThresholds();

        if (isset($all[$group][$parameter])) {
            return (float) $all[$group][$parameter];
        }

        if ($default !== null) {
            return $default;
        }

        return (float) (AlertThresholdSeeder::DEFAULTS[$group][$parameter]['value'] ?? 0.0);
    }

    /**
     * Obtiene un parámetro numérico global del bloque de reglas transversales.
     */
    public function getGlobal(string $parameter, ?float $default = null): float
    {
        return $this->getForGroup(AlertThreshold::GROUP_GLOBAL, $parameter, $default);
    }

    /**
     * Obtiene todos los parámetros numéricos de un grupo de roles.
     *
     * @return array<string, float>
     */
    public function getAllForGroup(string $group): array
    {
        $all = $this->getAllThresholds();

        return $all[$group] ?? [];
    }

    /**
     * Persiste los umbrales modificados en base de datos, invalida la caché en RAM
     * y notifica en caliente al microservicio detector-alertas vía HTTP.
     *
     * @param  array<string, array<string, float|int|string>>  $matrix
     * @return array{success: bool, detector_notified: bool, message: string}
     */
    public function saveThresholds(array $matrix): array
    {
        $defaults = AlertThresholdSeeder::DEFAULTS;

        foreach ($matrix as $group => $parameters) {
            if (! in_array($group, AlertThreshold::GROUPS, true)) {
                continue;
            }

            foreach ($parameters as $parameter => $val) {
                $paramName = (string) $parameter;
                if (! AlertThresholdRegistry::isValidKey($group, $paramName)) {
                    continue;
                }
                if ($val === '' || $val === null || (! is_numeric($val) && ! is_bool($val))) {
                    continue;
                }
                $numVal = is_bool($val) ? ($val ? 1.0 : 0.0) : (float) $val;
                $unit = $defaults[$group][$paramName]['unit'] ?? 'number';
                $desc = $defaults[$group][$paramName]['description'] ?? null;

                AlertThreshold::updateOrCreate(
                    [
                        'role_group' => $group,
                        'parameter' => $paramName,
                    ],
                    [
                        'value_numeric' => $numVal,
                        'unit' => $unit,
                        'description' => $desc,
                    ]
                );
            }
        }

        // Invalidar matriz y todas las cachés derivadas (Fuente::recordar, MapaData)
        $this->invalidateDerivedCaches();

        // Obtener matriz fresca
        $freshMatrix = $this->getAllThresholds();

        // Notificar en caliente a detector-alertas
        $notified = $this->notifyDetector($freshMatrix);

        $msg = $notified
            ? 'Umbrales guardados y propagados en caliente al detector de alertas.'
            : 'Umbrales guardados en base de datos. El detector los aplicará en el próximo ciclo de sincronización.';

        return [
            'success' => true,
            'detector_notified' => $notified,
            'message' => $msg,
        ];
    }

    /**
     * Restablece todos los umbrales a los valores de fábrica predefinidos.
     *
     * @return array{success: bool, detector_notified: bool, message: string}
     */
    public function resetToDefaults(): array
    {
        $seeder = new AlertThresholdSeeder;
        $seeder->forceResetDefaults();

        $this->invalidateDerivedCaches();
        $freshMatrix = $this->getAllThresholds();
        $notified = $this->notifyDetector($freshMatrix);

        $msg = $notified
            ? 'Valores de fábrica restablecidos y sincronizados en vivo con el detector.'
            : 'Valores de fábrica restablecidos en base de datos. El detector los sincronizará periódicamente.';

        return [
            'success' => true,
            'detector_notified' => $notified,
            'message' => $msg,
        ];
    }

    /**
     * Devuelve los identificadores canónicos (!xxxxxxxx) de todos los routers conocidos o gestionados en Andalucía.
     *
     * @return list<string>
     */
    public function getRecognizedAndaluciaRouterIds(): array
    {
        try {
            $rawIds = CoordinatedRouter::query()
                ->recognizedInAndalucia()
                ->pluck('node_id')
                ->all();

            $normalized = [];
            foreach ($rawIds as $rawId) {
                $clean = ltrim(strtolower(trim((string) $rawId)), '!');
                if ($clean !== '') {
                    $normalized['!'.$clean] = true;
                }
            }

            $ids = array_keys($normalized);
            sort($ids);

            return $ids;
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Calcula la marca temporal UNIX más reciente entre umbrales y routers coordinados.
     */
    public function getLatestVersionTimestamp(): int
    {
        $maxTs = 0;

        foreach ([AlertThreshold::class, CoordinatedRouter::class] as $modelClass) {
            try {
                $raw = $modelClass::query()->max('updated_at');
                if ($raw instanceof \DateTimeInterface) {
                    $maxTs = max($maxTs, $raw->getTimestamp());
                } elseif (is_string($raw) && $raw !== '') {
                    $parsed = strtotime($raw);
                    if ($parsed !== false) {
                        $maxTs = max($maxTs, $parsed);
                    }
                }
            } catch (Throwable) {
                // Ignorar si alguna tabla no está disponible durante migraciones o pruebas aisladas
            }
        }

        return $maxTs;
    }

    /**
     * Sincroniza en caliente los umbrales y la lista de routers conocidos de Andalucía hacia detector-alertas.
     */
    public function syncWithDetector(): bool
    {
        return $this->notifyDetector($this->getAllThresholds());
    }

    /**
     * Envía una notificación HTTP POST al microservicio detector-alertas para recargar en RAM.
     *
     * @param  array<string, array<string, float>>  $matrix
     */
    public function notifyDetector(array $matrix, ?int $version = null): bool
    {
        $baseUrl = trim((string) config('servicios.detector_api.url', ''));
        if ($baseUrl === '') {
            $baseUrl = 'http://detector-alertas:8080';
        }
        $url = rtrim($baseUrl, '/').'/internal/recargar-umbrales';
        $secret = (string) config('servicios.detector_api.secret', '');
        $timeout = (int) config('servicios.detector_api.timeout', 5);
        $latestTs = $this->getLatestVersionTimestamp();
        $v = $version ?? ($latestTs > 0 ? $latestTs : time());
        $routersCoordinados = $this->getRecognizedAndaluciaRouterIds();

        try {
            $response = Http::timeout($timeout)
                ->acceptJson()
                ->withHeaders([
                    'X-Internal-Secret' => $secret,
                ])
                ->post($url, [
                    'version' => $v,
                    'umbrales' => $matrix,
                    'routers_coordinados' => $routersCoordinados,
                ]);

            if ($response->successful()) {
                Log::info('Umbrales sincronizados con éxito en detector-alertas', [
                    'status' => $response->status(),
                    'body' => $response->json(),
                ]);

                return true;
            }

            Log::warning('Respuesta no satisfactoria al notificar umbrales a detector-alertas', [
                'status' => $response->status(),
                'body' => $response->body(),
            ]);

            return false;
        } catch (Throwable $e) {
            Log::warning('No se pudo conectar con detector-alertas para sincronizar umbrales en caliente', [
                'url' => $url,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * Retorna la matriz de valores de fábrica.
     *
     * @return array<string, array<string, array{value: float, unit: string, description: string}>>
     */
    public function getDefaultMatrix(): array
    {
        return AlertThresholdSeeder::DEFAULTS;
    }
}
