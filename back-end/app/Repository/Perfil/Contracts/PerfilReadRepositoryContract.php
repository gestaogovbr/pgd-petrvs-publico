<?php

declare(strict_types=1);

namespace App\Repository\Perfil\Contracts;

use App\Models\Perfil;
use Illuminate\Support\Collection;

interface PerfilReadRepositoryContract
{
    public function find(string|int $id): ?Perfil;

    /**
     * @param array<int, string|int> $ids
     * @return Collection<int, Perfil>
     */
    public function findMany(array $ids): Collection;

    public function findByNivel(int $nivel): ?Perfil;

    /**
     * @return string[] Códigos das capacidades do perfil
     */
    public function getCodigosCapacidades(string $perfilId): array;
}
