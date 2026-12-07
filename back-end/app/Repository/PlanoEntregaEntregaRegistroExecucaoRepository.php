<?php

declare(strict_types=1);

namespace App\Repository;

use App\Models\PlanoEntregaEntregaRegistroExecucao;
use App\Repository\PlanoEntregaEntregaRegistroExecucao\Contracts\PlanoEntregaEntregaRegistroExecucaoReadRepositoryContract;
use App\Repository\PlanoEntregaEntregaRegistroExecucao\Contracts\PlanoEntregaEntregaRegistroExecucaoWriteRepositoryContract;
use Illuminate\Database\Eloquent\Collection;

class PlanoEntregaEntregaRegistroExecucaoRepository
{
    public function __construct(
        private readonly PlanoEntregaEntregaRegistroExecucaoReadRepositoryContract $readRepository,
        private readonly PlanoEntregaEntregaRegistroExecucaoWriteRepositoryContract $writeRepository,
    ) {
    }

    /**
     * Ordenados por periodo_fim.
     *
     * @return Collection<int, PlanoEntregaEntregaRegistroExecucao>
     */
    public function findByEntregaId(string $entregaId): Collection
    {
        return $this->readRepository->findByEntregaId($entregaId);
    }

    public function findByIdAndEntrega(string $id, string $entregaId): ?PlanoEntregaEntregaRegistroExecucao
    {
        return $this->readRepository->findByIdAndEntrega($id, $entregaId);
    }

    /**
     * @param array<string, mixed> $attributes
     */
    public function create(array $attributes): PlanoEntregaEntregaRegistroExecucao
    {
        /** @var PlanoEntregaEntregaRegistroExecucao */
        return $this->writeRepository->create($attributes);
    }

    /**
     * @param array<string, mixed> $attributes
     */
    public function update(string $id, array $attributes): ?PlanoEntregaEntregaRegistroExecucao
    {
        /** @var PlanoEntregaEntregaRegistroExecucao|null */
        return $this->writeRepository->update($id, $attributes);
    }

    /** Soft delete (deleted_at). */
    public function delete(string $id): bool
    {
        return $this->writeRepository->delete($id);
    }

    /**
     * @param array<string, string> $acumulados mapa id => acumulado
     */
    public function updateAcumuladosEmLote(array $acumulados): void
    {
        $this->writeRepository->updateAcumuladosEmLote($acumulados);
    }
}
