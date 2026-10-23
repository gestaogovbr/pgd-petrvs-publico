<?php

declare(strict_types=1);

namespace App\Repository\PlanoEntregaEntregaVinculo\Eloquent;

use App\Models\PlanoEntregaEntregaObjetivo;
use App\Models\PlanoEntregaEntregaProcesso;
use App\Models\PlanoEntregaEntregaVinculo;
use App\Repository\Eloquent\AbstractEloquentReadRepository;
use App\Repository\PlanoEntregaEntregaVinculo\Contracts\PlanoEntregaEntregaVinculoReadRepositoryContract;

/**
 * Leitura das tabelas de junção dos vínculos da Entrega (#2495):
 * planos_entregas_entregas_{objetivos,processos,vinculos}.
 *
 * @extends AbstractEloquentReadRepository<PlanoEntregaEntregaVinculo>
 */
class EloquentPlanoEntregaEntregaVinculoReadRepository extends AbstractEloquentReadRepository implements PlanoEntregaEntregaVinculoReadRepositoryContract
{
    public function __construct(PlanoEntregaEntregaVinculo $model)
    {
        $this->model = $model;
    }

    public function listarObjetivosVinculados(string $entregaId): array
    {
        return PlanoEntregaEntregaObjetivo::query()
            ->where('entrega_id', $entregaId)
            ->get(['id', 'planejamento_objetivo_id'])
            ->map(static fn (PlanoEntregaEntregaObjetivo $o): array => [
                'id' => (string) $o->id,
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
                'id' => (string) $p->id,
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
                'id' => (string) $v->id,
                'entrega_vinculada_id' => (string) $v->entrega_vinculada_id,
            ])
            ->all();
    }
}
