<?php

declare(strict_types=1);

namespace App\Repository\PlanoEntregaCiencia\Contracts;

use App\Models\PlanoEntregaCiencia;
use Illuminate\Database\Eloquent\Model;

/**
 * @see \App\Repository\PlanoEntregaCiencia\Eloquent\EloquentPlanoEntregaCienciaWriteRepository
 */
interface PlanoEntregaCienciaWriteRepositoryContract
{
    /** @return PlanoEntregaCiencia */
    public function create(array $attributes): Model;

    /** @return PlanoEntregaCiencia|null */
    public function update(string|int $id, array $attributes): ?Model;
}
