<?php

declare(strict_types=1);

namespace App\Repository\PlanoEntregaEntregaRegistroExecucao\Contracts;

use App\Models\PlanoEntregaEntregaRegistroExecucao;
use Illuminate\Database\Eloquent\Model;

/**
 * @see \App\Repository\PlanoEntregaEntregaRegistroExecucao\Eloquent\EloquentPlanoEntregaEntregaRegistroExecucaoWriteRepository
 */
interface PlanoEntregaEntregaRegistroExecucaoWriteRepositoryContract
{
    /**
     * @param array<string, mixed> $attributes
     * @return PlanoEntregaEntregaRegistroExecucao
     */
    public function create(array $attributes): Model;

    /**
     * @param array<string, mixed> $attributes
     * @return PlanoEntregaEntregaRegistroExecucao|null
     */
    public function update(string|int $id, array $attributes): ?Model;

    /** Soft delete (deleted_at). */
    public function delete(string|int $id): bool;

    /**
     * Um UPDATE por registro, via query builder (não dispara eventos de modelo).
     *
     * @param array<string, string> $acumulados mapa id => acumulado
     */
    public function updateAcumuladosEmLote(array $acumulados): void;
}
