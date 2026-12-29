<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\AlertThresholdService;
use App\Support\AlertRuleRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

class AlertsApiController extends Controller
{
    /**
     * Catálogo canónico de las reglas operativas del detector de anomalías con umbrales vigentes.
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
    public static function catalogoReglas(bool $onlyEnabled = false): array
    {
        return AlertRuleRegistry::catalog(null, $onlyEnabled);
    }

    /**
     * GET /api/v1/alerts/catalog
     */
    public function catalog(AlertThresholdService $thresholdService): JsonResponse
    {
        $registro = collect(AlertRuleRegistry::catalog($thresholdService, onlyEnabled: true))->keyBy('rule_id');
        $risks = AlertRuleRegistry::risks();
        $types = AlertRuleRegistry::types();

        try {
            $filasRiesgos = DB::connection('alertas')
                ->table('api_catalogo')
                ->where('clase', 'riesgo')
                ->orderBy('orden')
                ->get();
            if ($filasRiesgos->isNotEmpty()) {
                $risks = $filasRiesgos->map(fn ($r) => [
                    'id' => (string) $r->id,
                    'name' => (string) $r->nombre,
                    'description' => (string) $r->descripcion,
                ])->values()->all();
            }

            $filasTipos = DB::connection('alertas')
                ->table('api_catalogo')
                ->where('clase', 'tipo')
                ->orderBy('orden')
                ->get();
            if ($filasTipos->isNotEmpty()) {
                $types = $filasTipos->map(fn ($t) => [
                    'id' => (string) $t->id,
                    'name' => (string) $t->nombre,
                    'description' => (string) $t->descripcion,
                ])->values()->all();
            }

            $filasReglas = DB::connection('alertas')
                ->table('api_catalogo')
                ->where('clase', 'regla')
                ->orderBy('orden')
                ->get();

            if ($filasReglas->isNotEmpty()) {
                $combinadas = [];
                $vistasDb = [];
                foreach ($filasReglas as $f) {
                    $rid = (string) $f->id;
                    $vistasDb[$rid] = true;

                    // Respetar tanto el estado de api_catalogo como el interruptor dinámico del panel
                    if (! ((bool) $f->activa) || ! AlertRuleRegistry::isEnabled($rid, $thresholdService)) {
                        continue;
                    }

                    $base = $registro->get($rid);
                    if ($base !== null) {
                        $combinadas[] = $base;
                    } else {
                        $combinadas[] = [
                            'id' => $rid,
                            'rule_id' => $rid,
                            'name' => (string) ($f->nombre ?: $rid),
                            'risk' => 'medio',
                            'risks' => ['medio'],
                            'type' => 'infraestructura',
                            'types' => ['infraestructura'],
                            'phase' => (string) ($f->fase ?: 'ampliacion'),
                            'affects_mesh' => (bool) ($f->afecta_malla ?? false),
                            'description' => (string) ($f->descripcion ?: ''),
                        ];
                    }
                }

                // Garantizar que ninguna regla activa del registro se pierda si api_catalogo aún no sincronizó
                foreach ($registro as $rid => $item) {
                    if (! isset($vistasDb[$rid])) {
                        $combinadas[] = $item;
                    }
                }
                $reglas = $combinadas;
            } else {
                $reglas = array_values($registro->all());
            }
        } catch (Throwable) {
            $reglas = array_values($registro->all());
        }

        return response()->json([
            'generated_at' => gmdate('Y-m-d\TH:i:s\Z'),
            'stale' => false,
            'count' => count($reglas),
            'risks' => $risks,
            'types' => $types,
            'items' => $reglas,
            'rules' => $reglas,
        ], 200, [
            'Cache-Control' => 'public, max-age=60',
            'X-Cache' => 'HIT',
        ]);
    }

    /**
     * GET /api/v1/alerts
     */
    public function index(Request $request): JsonResponse
    {
        $state = $request->query('state');
        $risk = $request->query('risk');
        $type = $request->query('type');
        $limit = max(1, min(500, (int) $request->query('limit', 50)));

        $items = [];
        try {
            $query = DB::connection('alertas')
                ->table('api_alertas')
                ->limit($limit);

            if ($state !== null) {
                $query->where('estado', $state);
            }
            if ($risk !== null) {
                $query->where('riesgo', $risk);
            }
            if ($type !== null) {
                $query->where('tipo', $type);
            }

            $filas = $query->orderByDesc('inicio_at')->get();
            foreach ($filas as $f) {
                $items[] = (array) $f;
            }
        } catch (Throwable) {
            $items = [];
        }

        return response()->json([
            'generated_at' => gmdate('Y-m-d\TH:i:s\Z'),
            'stale' => false,
            'limit' => $limit,
            'count' => count($items),
            'next_cursor' => null,
            'items' => $items,
        ], 200, [
            'Cache-Control' => 'public, max-age=30',
            'X-Cache' => 'MISS',
        ]);
    }

    /**
     * GET /api/v1/alerts/{id}
     */
    public function show(string $id): JsonResponse
    {
        $alerta = null;
        try {
            $alerta = DB::connection('alertas')
                ->table('api_alertas')
                ->where('id', strtoupper($id))
                ->first();
        } catch (Throwable) {
            $alerta = null;
        }

        if (! $alerta) {
            return response()->json([
                'error' => [
                    'status' => 404,
                    'code' => 'not_found',
                    'message' => "Alerta con id '{$id}' no encontrada.",
                ],
            ], 404, ['Cache-Control' => 'public, max-age=60']);
        }

        return response()->json([
            'generated_at' => gmdate('Y-m-d\TH:i:s\Z'),
            'stale' => false,
            'alert' => (array) $alerta,
        ], 200, [
            'Cache-Control' => 'public, max-age=30',
            'X-Cache' => 'MISS',
        ]);
    }
}
