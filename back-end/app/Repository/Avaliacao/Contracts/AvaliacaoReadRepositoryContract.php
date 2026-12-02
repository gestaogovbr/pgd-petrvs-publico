<?php

declare(strict_types=1);

namespace App\Repository\Avaliacao\Contracts;

use App\Models\Avaliacao;
use Illuminate\Database\Eloquent\Collection;

/**
 * @see \App\Repository\Avaliacao\Eloquent\EloquentAvaliacaoReadRepository
 */
interface AvaliacaoReadRepositoryContract
{
    public function findById(string|int $id): ?Avaliacao;

    public function findMaisRecenteDaConsolidacao(string $consolidacaoId): ?Avaliacao;

    /**
     * Avaliações do Plano de Entregas, incluindo as canceladas, com avaliador
     * e usuário do cancelamento carregados.
     *
     * @return Collection<int, Avaliacao>
     */
    public function findAllByPlanoEntrega(string $planoEntregaId): Collection;
}