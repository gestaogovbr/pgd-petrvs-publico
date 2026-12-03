<?php

declare(strict_types=1);

namespace App\Repository\PlanoEntrega\Contracts;

use App\Models\PlanoEntrega;
use App\V2\PlanoEntrega\DTOs\PlanoEntregaAvaliacaoDTO;
use App\V2\PlanoEntrega\DTOs\PlanoEntregaIndexDTO;
use App\V2\PlanoEntrega\DTOs\PlanoEntregaLegadoDTO;
use App\V2\PlanoEntrega\DTOs\AvaliacaoPendentePEBuscaDTO;
use App\V2\PlanoEntrega\DTOs\HomologacaoPendentePEBuscaDTO;
use App\V2\PlanoEntrega\DTOs\RegistroExecucaoAtrasoPEBuscaDTO;
use App\V2\PlanoEntrega\DTOs\VigentesPEBuscaDTO;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

interface PlanoEntregaReadRepositoryContract
{
    public function findById(string|int $id): ?PlanoEntrega;

    /**
     * #2495 RN39: Planos de Entregas da unidade no status "Em execução" (ATIVO),
     * ordenados por nome. Retorno escalar (id, nome) para navegação de vínculos.
     *
     * @return list<array{id: string, nome: string}>
     */
    public function listarEmExecucaoDaUnidade(string $unidadeId): array;

    public function findByIdComRelacoes(string $id): ?PlanoEntrega;

    public function buscarIndicadores(string $planoEntregaId): \App\V2\PlanoEntrega\DTOs\PlanoEntregaIndicadoresDTO;

    public function buscarAvaliacao(string $planoEntregaId): ?PlanoEntregaAvaliacaoDTO;

    /** Dados do plano que existiam na v1 e não são tratados pelas telas v2. */
    public function buscarDadosLegado(string $planoEntregaId): PlanoEntregaLegadoDTO;

    /** @return array<int, array<string, mixed>> */
    public function buscarNotasAvaliacao(string $planoEntregaId): array;

    public function buscarPlanosEntregaListagem(PlanoEntregaIndexDTO $filtro): LengthAwarePaginator;

    public function findOneParaEnvio(string|int $id): ?PlanoEntrega;

    public function findAllParaEnvio(int $chunkSize, callable $onChunk): void;

    public function chunkEnviosSemSucessoHaMaisDe(Carbon $antesDe, int $size, callable $callback): void;

    public function getPlanosEntregaAvaliacao(array $unidadesIds, ?string $criadosApos = null): Collection;

    public function paginatePlanosEntregaAvaliacao(AvaliacaoPendentePEBuscaDTO $busca): LengthAwarePaginator;

    public function getPlanosEntregaHomologacao(array $unidadesIds): Collection;

    public function paginatePlanosEntregaHomologacao(HomologacaoPendentePEBuscaDTO $busca): LengthAwarePaginator;

    public function getEntregasPlanoEntregaHomologacao(array $unidadesIds): Collection;

    public function getEntregasPlanoEntregaExecucao(array $unidadesIds, ?string $planoEntregaCriadoApos = null): Collection;

    public function findAllByUnidadeId(string $unidadeId, ?string $dataInicio = null, ?string $dataFim = null): Collection;

    public function existeSobreposicaoPeriodoNaUnidade(string $unidadeId, string $dataInicio, string $dataFim, ?string $excluirPlanoEntregaId = null): bool;

    public function existeEntregaForaDoPeriodo(string $planoEntregaId, string $dataInicio, string $dataFim): bool;

    public function countPlanosEntregaHomologacao(array $unidadesIds): int;

    public function countPlanosEntregaAvaliacao(array $unidadesIds, ?string $criadosApos = null): int;

    public function countEntregasSemProgresso(array $unidadesIds, ?string $planoEntregaCriadoApos = null): int;

    public function paginatePlanosEntregaComRegistroAtraso(RegistroExecucaoAtrasoPEBuscaDTO $busca): LengthAwarePaginator;

    public function paginatePlanosEntregaVigentes(VigentesPEBuscaDTO $busca): LengthAwarePaginator;

    public function findAllEntregasByPlanoId(string $planoEntregaId): Collection;

    /**
     * Todas as Entregas de um plano com o registro completo (não apenas os campos
     * de navegação), para checagem de integridade do cadastro antes do envio para
     * homologação.
     */
    public function findAllEntregasCompletasByPlanoId(string $planoEntregaId): Collection;

    /**
     * #2461 RN49: indica se o plano possui ao menos uma Entrega que ainda NÃO está na
     * situação Finalizada. Usado como guard do envio para avaliação.
     */
    public function existeEntregaNaoFinalizada(string $planoEntregaId): bool;

    /** @return array<int, array<string, mixed>> */
    public function resumoEntregasPorPlano(string $planoEntregaId): array;

    /**
     * #2461 RN43: esforço planejado/realizado por Entrega do plano. Entregas sem PT
     * vinculado não aparecem no mapa.
     *
     * @return array<string, \App\V2\PlanoEntrega\Entrega\DTOs\EsforcosEntregaDTO> [entrega_id => esforcos]
     */
    public function esforcosPorPlano(string $planoEntregaId): array;

    /** @return array<string, array<int, array{nome: string}>> */
    public function participantesPorPlano(string $planoEntregaId): array;

    /** @return \App\Models\PlanoEntregaEntrega|null */
    public function findEntregaById(string $entregaId): ?\App\Models\PlanoEntregaEntrega;

    /**
     * #2461 RN38/RN39: esforço planejado/realizado por Plano de Entrega, em lote,
     * na MESMA fórmula canônica de `esforcosPorPlano` ({@see \App\V2\PlanoTrabalho\Esforco\EsforcoPlanoTrabalhoSqlSupport}).
     * Planos sem PT vinculado não aparecem no mapa (contam 0 no consumidor).
     *
     * @param array<string> $planosEntregaIds
     * @return array<string, \App\V2\PlanoEntrega\Entrega\DTOs\EsforcosEntregaDTO> [plano_entrega_id => esforcos]
     */
    public function esforcosPorPlanosEntrega(array $planosEntregaIds): array;

    /**
     * #2288 RN27-RN29: conta participantes distintos por PE, separados entre os da
     * própria Unidade Executora e os de outras unidades. A lotação prevalece sobre
     * a vinculação e cada participante é contado uma única vez em cada grupo.
     *
     * @param array<string> $planosEntregaIds
     * @return array<string, array{da_unidade: int, de_outras_unidades: int}>
     */
    public function participantesPorPlanosEntrega(array $planosEntregaIds): array;

    /**
     * Conta planos de trabalho distintos vinculados a cada PE.
     *
     * @param array<string> $planosEntregaIds
     * @return array<string, int>
     */
    public function planosTrabalhoCountPorPlanosEntrega(array $planosEntregaIds): array;
}
