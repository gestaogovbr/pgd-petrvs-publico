<?php

declare(strict_types=1);

namespace App\Repository\Avaliacao\Contracts;

use App\Models\Avaliacao;
use Illuminate\Database\Eloquent\Model;

/**
 * @see \App\Repository\Avaliacao\Eloquent\EloquentAvaliacaoWriteRepository
 */
interface AvaliacaoWriteRepositoryContract
{
    public function create(array $attributes): Model;

    /**
     * @param array<string, mixed> $attributes
     * @return Avaliacao|null
     */
    public function update(string|int $id, array $attributes): ?Model;

    public function delete(string|int $id): bool;
}