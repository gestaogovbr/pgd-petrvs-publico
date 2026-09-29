<?php

declare(strict_types=1);

namespace App\Repository\PlanoEntregaEntregaProgresso\Contracts;

use Illuminate\Database\Eloquent\Model;

/**
 * @see \App\Repository\PlanoEntregaEntregaProgresso\Eloquent\EloquentPlanoEntregaEntregaProgressoWriteRepository
 */
interface PlanoEntregaEntregaProgressoWriteRepositoryContract
{
    /**
     * @param array<string, mixed> $attributes
     * @return \App\Models\PlanoEntregaEntregaProgresso
     */
    public function create(array $attributes): Model;

    /**
     * @param array<string, mixed> $attributes
     * @return \App\Models\PlanoEntregaEntregaProgresso|null
     */
    public function update(string|int $id, array $attributes): ?Model;
}
