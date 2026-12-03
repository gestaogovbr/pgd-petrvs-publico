<?php

declare(strict_types=1);

namespace App\Repository;

use App\Repository\PlanoEntregaEntregaVinculo\Contracts\PlanoEntregaEntregaVinculoReadRepositoryContract;
use App\Repository\PlanoEntregaEntregaVinculo\Contracts\PlanoEntregaEntregaVinculoWriteRepositoryContract;

/**
 * Facade das tabelas de junção dos vínculos de uma Entrega (#2495): leitura dos
 * vínculos cadastrados (objetivos/processos/entregas) e sincronização (diff) por seção.
 * Dados de outras entidades são lidos pelos repositórios próprios de cada uma.
 */
class PlanoEntregaEntregaVinculoRepository
{
    public function __construct(
        private readonly PlanoEntregaEntregaVinculoReadRepositoryContract $readRepository,
        private readonly PlanoEntregaEntregaVinculoWriteRepositoryContract $writeRepository,
    ) {
    }

    // -------- Leitura dos vínculos cadastrados --------

    /** @return list<array{id: string, planejamento_objetivo_id: string}> */
    public function listarObjetivosVinculados(string $entregaId): array
    {
        return $this->readRepository->listarObjetivosVinculados($entregaId);
    }

    /** @return list<array{id: string, cadeia_processo_id: string}> */
    public function listarProcessosVinculados(string $entregaId): array
    {
        return $this->readRepository->listarProcessosVinculados($entregaId);
    }

    /** @return list<array{id: string, entrega_vinculada_id: string}> */
    public function listarVinculosEntregaVinculados(string $entregaId): array
    {
        return $this->readRepository->listarVinculosEntregaVinculados($entregaId);
    }

    /**
     * IDs das entregas SUPERIORES à entrega informada (as duas representações
     * de hierarquia), ordenados por created_at, sem duplicatas (RN37/RN45).
     *
     * @return list<string>
     */
    public function listarEntregaSuperiorIds(string $entregaId): array
    {
        return $this->readRepository->listarEntregaSuperiorIds($entregaId);
    }

    /**
     * IDs das entregas SUBORDINADAS à entrega informada (as duas representações
     * de hierarquia), sem duplicatas (RN38/RN45).
     *
     * @return list<string>
     */
    public function listarEntregaSubordinadaIds(string $entregaId): array
    {
        return $this->readRepository->listarEntregaSubordinadaIds($entregaId);
    }

    // -------- Sincronização (diff) --------

    /**
     * @param list<string> $objetivoIds
     * @return array{incluidos: int, removidos: int}
     */
    public function sincronizarObjetivos(string $entregaId, array $objetivoIds): array
    {
        return $this->writeRepository->sincronizarObjetivos($entregaId, $objetivoIds);
    }

    /**
     * @param list<string> $processoIds
     * @return array{incluidos: int, removidos: int}
     */
    public function sincronizarProcessos(string $entregaId, array $processoIds): array
    {
        return $this->writeRepository->sincronizarProcessos($entregaId, $processoIds);
    }

    /**
     * @param list<string> $entregaVinculadaIds
     * @return array{incluidos: int, removidos: int}
     */
    public function sincronizarVinculosEntregas(string $entregaId, array $entregaVinculadaIds): array
    {
        return $this->writeRepository->sincronizarVinculosEntregas($entregaId, $entregaVinculadaIds);
    }
}
