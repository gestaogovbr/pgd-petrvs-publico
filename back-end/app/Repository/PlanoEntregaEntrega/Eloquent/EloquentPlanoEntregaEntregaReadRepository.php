<?php

declare(strict_types=1);

namespace App\Repository\PlanoEntregaEntrega\Eloquent;

use App\Models\PlanoEntregaEntrega;
use App\Repository\Eloquent\AbstractEloquentReadRepository;
use App\Repository\PlanoEntregaEntrega\Contracts\PlanoEntregaEntregaReadRepositoryContract;
use Illuminate\Database\Eloquent\Model;

/**
 * @extends AbstractEloquentReadRepository<PlanoEntregaEntrega>
 */
class EloquentPlanoEntregaEntregaReadRepository extends AbstractEloquentReadRepository implements PlanoEntregaEntregaReadRepositoryContract
{
    public function __construct(PlanoEntregaEntrega $model)
    {
        $this->model = $model;
    }

    public function findByIdAndPlano(string $id, string $planoEntregaId): ?Model
    {
        return $this->findOneBy([
            'id' => $id,
            'plano_entrega_id' => $planoEntregaId,
        ]);
    }
}
