<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Controllers\Api\V1\AlertsApiController;
use App\Support\AlertRuleRegistry;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

class AlertasController extends Controller
{
    /**
     * Catálogo enriquecido de metadatos de reglas del detector de anomalías.
     *
     * @return array{nombre: string, icono: string, categoria: string, descripcion: string, por_que: string, como_solucionar: string}
     */
    public static function infoRegla(string $reglaId): array
    {
        return AlertRuleRegistry::info($reglaId);
    }

    /**
     * Catálogo de las 8 provincias andaluzas con sus códigos ISO oficiales.
     *
     * @var array<string, string>
     */
    public const PROVINCIAS_ANDALUCIA = [
        'ES-AL' => 'Almería',
        'ES-CA' => 'Cádiz',
        'ES-CO' => 'Córdoba',
        'ES-GR' => 'Granada',
        'ES-H' => 'Huelva',
        'ES-J' => 'Jaén',
        'ES-MA' => 'Málaga',
        'ES-SE' => 'Sevilla',
    ];

    /**
     * Catálogo de provincias seleccionables en el filtro (exclusivamente las 8 provincias andaluzas).
     *
     * @return array<string, string>
     */
    public static function catalogoProvincias(): array
    {
        return self::PROVINCIAS_ANDALUCIA;
    }

    /**
     * Mapa plano de códigos ISO provinciales a nombres legibles para visualización de registros.
     *
     * @return array<string, string>
     */
    public static function catalogoProvinciasPlano(): array
    {
        return array_merge(self::PROVINCIAS_ANDALUCIA, [
            'ES-C' => 'A Coruña',
            'ES-AB' => 'Albacete',
            'ES-A' => 'Alicante / Alacant',
            'ES-O' => 'Asturias',
            'ES-AV' => 'Ávila',
            'ES-BA' => 'Badajoz',
            'ES-B' => 'Barcelona',
            'ES-BI' => 'Bizkaia',
            'ES-BU' => 'Burgos',
            'ES-CC' => 'Cáceres',
            'ES-S' => 'Cantabria',
            'ES-CS' => 'Castellón / Castelló',
            'ES-CE' => 'Ceuta',
            'ES-CR' => 'Ciudad Real',
            'ES-CU' => 'Cuenca',
            'ES-GI' => 'Girona',
            'ES-SS' => 'Gipuzkoa',
            'ES-GU' => 'Guadalajara',
            'ES-HU' => 'Huesca',
            'ES-PM' => 'Illes Balears',
            'ES-LE' => 'León',
            'ES-L' => 'Lleida',
            'ES-LO' => 'La Rioja',
            'ES-LU' => 'Lugo',
            'ES-M' => 'Madrid',
            'ES-ML' => 'Melilla',
            'ES-MU' => 'Murcia',
            'ES-NA' => 'Navarra',
            'ES-OR' => 'Ourense',
            'ES-P' => 'Palencia',
            'ES-GC' => 'Las Palmas',
            'ES-PO' => 'Pontevedra',
            'ES-SA' => 'Salamanca',
            'ES-TF' => 'Santa Cruz de Tenerife',
            'ES-SG' => 'Segovia',
            'ES-SO' => 'Soria',
            'ES-T' => 'Tarragona',
            'ES-TE' => 'Teruel',
            'ES-TO' => 'Toledo',
            'ES-V' => 'Valencia / València',
            'ES-VA' => 'Valladolid',
            'ES-VI' => 'Álava / Araba',
            'ES-ZA' => 'Zamora',
            'ES-Z' => 'Zaragoza',
        ]);
    }

    /**
     * Devuelve los códigos y alias reconocidos para una provincia concreta.
     *
     * @return list<string>
     */
    public static function codigosConAlias(string $code): array
    {
        $code = strtoupper(trim($code));

        return match ($code) {
            'ES-J', 'ES-JA' => ['ES-J', 'ES-JA'],
            'ES-PM', 'ES-IB' => ['ES-PM', 'ES-IB'],
            'ES-H' => ['ES-H'],
            default => [$code],
        };
    }

    /**
     * Resuelve el nombre legible de una provincia a partir de su código ISO o alias.
     */
    public static function nombreProvincia(?string $codigo): ?string
    {
        if ($codigo === null || trim($codigo) === '') {
            return null;
        }

        $c = strtoupper(trim($codigo));
        if ($c === 'FUERA') {
            return 'Fuera de España';
        }

        $alias = match ($c) {
            'ES-JA' => 'ES-J',
            'ES-IB' => 'ES-PM',
            default => $c,
        };

        $plano = self::catalogoProvinciasPlano();

        return $plano[$alias] ?? $c;
    }

