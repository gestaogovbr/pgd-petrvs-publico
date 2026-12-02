<?php

declare(strict_types=1);

namespace App\Repository\Planejamento\Contracts;

use Carbon\CarbonPeriod;

/**
 * @see \App\Repository\Planejamento\Eloquent\EloquentPlanejamentoReadRepository
 */
interface PlanejamentoReadRepositoryContract
{
    /**
     * #2495 RN24: lista os Planejamentos Institucionais (id, nome), ordenados.
     * Quando o período da Entrega é informado, lista apenas os Planejamentos
     * com pelo menos 1 dia em comum com esse período.
     */
    public function listarTodos(?CarbonPeriod $periodo = null): array;
}
