<?php

namespace App\Services;
use App\Models\PlanoEntregaEntregaObjetivo;
use App\Models\PlanejamentoObjetivo;
use Illuminate\Support\Facades\DB;
use App\Services\PlanejamentoService;


/**
 * @property PlanejamentoService $planejamentoService
 */
class PlanejamentoObjetivoService extends ServiceBase
{
    public function ordenar($objetivos) {
        $planejamentoId = null;
        usort($objetivos, function($a, $b) {
            return strcmp($a['id'], $b['id']);
        });
        DB::transaction(function () use ($objetivos, &$planejamentoId) {
            foreach ($objetivos as $obj) {
                $objetivo = PlanejamentoObjetivo::lockForUpdate()->find($obj['id']);
                if ($objetivo) {
                    if (!$planejamentoId) $planejamentoId = $objetivo->planejamento_id;
                    $objetivo->sequencia = $obj['sequencia'];
                    $objetivo->objetivo_pai_id = $obj['objetivo_pai_id'] ?? null;
                    $objetivo->objetivo_superior_id = $obj['objetivo_superior_id'] ?? null;
                    $objetivo->eixo_tematico_id = $obj['eixo_tematico_id'] ?? null;
                    $objetivo->save();
                }
            }

            if ($planejamentoId) {
                $this->planejamentoService->buildSequencia($planejamentoId);
            }
        });

        if ($planejamentoId) {
            return PlanejamentoObjetivo::with(['eixoTematico', 'objetivoPai', 'objetivoSuperior'])->where('planejamento_id', $planejamentoId)->get();
        }
        return [];
    }

    /**
     * #2495 RN58: `true` quando algum dos objetivos informados está vinculado a
     * alguma entrega (planos_entregas_entregas_objetivos). Usado no aviso de
     * confirmação da exclusão.
     */
    public function possuiVinculosEntregas(array $objetivoIds): bool
    {
        if ($objetivoIds === []) {
            return false;
        }

        return DB::table('planos_entregas_entregas_objetivos')
            ->whereIn('planejamento_objetivo_id', $objetivoIds)
            ->whereNull('deleted_at')
            ->exists();
    }

    /**
     * #2495 RN58: na exclusão do objetivo, remove automaticamente os vínculos dele
     * e de seus descendentes com entregas (as entregas em si permanecem
     * cadastradas). Roda depois do deleteCascade — os itens estão soft-deleted,
     * mas a cadeia objetivo_superior_id permanece consultável com withTrashed.
     */
    public function extraDestroy($objetivo, $unidade = null) {
        $ids = $this->coletarIdsComDescendentes((string) $objetivo->id);

        if ($ids !== []) {
            PlanoEntregaEntregaObjetivo::whereIn('planejamento_objetivo_id', $ids)
                ->whereNull('deleted_at')
                ->delete();
        }
    }

    /** @return list<string> ids do objetivo e de todos os descendentes (objetivo_superior_id). */
    private function coletarIdsComDescendentes(string $objetivoId): array
    {
        $ids = [$objetivoId];
        $fila = [$objetivoId];

        while ($fila !== []) {
            $id = array_shift($fila);
            $filhos = PlanejamentoObjetivo::withTrashed()
                ->where('objetivo_superior_id', $id)
                ->pluck('id')
                ->all();

            foreach ($filhos as $filhoId) {
                if (!in_array($filhoId, $ids, true)) {
                    $ids[] = $filhoId;
                    $fila[] = $filhoId;
                }
            }
        }

        return $ids;
    }

}
