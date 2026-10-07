<?php

declare(strict_types=1);

namespace App\Repository;

use App\Repository\PlanoEntregaEntregaVinculo\Contracts\PlanoEntregaEntregaVinculoReadRepositoryContract;
use App\Repository\PlanoEntregaEntregaVinculo\Contracts\PlanoEntregaEntregaVinculoWriteRepositoryContract;

/**
 * Facade de acesso a dados dos vínculos de uma Entrega (#2495): navegação
 * progressiva (Planejamento, Cadeia de Valor, Entregas sup./sub.), listagem dos
 * vínculos cadastrados e sincronização (diff) por seção.
 */
class PlanoEntregaEntregaVinculoRepository
{
    public function __construct(
        private readonly PlanoEntregaEntregaVinculoReadRepositoryContract $readRepository,
        private readonly PlanoEntregaEntregaVinculoWriteRepositoryContract $writeRepository,
    ) {
    }

    // -------- Navegação --------

    /** @return list<array{id: string, nome: string}> */
    public function listarPlanejamentos(): array
    {
        return $this->readRepository->listarPlanejamentos();
    }

    /** @return list<array{id: string, nome: string, tem_filhos: bool}> */
    public function listarObjetivos(string $planejamentoId, ?string $objetivoPaiId): array
    {
        return $this->readRepository->listarObjetivos($planejamentoId, $objetivoPaiId);
    }

    /** @return list<array{id: string, nome: string}> */
    public function listarCadeiasValor(): array
    {
        return $this->readRepository->listarCadeiasValor();
    }

    /** @return list<array{id: string, nome: string, tem_filhos: bool}> */
    public function listarProcessos(string $cadeiaValorId, ?string $processoPaiId): array
    {
        return $this->readRepository->listarProcessos($cadeiaValorId, $processoPaiId);
    }

    /**
     * @param list<string> $unidadeIds
     * @return list<array{id: string, nome: string}>
     */
    public function listarUnidadesComPlanoEntrega(array $unidadeIds): array
    {
        return $this->readRepository->listarUnidadesComPlanoEntrega($unidadeIds);
    }

    /** @return list<array{id: string, nome: string}> */
    public function listarPlanosEntregaEmExecucaoDaUnidade(string $unidadeId): array
    {
        return $this->readRepository->listarPlanosEntregaEmExecucaoDaUnidade($unidadeId);
    }

    /** @return list<array{id: string, nome: string}> */
    public function listarEntregasDoPlano(string $planoEntregaId): array
    {
        return $this->readRepository->listarEntregasDoPlano($planoEntregaId);
    }

    // -------- Listagem de vínculos cadastrados --------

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
     * @param list<string> $objetivoIds
     * @return array<string, array{cadeia: list<string>, nome: string}>
     */
    public function dadosEncadeamentoObjetivos(array $objetivoIds): array
    {
        return $this->readRepository->dadosEncadeamentoObjetivos($objetivoIds);
    }

    /**
     * @param list<string> $processoIds
     * @return array<string, array{cadeia: list<string>, nome: string}>
     */
    public function dadosEncadeamentoProcessos(array $processoIds): array
    {
        return $this->readRepository->dadosEncadeamentoProcessos($processoIds);
    }

    /**
     * @param list<string> $entregaIds
     * @return array<string, array{cadeia: list<string>, nome: string, etiqueta: ?string, unidade_id: string}>
     */
    public function dadosEncadeamentoEntregas(array $entregaIds): array
    {
        return $this->readRepository->dadosEncadeamentoEntregas($entregaIds);
    }

    // -------- Validação de existência / elegibilidade --------

    /**
     * @param list<string> $objetivoIds
     * @return list<string>
     */
    public function objetivosInexistentes(array $objetivoIds): array
    {
        return $this->readRepository->objetivosInexistentes($objetivoIds);
    }

    /**
     * @param list<string> $processoIds
     * @return list<string>
     */
    public function processosInexistentes(array $processoIds): array
    {
        return $this->readRepository->processosInexistentes($processoIds);
    }

    /**
     * @param list<string> $entregaIds
     * @param list<string> $unidadeIdsElegiveis
     * @return list<string>
     */
    public function entregasForaDasUnidades(array $entregaIds, array $unidadeIdsElegiveis): array
    {
        return $this->readRepository->entregasForaDasUnidades($entregaIds, $unidadeIdsElegiveis);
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
