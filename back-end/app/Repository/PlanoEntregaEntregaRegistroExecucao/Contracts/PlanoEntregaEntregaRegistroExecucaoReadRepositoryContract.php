<?php

declare(strict_types=1);

namespace App\Repository\PlanoEntregaEntregaRegistroExecucao\Contracts;

use App\Models\PlanoEntregaEntregaRegistroExecucao;
use Illuminate\Database\Eloquent\Collection;

/**
 * @see \App\Repository\PlanoEntregaEntregaRegistroExecucao\Eloquent\EloquentPlanoEntregaEntregaRegistroExecucaoReadRepository
 */
interface PlanoEntregaEntregaRegistroExecucaoReadRepositoryContract
{
    /**
     * Ordenados por periodo_fim ascendente, com o responsável carregado.
     *
     * @return Collection<int, PlanoEntregaEntregaRegistroExecucao>
     */
    public function findByEntregaId(string $entregaId): Collection;

    public function findByIdAndEntrega(string $id, string $entregaId): ?PlanoEntregaEntregaRegistroExecucao;
}
