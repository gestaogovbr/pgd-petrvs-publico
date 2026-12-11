<?php

declare(strict_types=1);

namespace App\Repository;

use App\Models\Perfil;
use App\Repository\Perfil\Contracts\PerfilReadRepositoryContract;
use Illuminate\Support\Collection;

class PerfilRepository
{
    public function __construct(
        private readonly PerfilReadRepositoryContract $readRepository
    ) {
    }

    public function find(string|int $id): ?Perfil
    {
        return $this->readRepository->find($id);
    }

    /**
     * @param array<int, string|int> $ids
     * @return Collection<int, Perfil>
     */
    public function findMany(array $ids): Collection
    {
        return $this->readRepository->findMany($ids);
    }

    public function findByNivel(int $nivel): ?Perfil
    {
        return $this->readRepository->findByNivel($nivel);
    }

    /**
     * @return string[] Códigos das capacidades do perfil
     */
    public function getCodigosCapacidades(?string $perfilId): array
    {
        if ($perfilId === null) {
            return [];
        }

        return $this->readRepository->getCodigosCapacidades($perfilId);
    }
}
