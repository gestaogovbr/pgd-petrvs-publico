<?php

declare(strict_types=1);

namespace App\Repository\PlanoEntregaCiencia\Eloquent;

use App\Models\PlanoEntregaCiencia;
use App\Repository\Eloquent\AbstractEloquentWriteRepository;
use App\Repository\PlanoEntregaCiencia\Contracts\PlanoEntregaCienciaWriteRepositoryContract;

/**
 * @extends AbstractEloquentWriteRepository<PlanoEntregaCiencia>
 */
class EloquentPlanoEntregaCienciaWriteRepository extends AbstractEloquentWriteRepository implements PlanoEntregaCienciaWriteRepositoryContract
{
    public function __construct(PlanoEntregaCiencia $model)
    {
        $this->model = $model;
    }
}
