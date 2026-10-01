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

    /**
     * #2498 RN85/RN87: cria uma Entrega vinculada a um Plano de Entregas (clonagem).
     *
     * @param array<string, mixed> $attributes
     * @return \App\Models\PlanoEntregaEntrega
     */
    public function createForPlano(string $planoEntregaId, array $attributes): Model;

    /**
     * #2498 RN87-IV: replica os vínculos (objetivos/processos) para a nova Entrega clonada.
     *
     * @param array<int, string> $objetivosIds planejamento_objetivo_id
     * @param array<int, string> $processosIds cadeia_processo_id
     */
    public function createVinculos(string $entregaId, array $objetivosIds, array $processosIds): void;
}
