<?php

declare(strict_types=1);

namespace App\Repository\PlanoEntregaEntrega\Eloquent;

use App\Models\PlanoEntregaEntrega;
use App\Repository\Eloquent\AbstractEloquentWriteRepository;
use App\Repository\PlanoEntregaEntrega\Contracts\PlanoEntregaEntregaWriteRepositoryContract;
use Illuminate\Database\Eloquent\Model;

/**
 * @extends AbstractEloquentWriteRepository<PlanoEntregaEntrega>
 */
class EloquentPlanoEntregaEntregaWriteRepository extends AbstractEloquentWriteRepository implements PlanoEntregaEntregaWriteRepositoryContract
{
    public function __construct(PlanoEntregaEntrega $model)
    {
        $this->model = $model;
    }

    public function create(array $attributes): Model
    {
        $entrega = parent::create($attributes);
        $entrega->load('unidade');

        return $entrega;
    }

    public function update(string|int $id, array $attributes): ?Model
    {
        $entrega = parent::update($id, $attributes);
        $entrega?->load('unidade');

        return $entrega;
    }
}
