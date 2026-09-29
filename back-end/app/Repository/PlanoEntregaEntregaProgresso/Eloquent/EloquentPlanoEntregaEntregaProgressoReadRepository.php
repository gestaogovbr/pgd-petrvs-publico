<?php

declare(strict_types=1);

namespace App\Repository\PlanoEntregaEntregaProgresso\Eloquent;

use App\Models\PlanoEntregaEntregaProgresso;
use App\Repository\Eloquent\AbstractEloquentReadRepository;
use App\Repository\PlanoEntregaEntregaProgresso\Contracts\PlanoEntregaEntregaProgressoReadRepositoryContract;
use Illuminate\Database\Eloquent\Collection;

/**
 * @extends AbstractEloquentReadRepository<PlanoEntregaEntregaProgresso>
 */
class EloquentPlanoEntregaEntregaProgressoReadRepository extends AbstractEloquentReadRepository implements PlanoEntregaEntregaProgressoReadRepositoryContract
{
    public function __construct(PlanoEntregaEntregaProgresso $model)
    {
        $this->model = $model;
    }

    public function findLatestByEntregaId(string $entregaId): ?PlanoEntregaEntregaProgresso
    {
        /** @var PlanoEntregaEntregaProgresso|null $progresso */
        $progresso = $this->query()
            ->where('plano_entrega_entrega_id', $entregaId)
            ->orderBy('data_progresso', 'desc')
            ->first();

        return $progresso;
    }

    /**
     * @return Collection<int, PlanoEntregaEntregaProgresso>
     */
    public function findByEntregaId(string $entregaId): Collection
    {
        /** @var Collection<int, PlanoEntregaEntregaProgresso> $registros */
        $registros = $this->query()
            ->where('plano_entrega_entrega_id', $entregaId)
            ->with('usuario:id,nome')
            ->orderBy('data_progresso', 'desc')
            ->orderBy('created_at', 'desc')
            ->get();

        return $registros;
    }

    public function findByIdAndEntrega(string $id, string $entregaId): ?PlanoEntregaEntregaProgresso
    {
        /** @var PlanoEntregaEntregaProgresso|null $progresso */
        $progresso = $this->query()
            ->where('id', $id)
            ->where('plano_entrega_entrega_id', $entregaId)
            ->first();

        return $progresso;
    }
}
