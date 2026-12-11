<?php

declare(strict_types=1);

namespace App\Repository;

use App\Models\PlanoEntregaEntregaProgresso;
use App\Repository\PlanoEntregaEntregaProgresso\Contracts\PlanoEntregaEntregaProgressoReadRepositoryContract;
use App\Repository\PlanoEntregaEntregaProgresso\Contracts\PlanoEntregaEntregaProgressoWriteRepositoryContract;
use Illuminate\Database\Eloquent\Collection;

class PlanoEntregaEntregaProgressoRepository
{
    public function __construct(
        private readonly PlanoEntregaEntregaProgressoReadRepositoryContract $readRepository,
        private readonly PlanoEntregaEntregaProgressoWriteRepositoryContract $writeRepository,
    ) {
    }

    public function findLatestByEntregaId(string $entregaId): ?PlanoEntregaEntregaProgresso
    {
        return $this->readRepository->findLatestByEntregaId($entregaId);
    }

    /**
     * @return Collection<int, PlanoEntregaEntregaProgresso>
     */
    public function findByEntregaId(string $entregaId): Collection
    {
        return $this->readRepository->findByEntregaId($entregaId);
    }

    public function findByIdAndEntrega(string $id, string $entregaId): ?PlanoEntregaEntregaProgresso
    {
        return $this->readRepository->findByIdAndEntrega($id, $entregaId);
    }

    /**
     * @param array<string, mixed> $attributes
     */
    public function create(array $attributes): PlanoEntregaEntregaProgresso
    {
        /** @var PlanoEntregaEntregaProgresso */
        return $this->writeRepository->create($attributes);
    }

    /**
     * @param array<string, mixed> $attributes
     */
    public function update(string $id, array $attributes): ?PlanoEntregaEntregaProgresso
    {
        /** @var PlanoEntregaEntregaProgresso|null */
        return $this->writeRepository->update($id, $attributes);
    }
}
