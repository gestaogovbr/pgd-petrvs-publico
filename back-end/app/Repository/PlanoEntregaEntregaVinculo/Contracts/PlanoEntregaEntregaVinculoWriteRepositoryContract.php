<?php

declare(strict_types=1);

namespace App\Repository\PlanoEntregaEntregaVinculo\Contracts;

/**
 * @see \App\Repository\PlanoEntregaEntregaVinculo\Eloquent\EloquentPlanoEntregaEntregaVinculoWriteRepository
 *
 * Sincronização (diff) dos vínculos de uma seção da Entrega (#2495 RN10/RN11/RN56).
 * Cada método recebe o estado final desejado (lista de ids de elementos) e aplica
 * as inclusões/remoções (soft-delete) correspondentes, em transação no service.
 */
interface PlanoEntregaEntregaVinculoWriteRepositoryContract
{
    /**
     * @param list<string> $objetivoIds planejamento_objetivo_id desejados
     * @return array{incluidos: int, removidos: int}
     */
    public function sincronizarObjetivos(string $entregaId, array $objetivoIds): array;

    /**
     * @param list<string> $processoIds cadeia_processo_id desejados
     * @return array{incluidos: int, removidos: int}
     */
    public function sincronizarProcessos(string $entregaId, array $processoIds): array;

    /**
     * @param list<string> $entregaVinculadaIds desejados
     * @return array{incluidos: int, removidos: int}
     */
    public function sincronizarVinculosEntregas(string $entregaId, array $entregaVinculadaIds): array;
}
