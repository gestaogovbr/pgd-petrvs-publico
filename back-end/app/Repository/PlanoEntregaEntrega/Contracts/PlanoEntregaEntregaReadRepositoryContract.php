<?php

declare(strict_types=1);

namespace App\Repository\PlanoEntregaEntrega\Contracts;

use Illuminate\Database\Eloquent\Model;

/**
 * @see \App\Repository\PlanoEntregaEntrega\Eloquent\EloquentPlanoEntregaEntregaReadRepository
 */
interface PlanoEntregaEntregaReadRepositoryContract
{
    /**
     * @return \App\Models\PlanoEntregaEntrega|null
     */
    public function findById(string|int $id): ?Model;

    /**
     * Busca uma entrega garantindo que pertence ao plano de entregas informado.
     *
     * @return \App\Models\PlanoEntregaEntrega|null
     */
    public function findByIdAndPlano(string $id, string $planoEntregaId): ?Model;

    /**
     * @return \App\Models\PlanoEntregaEntrega|null
     */
    public function findByIdComRelacoes(string $id, string $planoEntregaId): ?Model;

    /** @return array{planejado: float, realizado: float} */
    public function esforcoDaEntrega(string $entregaId): array;

    public function possuiVinculoPlanejamento(string $entregaId): bool;

    public function possuiVinculoCadeiaValor(string $entregaId): bool;

    /** @return array<int, array<string, mixed>> */
    public function participantesDaEntrega(string $entregaId): array;

    /** @return array<int, array<string, mixed>> */
    public function contribuicoesIndividuais(string $entregaId): array;
}
