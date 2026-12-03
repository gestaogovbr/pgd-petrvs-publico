<?php

declare(strict_types=1);

namespace App\Repository\Entrega\Eloquent;

use App\Models\Entrega;
use App\Repository\Eloquent\AbstractEloquentWriteRepository;
use App\Repository\Entrega\Contracts\EntregaWriteRepositoryContract;

/**
 * @extends AbstractEloquentWriteRepository<Entrega>
 */
class EloquentEntregaWriteRepository extends AbstractEloquentWriteRepository implements EntregaWriteRepositoryContract
{
    public function __construct(Entrega $model)
    {
        $this->model = $model;
    }
}