    /**
     * Normaliza el parámetro de provincia recibido por URL.
     */
    public static function normalizarProvincia(?string $param): string
    {
        if ($param === null || trim($param) === '') {
            return 'espana';
        }

        $p = strtolower(trim($param));
        if (in_array($p, ['andalucia', 'and', 'al-andalus'], true)) {
            return 'andalucia';
        }
        if (in_array($p, ['espana', 'es', 'spain', 'all_spain', 'nacional', 'toda_espana'], true)) {
            return 'espana';
        }

        $pUpper = strtoupper($p);
        if (isset(self::PROVINCIAS_ANDALUCIA[$pUpper])) {
            return $pUpper;
        }

        // Aliases históricos de provincias andaluzas
        if ($pUpper === 'ES-JA') {
            return 'ES-J';
        }

        // Búsqueda por slug del nombre
        $slugParam = Str::slug($param);
        foreach (self::PROVINCIAS_ANDALUCIA as $code => $name) {
            if (Str::slug($name) === $slugParam || Str::slug($code) === $slugParam) {
                return $code;
            }
        }

        return 'espana';
    }

    /**
     * Normaliza y enriquece un registro de alerta para su renderizado consistente en vistas.
     *
     * @param  object|array<string, mixed>  $alerta
     * @return array<string, mixed>
     */
    public static function normalizarAlerta(object|array $alerta): array
    {
        $a = (array) $alerta;

        $nodoInfo = $a['nodo_info'] ?? null;
        if (is_string($nodoInfo)) {
            $nodoInfo = json_decode($nodoInfo, true) ?: [];
        } elseif (! is_array($nodoInfo)) {
            $nodoInfo = [];
        }
        $a['nodo_info'] = $nodoInfo;

        $datos = $a['datos'] ?? null;
        if (is_string($datos)) {
            $datos = json_decode($datos, true) ?: [];
        } elseif (! is_array($datos)) {
            $datos = [];
        }
        $a['datos'] = $datos;

        $nodos = $a['nodos'] ?? [];
        if (is_string($nodos)) {
            $nodos = str_replace(['{', '}'], '', $nodos);
            $nodos = $nodos ? explode(',', $nodos) : [];
        }
        $a['nodos'] = is_array($nodos) ? $nodos : [];

        $reglaId = (string) ($a['regla'] ?? '');
        $metaRegla = self::infoRegla($reglaId);

        $a['regla_nombre'] = $metaRegla['nombre'];
        $a['regla_icono'] = $metaRegla['icono'];
        $a['regla_categoria'] = $metaRegla['categoria'];
        $a['regla_por_que'] = $metaRegla['por_que'];
        $a['regla_como_solucionar'] = $metaRegla['como_solucionar'];

        $nodoId = (string) ($a['nodo'] ?? '');
        $a['nodo_es_global'] = empty($nodoId) || $nodoId === 'all';
        $a['nodo_codigo'] = $nodoId;
        $a['nodo_nombre_corto'] = $nodoInfo['corto'] ?? $nodoInfo['short'] ?? ($a['nodo_es_global'] ? null : $nodoId);
        $a['nodo_nombre_largo'] = $nodoInfo['largo'] ?? $nodoInfo['long'] ?? null;
        $a['nodo_rol'] = $nodoInfo['rol'] ?? $nodoInfo['role'] ?? null;

        $provinciaCodigo = $a['provincia'] ?? $nodoInfo['provincia'] ?? null;
        if (is_string($provinciaCodigo)) {
            $provinciaCodigo = trim($provinciaCodigo);
        }
        $a['nodo_provincia'] = $provinciaCodigo ?: null;
        $a['nodo_provincia_codigo'] = $provinciaCodigo ?: null;
        $a['nodo_provincia_nombre'] = self::nombreProvincia($provinciaCodigo ?: null);

        return $a;
    }

    /**
     * Catálogo canónico de temáticas o tipos de problemas para filtrado en la vista pública.
     *
     * @return array<string, array{nombre: string, icono: string, reglas: list<string>}>
     */
    public static function categoriasProblemas(): array
    {
        return AlertRuleRegistry::problemCategories();
    }

