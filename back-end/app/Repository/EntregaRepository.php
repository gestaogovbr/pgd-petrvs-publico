<?php

declare(strict_types=1);

namespace App\Repository;

use App\Models\Entrega;
use App\Repository\Entrega\Contracts\EntregaReadRepositoryContract;
use App\Repository\Entrega\Contracts\EntregaWriteRepositoryContract;

class EntregaRepository
{
    public function __construct(
        private readonly EntregaReadRepositoryContract $readRepository,
        private readonly EntregaWriteRepositoryContract $writeRepository,
    ) {
    }

    public function findFirstByTipoIndicador(string $tipoIndicador): ?Entrega
    {
        /** @var Entrega|null */
        return $this->readRepository->findFirstByTipoIndicador($tipoIndicador);
    }

    /**
     * @param array<string, mixed> $attributes
     */
    public function create(array $attributes): Entrega
    {
        /** @var Entrega */
        return $this->writeRepository->create($attributes);
    }
}
