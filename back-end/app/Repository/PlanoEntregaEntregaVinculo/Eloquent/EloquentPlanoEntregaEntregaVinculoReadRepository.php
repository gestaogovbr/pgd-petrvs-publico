<?php

declare(strict_types=1);

namespace App\Repository\PlanoEntregaEntregaVinculo\Eloquent;

use App\Enums\StatusEnum;
use App\Models\CadeiaValor;
use App\Models\CadeiaValorProcesso;
use App\Models\Planejamento;
use App\Models\PlanejamentoObjetivo;
use App\Models\PlanoEntrega;
use App\Models\PlanoEntregaEntrega;
use App\Models\PlanoEntregaEntregaObjetivo;
use App\Models\PlanoEntregaEntregaProcesso;
use App\Models\PlanoEntregaEntregaVinculo;
use App\Models\Unidade;
use App\Repository\Eloquent\AbstractEloquentReadRepository;
use App\Repository\PlanoEntregaEntregaVinculo\Contracts\PlanoEntregaEntregaVinculoReadRepositoryContract;

/**
 * @extends AbstractEloquentReadRepository<PlanoEntregaEntregaVinculo>
 */
class EloquentPlanoEntregaEntregaVinculoReadRepository extends AbstractEloquentReadRepository implements PlanoEntregaEntregaVinculoReadRepositoryContract
{
    public function __construct(PlanoEntregaEntregaVinculo $model)
    {
        $this->model = $model;
    }

    public function listarPlanejamentos(): array
    {
        return Planejamento::query()
            ->orderBy('nome')
            ->get(['id', 'nome'])
            ->map(static fn (Planejamento $p): array => ['id' => $p->id, 'nome' => (string) $p->nome])
            ->all();
    }

    public function listarObjetivos(string $planejamentoId, ?string $objetivoPaiId): array
    {
        $query = PlanejamentoObjetivo::query()
            ->where('planejamento_id', $planejamentoId)
            ->when(
                $objetivoPaiId === null,
                static fn ($q) => $q->whereNull('objetivo_superior_id'),
                static fn ($q) => $q->where('objetivo_superior_id', $objetivoPaiId),
            )
            ->orderBy('nome')
            ->get(['id', 'nome']);

        $ids = $query->pluck('id')->all();
        $comFilhos = $this->idsComFilhos(PlanejamentoObjetivo::class, 'objetivo_superior_id', $ids);

        return $query->map(static fn (PlanejamentoObjetivo $o): array => [
            'id' => $o->id,
            'nome' => (string) $o->nome,
            'tem_filhos' => in_array($o->id, $comFilhos, true),
        ])->all();
    }

    public function listarCadeiasValor(): array
    {
        return CadeiaValor::query()
            ->orderBy('nome')
            ->get(['id', 'nome'])
            ->map(static fn (CadeiaValor $c): array => ['id' => $c->id, 'nome' => (string) $c->nome])
            ->all();
    }

    public function listarProcessos(string $cadeiaValorId, ?string $processoPaiId): array
    {
        $query = CadeiaValorProcesso::query()
            ->where('cadeia_valor_id', $cadeiaValorId)
            ->when(
                $processoPaiId === null,
                static fn ($q) => $q->whereNull('processo_pai_id'),
                static fn ($q) => $q->where('processo_pai_id', $processoPaiId),
            )
            ->orderBy('nome')
            ->get(['id', 'nome']);

        $ids = $query->pluck('id')->all();
        $comFilhos = $this->idsComFilhos(CadeiaValorProcesso::class, 'processo_pai_id', $ids);

        return $query->map(static fn (CadeiaValorProcesso $p): array => [
            'id' => $p->id,
            'nome' => (string) $p->nome,
            'tem_filhos' => in_array($p->id, $comFilhos, true),
        ])->all();
    }

    public function listarUnidadesComPlanoEntrega(array $unidadeIds): array
    {
        if ($unidadeIds === []) {
            return [];
        }

        return Unidade::query()
            ->whereIn('id', $unidadeIds)
            ->whereHas('planosEntrega')
            ->orderBy('sigla')
            ->get(['id', 'sigla', 'nome'])
            ->map(static fn (\App\Models\Unidade $u): array => [
                'id' => $u->id,
                'nome' => trim(($u->sigla ? $u->sigla.' - ' : '').(string) $u->nome),
            ])
            ->all();
    }

