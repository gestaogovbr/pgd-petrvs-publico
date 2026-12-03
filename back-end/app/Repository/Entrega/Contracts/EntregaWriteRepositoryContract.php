<?php

declare(strict_types=1);

namespace App\Repository\Entrega\Contracts;

use Illuminate\Database\Eloquent\Model;

/**
 * @see \App\Repository\Entrega\Eloquent\EloquentEntregaWriteRepository
 */
interface EntregaWriteRepositoryContract
{
    /**
     * @param array<string, mixed> $attributes
     * @return \App\Models\Entrega
     */
    public function create(array $attributes): Model;
}
