<?php

declare(strict_types=1);

namespace App\Repository\PlanoEntregaEntregaVinculo\Contracts;

/**
 * @see \App\Repository\PlanoEntregaEntregaVinculo\Eloquent\EloquentPlanoEntregaEntregaVinculoReadRepository
 *
 * Acesso a dados para a navegação e listagem dos vínculos da Entrega (#2495).
 * Retornos escalares em arrays simples; a montagem de DTOs fica no service.
 */
interface PlanoEntregaEntregaVinculoReadRepositoryContract
{
    /**
     * Planejamentos Institucionais disponíveis (RN24).
     *
     * @return list<array{id: string, nome: string}>
     */
    public function listarPlanejamentos(): array;

    /**
     * Itens de Planejamento no nível imediatamente subsequente (RN25/RN26).
     * $planejamentoId obrigatório; $objetivoPaiId null = objetivos raiz do planejamento.
     *
     * @return list<array{id: string, nome: string, tem_filhos: bool}>
     */
    public function listarObjetivos(string $planejamentoId, ?string $objetivoPaiId): array;

    /**
     * Cadeias de Valor disponíveis (RN30).
     *
     * @return list<array{id: string, nome: string}>
     */
    public function listarCadeiasValor(): array;

    /**
     * Processos da Cadeia de Valor no nível imediatamente subsequente (RN31/RN32).
     * $cadeiaValorId obrigatório; $processoPaiId null = processos raiz.
     *
     * @return list<array{id: string, nome: string, tem_filhos: bool}>
     */
    public function listarProcessos(string $cadeiaValorId, ?string $processoPaiId): array;

    /**
     * Unidades (dentre as informadas) que possuam ao menos um Plano de Entregas (RN37/RN38).
     *
     * @param list<string> $unidadeIds
     * @return list<array{id: string, nome: string}>
     */
    public function listarUnidadesComPlanoEntrega(array $unidadeIds): array;

    /**
     * Planos de Entregas da unidade no status "Em execução" (RN39).
     *
     * @return list<array{id: string, nome: string}>
     */
    public function listarPlanosEntregaEmExecucaoDaUnidade(string $unidadeId): array;

    /**
     * Entregas de um Plano de Entregas disponíveis para vínculo (RN40/RN42).
     *
     * @return list<array{id: string, nome: string}>
     */
    public function listarEntregasDoPlano(string $planoEntregaId): array;

    /**
     * Objetivos vinculados à entrega, com dados para montar o encadeamento (RN45-53).
     *
     * @return list<array{id: string, planejamento_objetivo_id: string}>
     */
    public function listarObjetivosVinculados(string $entregaId): array;

    /**
     * Processos vinculados à entrega (RN45-53).
     *
     * @return list<array{id: string, cadeia_processo_id: string}>
     */
    public function listarProcessosVinculados(string $entregaId): array;

    /**
     * Vínculos de entrega-entrega da entrega (RN36-51).
     *
     * @return list<array{id: string, entrega_vinculada_id: string}>
     */
    public function listarVinculosEntregaVinculados(string $entregaId): array;

    /**
     * Dados do objetivo para o encadeamento: planejamento + ancestrais + o próprio (RN48).
     * Chaveado por planejamento_objetivo_id.
     *
     * @param list<string> $objetivoIds
     * @return array<string, array{cadeia: list<string>, nome: string}>
     */
    public function dadosEncadeamentoObjetivos(array $objetivoIds): array;

    /**
     * Dados do processo para o encadeamento (RN48). Chaveado por cadeia_processo_id.
     *
     * @param list<string> $processoIds
     * @return array<string, array{cadeia: list<string>, nome: string}>
     */
    public function dadosEncadeamentoProcessos(array $processoIds): array;

    /**
     * Dados da entrega vinculada para o encadeamento Unidade › Plano › Entrega (RN49/RN50).
     * Chaveado por entrega (plano_entrega_entrega) id.
     *
     * @param list<string> $entregaIds
     * @return array<string, array{cadeia: list<string>, nome: string, etiqueta: ?string, unidade_id: string}>
     */
    public function dadosEncadeamentoEntregas(array $entregaIds): array;

    /**
     * Valida que todos os ids de objetivo pertencem a planejamentos existentes.
     *
     * @param list<string> $objetivoIds
     * @return list<string> ids inexistentes
     */
    public function objetivosInexistentes(array $objetivoIds): array;

    /**
     * @param list<string> $processoIds
     * @return list<string> ids inexistentes
     */
    public function processosInexistentes(array $processoIds): array;

    /**
     * Entregas (dentre as informadas) que NÃO pertencem a nenhuma das unidades elegíveis
     * (superiores/subordinadas) — usado para validar inclusão (RN37/RN38/RN42).
     *
     * @param list<string> $entregaIds
     * @param list<string> $unidadeIdsElegiveis
     * @return list<string> ids não elegíveis
     */
    public function entregasForaDasUnidades(array $entregaIds, array $unidadeIdsElegiveis): array;
}
