<?php

declare(strict_types=1);

namespace App\Repository\PlanoEntregaEntregaRegistroExecucao\Eloquent;

use App\Models\PlanoEntregaEntregaRegistroExecucao;
use App\Repository\Eloquent\AbstractEloquentReadRepository;
use App\Repository\PlanoEntregaEntregaRegistroExecucao\Contracts\PlanoEntregaEntregaRegistroExecucaoReadRepositoryContract;
use Illuminate\Database\Eloquent\Collection;

/**
 * @extends AbstractEloquentReadRepository<PlanoEntregaEntregaRegistroExecucao>
 */
class EloquentPlanoEntregaEntregaRegistroExecucaoReadRepository extends AbstractEloquentReadRepository implements PlanoEntregaEntregaRegistroExecucaoReadRepositoryContract
{
    public function __construct(PlanoEntregaEntregaRegistroExecucao $model)
    {
        $this->model = $model;
    }

    /**
     * @return Collection<int, PlanoEntregaEntregaRegistroExecucao>
     */
    public function findByEntregaId(string $entregaId): Collection
    {
        /** @var Collection<int, PlanoEntregaEntregaRegistroExecucao> $registros */
        // @phpstan-ignore-next-line relação 'usuario' existe em runtime (mesmo padrão de PlanoEntregaEntregaProgresso)
        $registros = $this->query()
            ->where('plano_entrega_entrega_id', $entregaId)
            ->with('usuario:id,nome,nome_social')
            ->orderBy('periodo_fim')
            ->orderBy('created_at')
            ->get();

        return $registros;
    }

    public function findByIdAndEntrega(string $id, string $entregaId): ?PlanoEntregaEntregaRegistroExecucao
    {
        /** @var PlanoEntregaEntregaRegistroExecucao|null $registro */
        $registro = $this->query()
            ->where('id', $id)
            ->where('plano_entrega_entrega_id', $entregaId)
            ->first();

        return $registro;
    }
}
