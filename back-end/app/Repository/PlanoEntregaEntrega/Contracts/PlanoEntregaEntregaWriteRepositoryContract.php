<?php

declare(strict_types=1);

namespace App\Repository\PlanoEntregaEntrega\Contracts;

use Illuminate\Database\Eloquent\Model;

/**
 * @see \App\Repository\PlanoEntregaEntrega\Eloquent\EloquentPlanoEntregaEntregaWriteRepository
 */
interface PlanoEntregaEntregaWriteRepositoryContract
{
    /**
     * @param array<string, mixed> $attributes
     * @return \App\Models\PlanoEntregaEntrega
     */
    public function create(array $attributes): Model;

    /**
     * @param array<string, mixed> $attributes
     * @return \App\Models\PlanoEntregaEntrega|null
     */
    public function update(string|int $id, array $attributes): ?Model;

    /** #2461 RN46: toggle da marcação de Acompanhamento Especial; retorna o novo estado. */
    public function toggleAcompanhamentoEspecial(string $usuarioId, string $entregaId): bool;

    /** Próximo número identificador sequencial da Entrega (gerado pelo banco). */
    public function proximoNumero(): int;
}
