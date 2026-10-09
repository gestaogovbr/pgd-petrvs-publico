<?php

declare(strict_types=1);

namespace App\Repository\PlanoEntrega\Contracts;

use App\Models\PlanoEntrega;
use App\V2\PlanoEntrega\DTOs\PlanoEntregaAvaliacaoDTO;
use App\V2\PlanoEntrega\DTOs\PlanoEntregaIndexDTO;
use App\V2\PlanoEntrega\DTOs\AvaliacaoPendentePEBuscaDTO;
use App\V2\PlanoEntrega\DTOs\HomologacaoPendentePEBuscaDTO;
use App\V2\PlanoEntrega\DTOs\RegistroExecucaoAtrasoPEBuscaDTO;
use App\V2\PlanoEntrega\DTOs\VigentesPEBuscaDTO;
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

    /** @return array<int, array<string, mixed>> */
    public function buscarNotasAvaliacao(string $planoEntregaId): array;

    public function buscarPlanosEntregaListagem(PlanoEntregaIndexDTO $filtro): LengthAwarePaginator;

    public function findOneParaEnvio(string|int $id): ?PlanoEntrega;

    public function findAllParaEnvio(int $chunkSize, callable $onChunk): void;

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

    /** @return array<int, array<string, mixed>> */
    public function resumoEntregasPorPlano(string $planoEntregaId): array;

    /** @return array<string, array<int, array{nome: string}>> */
    public function participantesPorPlano(string $planoEntregaId): array;

    /** @return \App\Models\PlanoEntregaEntrega|null */
    public function findEntregaById(string $entregaId): ?\App\Models\PlanoEntregaEntrega;

    /**
     * Calcula o esforço total (soma de carga_horaria * forca_trabalho / 100) por PE.
     *
     * @param array<string> $planosEntregaIds
     * @return array<string, float> [plano_entrega_id => esforco_total]
     */
    public function esforcoTotalPorPlanosEntrega(array $planosEntregaIds): array;

    /**
     * Conta participantes distintos por PE, separados entre própria unidade e outras.
     *
     * @param array<string> $planosEntregaIds
     * @return array<string, array{propria_unidade: int, outras_unidades: int}>
     */
    public function participantesPorPlanosEntrega(array $planosEntregaIds): array;

    /**
     * Conta planos de trabalho distintos vinculados a cada PE.
     *
     * @param array<string> $planosEntregaIds
     * @return array<string, int>
     */
    public function planosTrabalhoCountPorPlanosEntrega(array $planosEntregaIds): array;

    /**
     * Calcula o esforço realizado (soma de carga_horaria * esforco_executado / 100) por PE.
     *
     * @param array<string> $planosEntregaIds
     * @return array<string, float>
     */
    public function esforcoRealizadoPorPlanosEntrega(array $planosEntregaIds): array;

    /**
     * Calcula a média do alcance das metas por PE.
     *
     * @param array<string> $planosEntregaIds
     * @return array<string, float>
     */
    public function mediaAlcanceMetasPorPlanosEntrega(array $planosEntregaIds): array;
}