    public function listarPlanosEntregaEmExecucaoDaUnidade(string $unidadeId): array
    {
        return PlanoEntrega::query()
            ->where('unidade_id', $unidadeId)
            ->where('status', StatusEnum::ATIVO->value)
            ->orderBy('nome')
            ->get(['id', 'nome'])
            ->map(static fn (PlanoEntrega $p): array => ['id' => $p->id, 'nome' => (string) $p->nome])
            ->all();
    }

    public function listarEntregasDoPlano(string $planoEntregaId): array
    {
        return PlanoEntregaEntrega::query()
            ->where('plano_entrega_id', $planoEntregaId)
            ->orderBy('descricao_entrega')
            ->get(['id', 'descricao_entrega', 'descricao'])
            ->map(static fn (PlanoEntregaEntrega $e): array => [
                'id' => $e->id,
                'nome' => (string) ($e->descricao_entrega ?: $e->descricao),
            ])
            ->all();
    }

    public function listarObjetivosVinculados(string $entregaId): array
    {
        return PlanoEntregaEntregaObjetivo::query()
            ->where('entrega_id', $entregaId)
            ->get(['id', 'planejamento_objetivo_id'])
            ->map(static fn (PlanoEntregaEntregaObjetivo $o): array => [
                'id' => $o->id,
                'planejamento_objetivo_id' => (string) $o->planejamento_objetivo_id,
            ])
            ->all();
    }

    public function listarProcessosVinculados(string $entregaId): array
    {
        return PlanoEntregaEntregaProcesso::query()
            ->where('entrega_id', $entregaId)
            ->get(['id', 'cadeia_processo_id'])
            ->map(static fn (PlanoEntregaEntregaProcesso $p): array => [
                'id' => $p->id,
                'cadeia_processo_id' => (string) $p->cadeia_processo_id,
            ])
            ->all();
    }

    public function listarVinculosEntregaVinculados(string $entregaId): array
    {
        return PlanoEntregaEntregaVinculo::query()
            ->where('entrega_id', $entregaId)
            ->get(['id', 'entrega_vinculada_id'])
            ->map(static fn (PlanoEntregaEntregaVinculo $v): array => [
                'id' => $v->id,
                'entrega_vinculada_id' => (string) $v->entrega_vinculada_id,
            ])
            ->all();
    }

    public function dadosEncadeamentoObjetivos(array $objetivoIds): array
    {
        if ($objetivoIds === []) {
            return [];
        }

        $objetivos = PlanejamentoObjetivo::query()
            ->with('planejamento:id,nome')
            ->whereIn('id', $objetivoIds)
            ->get();

        // Carrega a árvore completa de objetivos dos planejamentos envolvidos para
        // montar os ancestrais em memória (evita N+1 ao subir pelos pais).
        $planejamentoIds = $objetivos->pluck('planejamento_id')->unique()->all();
        $todos = PlanejamentoObjetivo::query()
            ->whereIn('planejamento_id', $planejamentoIds)
            ->get(['id', 'nome', 'objetivo_superior_id', 'planejamento_id'])
            ->keyBy('id');

        $resultado = [];
        foreach ($objetivos as $objetivo) {
            $cadeia = [(string) ($objetivo->planejamento?->nome ?? '')];
            $cadeia = array_merge($cadeia, $this->ancestraisNomes($todos, $objetivo->id));

            $resultado[$objetivo->id] = [
                'cadeia' => array_values(array_filter($cadeia, static fn (string $n): bool => $n !== '')),
                'nome' => (string) $objetivo->nome,
            ];
        }

        return $resultado;
    }

    public function dadosEncadeamentoProcessos(array $processoIds): array
    {
        if ($processoIds === []) {
            return [];
        }

        $processos = CadeiaValorProcesso::query()
            ->whereIn('id', $processoIds)
            ->get();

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
            $cadeia = [(string) ($cadeiasNomes[$processo->cadeia_valor_id] ?? '')];
            $cadeia = array_merge($cadeia, $this->ancestraisNomes($todos, $processo->id, 'processo_pai_id'));

            $resultado[$processo->id] = [
                'cadeia' => array_values(array_filter($cadeia, static fn (string $n): bool => $n !== '')),
                'nome' => (string) $processo->nome,
            ];
        }

