<?php

declare(strict_types=1);

namespace App\Repository\Planejamento\Contracts;

/**
 * @see \App\Repository\Planejamento\Eloquent\EloquentPlanejamentoReadRepository
 */
interface PlanejamentoReadRepositoryContract
{
    /**
     * #2495 RN24: lista todos os Planejamentos Institucionais (id, nome), ordenados.
     *
     * @return list<array{id: string, nome: string}>
     */
    public function listarTodos(): array;
}
