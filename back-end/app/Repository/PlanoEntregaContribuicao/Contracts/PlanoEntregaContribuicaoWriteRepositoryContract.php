<?php

declare(strict_types=1);

namespace App\Repository\PlanoEntregaContribuicao\Contracts;

/**
 * @see \App\Repository\PlanoEntregaContribuicao\Eloquent\EloquentPlanoEntregaContribuicaoWriteRepository
 */
interface PlanoEntregaContribuicaoWriteRepositoryContract
{
    /**
     * Substitui integralmente as contribuições do Plano de Entregas (RN11): remove
     * as existentes e insere as novas. Grava apenas células com percentual > 0.
     *
     * @param array<int, array{plano_entrega_entrega_id: string, usuario_id: string, percentual: float}> $linhas
     */
    public function substituirDoPlano(string $planoEntregaId, array $linhas): void;
}