        return $resultado;
    }

    public function dadosEncadeamentoEntregas(array $entregaIds): array
    {
        if ($entregaIds === []) {
            return [];
        }

        $entregas = PlanoEntregaEntrega::query()
            ->with(['unidade:id,sigla,nome', 'planoEntrega:id,nome'])
            ->whereIn('id', $entregaIds)
            ->get();

        $resultado = [];
        foreach ($entregas as $entrega) {
            $unidadeNome = $entrega->unidade
                ? trim(($entrega->unidade->sigla ? $entrega->unidade->sigla.' - ' : '').(string) $entrega->unidade->nome)
                : '';
            $planoNome = (string) ($entrega->planoEntrega?->nome ?? '');
            $entregaNome = (string) ($entrega->descricao_entrega ?: $entrega->descricao);

            $cadeia = array_values(array_filter(
                [$unidadeNome, $planoNome, $entregaNome],
                static fn (string $n): bool => $n !== '',
            ));

            $etiquetas = is_array($entrega->etiquetas) ? $entrega->etiquetas : [];
            $etiqueta = $this->primeiraEtiqueta($etiquetas);

            $resultado[$entrega->id] = [
                'cadeia' => $cadeia,
                'nome' => $entregaNome,
                'etiqueta' => $etiqueta,
                'unidade_id' => (string) $entrega->unidade_id,
            ];
        }

        return $resultado;
    }

    public function objetivosInexistentes(array $objetivoIds): array
    {
        if ($objetivoIds === []) {
            return [];
        }

        $existentes = PlanejamentoObjetivo::query()
            ->whereIn('id', $objetivoIds)
            ->pluck('id')
            ->all();

        return array_values(array_diff($objetivoIds, $existentes));
    }

    public function processosInexistentes(array $processoIds): array
    {
        if ($processoIds === []) {
            return [];
        }

        $existentes = CadeiaValorProcesso::query()
            ->whereIn('id', $processoIds)
            ->pluck('id')
            ->all();

        return array_values(array_diff($processoIds, $existentes));
    }

    public function entregasForaDasUnidades(array $entregaIds, array $unidadeIdsElegiveis): array
    {
        if ($entregaIds === []) {
            return [];
        }

        if ($unidadeIdsElegiveis === []) {
            return array_values($entregaIds);
        }

        $elegiveis = PlanoEntregaEntrega::query()
            ->whereIn('id', $entregaIds)
            ->whereIn('unidade_id', $unidadeIdsElegiveis)
            ->pluck('id')
            ->all();

        return array_values(array_diff($entregaIds, $elegiveis));
    }

    /**
     * Dentre os ids informados, quais possuem ao menos um filho na coluna pai dada.
     *
     * @param class-string<\Illuminate\Database\Eloquent\Model> $modelClass
     * @param list<string> $ids
     * @return list<string>
     */
    private function idsComFilhos(string $modelClass, string $colunaPai, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return $modelClass::query()
            ->whereIn($colunaPai, $ids)
            ->distinct()
            ->pluck($colunaPai)
            ->map(static fn ($v): string => (string) $v)
            ->all();
    }

    /**
     * Nomes dos ancestrais (do topo até o próprio nó, inclusive), em ordem.
     *
     * @param \Illuminate\Support\Collection<string, \Illuminate\Database\Eloquent\Model> $todos
     * @return list<string>
     */
    private function ancestraisNomes($todos, string $noId, string $colunaPai = 'objetivo_superior_id'): array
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

            $paiId = $atual->getAttribute($colunaPai);
            $atual = $paiId !== null ? $todos->get($paiId) : null;
        }

        return $nomes;
    }

    /**
     * @param array<int|string, mixed> $etiquetas
     */
    private function primeiraEtiqueta(array $etiquetas): ?string
    {
        foreach ($etiquetas as $etiqueta) {
            if (is_string($etiqueta) && $etiqueta !== '') {
                return $etiqueta;
            }

            if (is_array($etiqueta)) {
                $texto = $etiqueta['texto'] ?? $etiqueta['nome'] ?? $etiqueta['label'] ?? null;
                if (is_string($texto) && $texto !== '') {
                    return $texto;
                }
            }
        }

        return null;
    }
}
