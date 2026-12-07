<?php

declare(strict_types=1);

namespace App\Repository;

use App\Models\PlanoEntregaCiencia;
use App\Repository\PlanoEntregaCiencia\Contracts\PlanoEntregaCienciaReadRepositoryContract;
use App\Repository\PlanoEntregaCiencia\Contracts\PlanoEntregaCienciaWriteRepositoryContract;
use Illuminate\Database\Eloquent\Collection;

class PlanoEntregaCienciaRepository
{
    public function __construct(
        private readonly PlanoEntregaCienciaReadRepositoryContract $readRepository,
        private readonly PlanoEntregaCienciaWriteRepositoryContract $writeRepository,
    ) {}

    public function create(array $attributes): PlanoEntregaCiencia
    {
        /** @var PlanoEntregaCiencia */
        return $this->writeRepository->create($attributes);
    }

    public function update(string $id, array $attributes): ?PlanoEntregaCiencia
    {
        /** @var PlanoEntregaCiencia|null */
        return $this->writeRepository->update($id, $attributes);
    }

    public function findById(string $id): ?PlanoEntregaCiencia
    {
        return $this->readRepository->findById($id);
    }

    public function findPendenteComRelacoes(string $id): ?PlanoEntregaCiencia
    {
        return $this->readRepository->findPendenteComRelacoes($id);
    }

    /**
     * @param array<string> $unidadeIds
     */
    public function countPendentesPorUnidades(array $unidadeIds): int
    {
        return $this->readRepository->countPendentesPorUnidades($unidadeIds);
    }

    /**
     * @param array<string> $unidadeIds
     * @return Collection<int, PlanoEntregaCiencia>
     */
    public function pendentesPorUnidades(array $unidadeIds): Collection
    {
        return $this->readRepository->pendentesPorUnidades($unidadeIds);
    }

    /**
     * @return array<int, PlanoEntregaCiencia> [audit_id => ciencia]
     */
    public function indexadasPorAudit(string $planoEntregaId): array
    {
        return $this->readRepository->indexadasPorAudit($planoEntregaId);
    }
}
