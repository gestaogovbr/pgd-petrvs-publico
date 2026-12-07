<?php

declare(strict_types=1);

namespace App\Repository\PlanoEntregaEntrega\Contracts;

use App\Models\PlanoEntregaEntrega;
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

    /**
     * #2498 RN87-IV: replica os vínculos de hierarquia (planos_entregas_entregas_vinculos)
     * para a nova Entrega clonada: entrega_id = nova entrega, entrega_vinculada_id = pai.
     *
     * @param array<int, string> $entregaVinculadaIds ids das entregas vinculadas
     */
    public function createVinculosEntregas(string $entregaId, array $entregaVinculadaIds): void;

    /**
     * RN71/RN72: exclui (soft delete) a Entrega e as informações a ela diretamente
     * vinculadas (comentários, reações, progressos, produtos). Preserva o histórico.
     */
    public function deleteComDependencias(PlanoEntregaEntrega $entrega): void;

    /** Próximo número identificador sequencial da Entrega (gerado pelo banco). */
    public function proximoNumero(): int;

    /**
     * RN19/RN37 (opção sistema): inicia a Entrega (Incluída → Em andamento) sem
     * registrar histórico de situação, definindo também o início efetivo (RN46).
     * Usado pelo disparo agendado, que executa sem usuário autenticado.
     */
    public function iniciarPeloSistema(PlanoEntregaEntrega $entrega): void;
}
