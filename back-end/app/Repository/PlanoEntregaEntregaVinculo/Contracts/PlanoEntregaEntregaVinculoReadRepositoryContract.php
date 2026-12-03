<?php

declare(strict_types=1);

namespace App\Repository\PlanoEntregaEntregaVinculo\Contracts;

/**
 * @see \App\Repository\PlanoEntregaEntregaVinculo\Eloquent\EloquentPlanoEntregaEntregaVinculoReadRepository
 *
 * Leitura das tabelas de junção dos vínculos da Entrega (#2495): objetivos, processos
 * e vínculos entrega-entrega. Dados de outras entidades (Planejamento, Cadeia de Valor,
 * Unidade, Plano de Entregas, Entrega) são lidos pelos seus próprios repositórios.
 */
interface PlanoEntregaEntregaVinculoReadRepositoryContract
{
    /**
     * Objetivos (Planejamento Institucional) vinculados à entrega (RN45).
     *
     * @return list<array{id: string, planejamento_objetivo_id: string}>
     */
    public function listarObjetivosVinculados(string $entregaId): array;

    /**
     * Processos (Cadeia de Valor) vinculados à entrega (RN45).
     *
     * @return list<array{id: string, cadeia_processo_id: string}>
     */
    public function listarProcessosVinculados(string $entregaId): array;

    /**
     * Vínculos entrega-entrega da entrega (RN36-51).
     *
     * @return list<array{id: string, entrega_vinculada_id: string}>
     */
    public function listarVinculosEntregaVinculados(string $entregaId): array;

    /**
     * IDs das entregas SUPERIORES à entrega informada, cobrindo as duas representações:
     * - X é a dona vinculando entrega de unidade superior (modal RN37 e hierarquia: filho → pai);
     * - X é a vinculada apontada por uma dona de unidade subordinada (representação invertida).
     * Ordenados por created_at, sem duplicatas; vínculos removidos (soft delete) são ignorados.
     *
     * @return list<string>
     */
    public function listarEntregaSuperiorIds(string $entregaId): array;

    /**
     * IDs das entregas SUBORDINADAS à entrega informada, cobrindo as duas representações:
     * - X é a vinculada apontada por uma filha (hierarquia: filha → pai, direcao SUPERIOR);
     * - X é a dona que vinculou entrega de unidade subordinada (modal RN38).
     * Sem duplicatas; vínculos removidos (soft delete) são ignorados.
     *
     * @return list<string>
     */
    public function listarEntregaSubordinadaIds(string $entregaId): array;
}
