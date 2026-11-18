<?php

namespace App\Services;

use App\Models\CadeiaValorProcesso;
use App\Models\PlanoEntregaEntregaProcesso;
use Illuminate\Support\Facades\DB;
use App\Services\CadeiaValorService;
/**
 * @property CadeiaValorService $cadeiaValorService
 */
class CadeiaValorProcessoService extends ServiceBase
{
    public function ordenar($processos) {
        $cadeiaValorId = null;
        usort($processos, function($a, $b) {
            return strcmp($a['id'], $b['id']);
        });
        DB::transaction(function () use ($processos, &$cadeiaValorId) {
            foreach ($processos as $proc) {
                $processo = CadeiaValorProcesso::lockForUpdate()->find($proc['id']);
                if ($processo) {
                    if (!$cadeiaValorId) $cadeiaValorId = $processo->cadeia_valor_id;
                    $processo->sequencia = $proc['sequencia'];
                    $processo->processo_pai_id = $proc['processo_pai_id'] ?? null;
                    $processo->save();
                }
            }

            if ($cadeiaValorId) {
                $this->cadeiaValorService->buildSequencia($cadeiaValorId);
            }
        });

        if ($cadeiaValorId) {
            return CadeiaValorProcesso::where('cadeia_valor_id', $cadeiaValorId)->get();
        }
        return [];
    }

    public function extraDestroy($processo, $unidade = null) {
        $cadeiaValorId = $processo->cadeia_valor_id;

        // #2495 RN57: ids do processo e dos filhos (o mesmo conjunto que será
        // removido), coletados antes de remover a subárvore.
        $idsRemovidos = $this->coletarIdsSubordinados($processo->id);

        $this->removerFilhosRecursivo($processo->id);

        // #2495 RN57: remove automaticamente os vínculos dos processos removidos
        // com entregas (as entregas em si permanecem cadastradas).
        if ($idsRemovidos !== []) {
            PlanoEntregaEntregaProcesso::whereIn('cadeia_processo_id', $idsRemovidos)
                ->whereNull('deleted_at')
                ->delete();
        }

        $this->cadeiaValorService->buildSequencia($cadeiaValorId);
    }

    /** @return list<string> ids do processo e de todos os filhos (processo_pai_id). */
    private function coletarIdsSubordinados(string $processoId): array
    {
        $ids = [$processoId];
        $fila = [$processoId];

        while ($fila !== []) {
            $id = array_shift($fila);
            $filhos = CadeiaValorProcesso::where('processo_pai_id', $id)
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

    /**
     * #2495 RN57: `true` quando algum dos processos informados está vinculado a
     * alguma entrega (planos_entregas_entregas_processos). Usado no aviso de
     * confirmação da exclusão.
     */
    public function possuiVinculosEntregas(array $processoIds): bool
    {
        if ($processoIds === []) {
            return false;
        }

        return DB::table('planos_entregas_entregas_processos')
            ->whereIn('cadeia_processo_id', $processoIds)
            ->whereNull('deleted_at')
            ->exists();
    }

    private function removerFilhosRecursivo($processoId) {
        $filhos = CadeiaValorProcesso::where('processo_pai_id', $processoId)->get();
        foreach ($filhos as $filho) {
            $this->removerFilhosRecursivo($filho->id);
            $filho->delete();
        }
    }

    public function proxyRows($rows)
    {
        foreach ($rows as $row) {
            $row->sequencia_completa = $row->getSequenciaCompleta();
        }

        return $rows;
    }
}
