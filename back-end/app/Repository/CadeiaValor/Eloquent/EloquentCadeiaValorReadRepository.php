<?php

declare(strict_types=1);

namespace App\Repository\CadeiaValor\Eloquent;

use App\Models\CadeiaValor;
use App\Models\CadeiaValorProcesso;
use App\Repository\CadeiaValor\Contracts\CadeiaValorReadRepositoryContract;
use Carbon\CarbonPeriod;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class EloquentCadeiaValorReadRepository implements CadeiaValorReadRepositoryContract
{
    public function findCadeiaValor(string $id): ?CadeiaValor
    {
        return CadeiaValor::find($id);
    }

    public function findProcesso(string $processoId, string $cadeiaValorId): ?CadeiaValorProcesso
    {
        return CadeiaValorProcesso::where('id', $processoId)
            ->where('cadeia_valor_id', $cadeiaValorId)
            ->first();
    }

    public function listarProcessosPorCadeia(string $cadeiaValorId): Collection
    {
        return CadeiaValorProcesso::where('cadeia_valor_id', $cadeiaValorId)
            ->whereNull('deleted_at')
            ->with('tipoElemento')
            ->get();
    }

    public function buscarVinculosCrossCadeia(array $processoIds, string $cadeiaValorIdAtual): array
    {
        if (empty($processoIds)) {
            return [];
        }

        return DB::table('planos_entregas_entregas_processos as peep1')
            ->join('planos_entregas_entregas_processos as peep2', 'peep2.entrega_id', '=', 'peep1.entrega_id')
            ->join('cadeias_valores_processos as cvp', 'cvp.id', '=', 'peep2.cadeia_processo_id')
            ->join('cadeias_valores as cv', 'cv.id', '=', 'cvp.cadeia_valor_id')
            ->whereIn('peep1.cadeia_processo_id', $processoIds)
            ->where('cvp.cadeia_valor_id', '!=', $cadeiaValorIdAtual)
            ->whereNull('peep1.deleted_at')
            ->whereNull('peep2.deleted_at')
            ->whereNull('cvp.deleted_at')
            ->whereNull('cv.deleted_at')
            ->select([
                'peep1.cadeia_processo_id as processo_origem_id',
                'cvp.id as processo_id',
                'cvp.nome as processo_nome',
                'cv.id as cadeia_valor_id',
                'cv.nome as cadeia_valor_nome',
            ])
            ->distinct()
            ->get()
            ->all();
    }

    public function contarVinculosPorProcesso(array $processoIds): array
    {
        if (empty($processoIds)) {
            return [];
        }

        return DB::table('planos_entregas_entregas_processos')
            ->whereIn('cadeia_processo_id', $processoIds)
            ->whereNull('deleted_at')
            ->groupBy('cadeia_processo_id')
            ->pluck(DB::raw('COUNT(*)'), 'cadeia_processo_id')
            ->all();
    }

    public function buscarDadosGeraisPainel(string $processoId, string $cadeiaValorId): \stdClass
    {
        $processo = $this->findProcesso($processoId, $cadeiaValorId);

        $nivel = 1;
        $atual = $processo;
        while ($atual !== null && $atual->processo_pai_id !== null) {
            $pai = $atual->processoPai;
            if (!$pai instanceof CadeiaValorProcesso) {
                break;
            }
            $nivel++;
            $atual = $pai;
        }

        return (object) [
            'processo_id' => $processoId,
            'processo_nome' => $processo?->nome ?? '',
            'tipo_elemento_nome' => $processo?->tipoElemento?->nome ?? '',
            'nivel' => $nivel,
        ];
    }

    public function coletarIdsFilhosRecursivo(string $processoId): array
    {
        $rows = DB::select(<<<SQL
            WITH RECURSIVE arvore AS (
                SELECT id
                FROM cadeias_valores_processos
                WHERE id = ?
                  AND deleted_at IS NULL

                UNION ALL

                SELECT cvp.id
                FROM cadeias_valores_processos cvp
                INNER JOIN arvore a ON cvp.processo_pai_id = a.id
                WHERE cvp.deleted_at IS NULL
            )
            SELECT id FROM arvore
        SQL, [$processoId]);

        return array_map(static fn (\stdClass $row): string => (string) $row->id, $rows);
    }

    public function listarCadeias(?CarbonPeriod $periodo = null): array
    {
        // RN30: com o período da Entrega informado, apenas Cadeias de Valor com
        // pelo menos 1 dia em comum (data_inicio <= fim do período E data_fim >= início).
        $dataFim = $periodo?->getEndDate();
        $dataInicio = $periodo?->getStartDate();

        return CadeiaValor::query()
            ->when(
                $dataFim !== null,
                static fn ($q) => $q->where('data_inicio', '<=', $dataFim),
            )
            ->when(
                $dataInicio !== null,
                static fn ($q) => $q->where('data_fim', '>=', $dataInicio),
            )
            ->orderBy('nome')
            ->get(['id', 'nome'])
            ->map(static fn (CadeiaValor $c): array => ['id' => (string) $c->id, 'nome' => (string) $c->nome])
            ->all();
    }

    public function listarProcessosPorNivel(string $cadeiaValorId, ?string $processoPaiId): array
    {
        $processos = CadeiaValorProcesso::query()
            ->where('cadeia_valor_id', $cadeiaValorId)
            ->when(
                $processoPaiId === null,
                static fn ($q) => $q->whereNull('processo_pai_id'),
                static fn ($q) => $q->where('processo_pai_id', $processoPaiId),
            )
            ->orderBy('nome')
            ->get(['id', 'nome']);

        $ids = $processos->pluck('id')->map(static fn ($v): string => (string) $v)->all();
        $comFilhos = $this->processosComFilhos($ids);

        return $processos->map(static fn (CadeiaValorProcesso $p): array => [
            'id' => (string) $p->id,
            'nome' => (string) $p->nome,
            'tem_filhos' => in_array((string) $p->id, $comFilhos, true),
        ])->all();
    }

    public function dadosEncadeamentoProcessos(array $processoIds): array
    {
        if ($processoIds === []) {
            return [];
        }

        $processos = CadeiaValorProcesso::query()
            ->whereIn('id', $processoIds)
            ->get(['id', 'nome', 'processo_pai_id', 'cadeia_valor_id']);

        $cadeiaValorIds = $processos->pluck('cadeia_valor_id')->unique()->all();
        $cadeiasNomes = CadeiaValor::query()
            ->whereIn('id', $cadeiaValorIds)
            ->pluck('nome', 'id');
        $todos = CadeiaValorProcesso::query()
            ->whereIn('cadeia_valor_id', $cadeiaValorIds)
            ->get(['id', 'nome', 'processo_pai_id', 'cadeia_valor_id'])
            ->keyBy('id');

        $resultado = [];
        foreach ($processos as $processo) {
            $cadeia = array_merge(
                [(string) ($cadeiasNomes[$processo->cadeia_valor_id] ?? '')],
                $this->ancestraisNomesProcesso($todos, (string) $processo->id),
            );

            $resultado[(string) $processo->id] = [
                'cadeia' => array_values(array_filter($cadeia, static fn (string $n): bool => $n !== '')),
                'nome' => (string) $processo->nome,
            ];
        }

        return $resultado;
    }

    public function processosInexistentes(array $processoIds): array
    {
        if ($processoIds === []) {
            return [];
        }

        $existentes = CadeiaValorProcesso::query()
            ->whereIn('id', $processoIds)
            ->pluck('id')
            ->map(static fn ($v): string => (string) $v)
            ->all();

        return array_values(array_diff($processoIds, $existentes));
    }

    /**
     * Dentre os ids informados, quais possuem ao menos um filho (processo_pai_id).
     *
     * @param list<string> $ids
     * @return list<string>
     */
    private function processosComFilhos(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return CadeiaValorProcesso::query()
            ->whereIn('processo_pai_id', $ids)
            ->distinct()
            ->pluck('processo_pai_id')
            ->map(static fn ($v): string => (string) $v)
            ->all();
    }

    /**
     * Nomes dos ancestrais de um processo (do topo até o próprio nó), em ordem.
     *
     * @param \Illuminate\Support\Collection<string, CadeiaValorProcesso> $todos
     * @return list<string>
     */
    private function ancestraisNomesProcesso($todos, string $noId): array
    {
        $nomes = [];
        $atual = $todos->get($noId);
        $visitados = [];

        while ($atual !== null) {
            $atualId = (string) $atual->getAttribute('id');
            if (in_array($atualId, $visitados, true)) {
                break;
            }
            $visitados[] = $atualId;
            array_unshift($nomes, (string) $atual->getAttribute('nome'));
            $paiId = $atual->getAttribute('processo_pai_id');
            $atual = $paiId !== null ? $todos->get($paiId) : null;
        }

        return $nomes;
    }
}
