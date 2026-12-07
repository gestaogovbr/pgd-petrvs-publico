<?php

declare(strict_types=1);

namespace App\Repository\Entrega\Eloquent;

use App\Models\Entrega;
use App\Repository\Eloquent\AbstractEloquentReadRepository;
use App\Repository\Entrega\Contracts\EntregaReadRepositoryContract;
use Illuminate\Database\Eloquent\Model;

/**
 * @extends AbstractEloquentReadRepository<Entrega>
 */
class EloquentEntregaReadRepository extends AbstractEloquentReadRepository implements EntregaReadRepositoryContract
{
    public function __construct(Entrega $model)
    {
        $this->model = $model;
    }

    public function findFirstByTipoIndicador(string $tipoIndicador): ?Model
    {
        return $this->findOneBy(['tipo_indicador' => $tipoIndicador]);
    }
}
