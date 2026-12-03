<?php

declare(strict_types=1);

namespace App\Repository\PlanoEntregaEntregaProgresso\Eloquent;

use App\Models\PlanoEntregaEntregaProgresso;
use App\Repository\Eloquent\AbstractEloquentWriteRepository;
use App\Repository\PlanoEntregaEntregaProgresso\Contracts\PlanoEntregaEntregaProgressoWriteRepositoryContract;

/**
 * @extends AbstractEloquentWriteRepository<PlanoEntregaEntregaProgresso>
 */
class EloquentPlanoEntregaEntregaProgressoWriteRepository extends AbstractEloquentWriteRepository implements PlanoEntregaEntregaProgressoWriteRepositoryContract
{
    public function __construct(PlanoEntregaEntregaProgresso $model)
    {
        $this->model = $model;
    }
}
