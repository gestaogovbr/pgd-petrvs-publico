<?php

declare(strict_types=1);

namespace App\Repository\PlanoEntregaEntregaProgresso\Contracts;

use App\Models\PlanoEntregaEntregaProgresso;
use Illuminate\Database\Eloquent\Collection;

/**
 * @see \App\Repository\PlanoEntregaEntregaProgresso\Eloquent\EloquentPlanoEntregaEntregaProgressoReadRepository
 */
interface PlanoEntregaEntregaProgressoReadRepositoryContract
{
    public function findLatestByEntregaId(string $entregaId): ?PlanoEntregaEntregaProgresso;

    /**
     * Todos os Registros de Execução da Entrega, com o responsável carregado.
     *
     * @return Collection<int, PlanoEntregaEntregaProgresso>
     */
    public function findByEntregaId(string $entregaId): Collection;

    public function findByIdAndEntrega(string $id, string $entregaId): ?PlanoEntregaEntregaProgresso;
}
