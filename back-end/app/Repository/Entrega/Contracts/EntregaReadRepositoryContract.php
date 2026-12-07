<?php

declare(strict_types=1);

namespace App\Repository\Entrega\Contracts;

use Illuminate\Database\Eloquent\Model;

/**
 * @see \App\Repository\Entrega\Eloquent\EloquentEntregaReadRepository
 */
interface EntregaReadRepositoryContract
{
    /**
     * @return \App\Models\Entrega|null
     */
    public function findById(string|int $id): ?Model;

    /**
     * Busca uma entrega do catálogo pelo tipo de indicador.
     *
     * @return \App\Models\Entrega|null
     */
    public function findFirstByTipoIndicador(string $tipoIndicador): ?Model;
}