    /**
     * Listado público de alertas de la red.
     */
    public function index(Request $request): View
    {
        $estado = $request->query('estado');
        $riesgo = $request->query('riesgo');
        $problemaParam = $request->query('problemas', $request->query('problema'));
        $provinciaParam = $request->query('provincia', $request->query('ambito'));
        $provinciaFiltro = self::normalizarProvincia(is_string($provinciaParam) ? $provinciaParam : null);

        $detectorCalibrando = false;

        $categorias = self::categoriasProblemas();

        $problemasSeleccionados = [];
        if (is_string($problemaParam) && trim($problemaParam) !== '') {
            foreach (explode(',', $problemaParam) as $t) {
                $t = trim($t);
                if (isset($categorias[$t])) {
                    $problemasSeleccionados[] = $t;
                }
            }
        } elseif (is_array($problemaParam)) {
            foreach ($problemaParam as $t) {
                if (is_string($t) && isset($categorias[trim($t)])) {
                    $problemasSeleccionados[] = trim($t);
                }
            }
        }
        $problemasSeleccionados = array_values(array_unique($problemasSeleccionados));

        try {
            $query = DB::connection('alertas')
                ->table('api_alertas')
                ->orderByDesc('inicio_at')
                ->orderByDesc('id');

            if ($estado) {
                $query->where('estado', $estado);
            }
            if ($riesgo) {
                $query->where('riesgo', $riesgo);
            }
            if (! empty($problemasSeleccionados)) {
                $reglasAFiltrar = [];
                foreach ($problemasSeleccionados as $p) {
                    $reglasAFiltrar = array_merge($reglasAFiltrar, $categorias[$p]['reglas']);
                }
                $query->whereIn('regla', array_values(array_unique($reglasAFiltrar)));
            }

            // Filtrado por ámbito territorial / provincia
            $driver = DB::connection('alertas')->getDriverName();
            if ($provinciaFiltro === 'andalucia') {
                // Ámbito autonómico Andalucía: cualquiera de las 8 provincias andaluzas
                $codigosAndalucia = array_keys(self::PROVINCIAS_ANDALUCIA);
                $codigosAndaluciaConAlias = array_values(array_unique(array_merge($codigosAndalucia, ['ES-JA'])));
                $query->where(function ($q) use ($codigosAndaluciaConAlias, $driver) {
                    $q->whereIn('provincia', $codigosAndaluciaConAlias);
                    foreach ($codigosAndaluciaConAlias as $c) {
                        $escaped = str_replace("'", "''", $c);
                        if ($driver === 'pgsql') {
                            $q->orWhereRaw("'{$escaped}' = ANY(provincias)");
                            $q->orWhereRaw("nodo_info->>'provincia' = '{$escaped}'");
                        } elseif ($driver === 'sqlite') {
                            $q->orWhere('provincias', 'like', "%{$escaped}%");
                            $q->orWhere('nodo_info', 'like', "%\"provincia\":\"{$escaped}\"%");
                        }
                    }
                });
            } elseif ($provinciaFiltro === 'espana') {
                // Ámbito nacional por defecto: incluye provincias españolas y eventos sin provincia (null),
                // pero excluye explícitamente nodos marcados como 'FUERA' de España.
                $query->where(function ($q) use ($driver) {
                    $q->where(function ($sub) {
                        $sub->where('provincia', '!=', 'FUERA')
                            ->orWhereNull('provincia');
                    });
                    if ($driver === 'pgsql') {
                        $q->where(function ($sub) {
                            $sub->whereNull('provincias')
                                ->orWhereRaw("NOT ('FUERA' = ANY(provincias))");
                        });
                    }
                });
            } else {
                // Provincia individual (ej: ES-CA, ES-SE...)
                $codigos = self::codigosConAlias($provinciaFiltro);
                $query->where(function ($q) use ($codigos, $driver) {
                    $q->whereIn('provincia', $codigos);
                    foreach ($codigos as $c) {
                        $escaped = str_replace("'", "''", $c);
                        if ($driver === 'pgsql') {
                            $q->orWhereRaw("'{$escaped}' = ANY(provincias)");
                            $q->orWhereRaw("nodo_info->>'provincia' = '{$escaped}'");
                        } elseif ($driver === 'sqlite') {
                            $q->orWhere('provincias', 'like', "%{$escaped}%");
                            $q->orWhere('nodo_info', 'like', "%\"provincia\":\"{$escaped}\"%");
                        }
                    }
                });
            }

            /** @var LengthAwarePaginator<object> $paginador */
            $paginador = $query->paginate(15)->withQueryString();
            $alertas = $paginador->through(fn ($f) => self::normalizarAlerta($f));
        } catch (Throwable) {
            $detectorCalibrando = true;
            $alertas = new LengthAwarePaginator([], 0, 15);
        }

        $reglas = AlertsApiController::catalogoReglas(onlyEnabled: true);

        return view('alertas.index', [
            'alertas' => $alertas,
            'detectorCalibrando' => $detectorCalibrando,
            'reglas' => $reglas,
            'estadoFiltro' => $estado,
            'riesgoFiltro' => $riesgo,
            'problemasFiltro' => $problemasSeleccionados,
            'categoriasProblemas' => $categorias,
            'provinciaFiltro' => $provinciaFiltro,
            'provinciasCatalogo' => self::catalogoProvincias(),
            'catalogoProvinciasPlano' => self::catalogoProvinciasPlano(),
        ]);
    }

    /**
     * Detalle técnico e histórico de una alerta por identificador.
     */
    public function show(string $id): View
    {
        $idLimpio = strtoupper(trim($id));
        $alerta = null;
        try {
            $alerta = DB::connection('alertas')
                ->table('api_alertas')
                ->where('id', $idLimpio)
                ->first();

            // Fallback: si el identificador corresponde a una transición histórica, resolver su alerta
            if (! $alerta) {
                $transicion = DB::connection('alertas')
                    ->table('api_alertas_transiciones')
                    ->where('transicion_id', $idLimpio)
                    ->first();

                if ($transicion && ! empty($transicion->alerta_id)) {
                    $alerta = DB::connection('alertas')
                        ->table('api_alertas')
                        ->where('id', $transicion->alerta_id)
                        ->first();
                }
            }
        } catch (Throwable) {
            $alerta = null;
        }

        if (! $alerta) {
            throw new NotFoundHttpException("La alerta '{$id}' no existe o ha expirado.");
        }

        return view('alertas.show', [
            'alerta' => self::normalizarAlerta($alerta),
        ]);
    }
}
