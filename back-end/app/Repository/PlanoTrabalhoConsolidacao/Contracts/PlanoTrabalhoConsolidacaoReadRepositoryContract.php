<?php

declare(strict_types=1);

namespace App\Repository\PlanoTrabalhoConsolidacao\Contracts;

use App\DTOs\PlanoTrabalho\PlanoTrabalhoConsolidacaoDataDTO;
use App\Models\PlanoTrabalhoConsolidacao;
use App\V2\PlanoTrabalho\DTOs\ResumoConsolidacoesDTO;

interface PlanoTrabalhoConsolidacaoReadRepositoryContract
{
    public function getConsolidacaoData(string $id): ?PlanoTrabalhoConsolidacaoDataDTO;

    public function findConsolidacaoById(string $id): ?PlanoTrabalhoConsolidacao;

    public function findAllByPlanoTrabalhoId(string $planoTrabalhoId): \Illuminate\Database\Eloquent\Collection;

    /** @return \Illuminate\Database\Eloquent\Collection<int, PlanoTrabalhoConsolidacao> */
    public function findPeriodosByPlanoTrabalhoId(string $planoTrabalhoId): \Illuminate\Database\Eloquent\Collection;

    public function findAllByPlanoTrabalhoIdAndPeriodo(string $planoTrabalhoId, string $dataInicio, string $dataFim): \Illuminate\Database\Eloquent\Collection;

    public function getPendentesAvaliacao(
        array $unidadesGerenciadasIds,
        array $unidadesSubordinadasIds,
        string $usuarioId,
        \DateTimeInterface $dataCorte
    ): \Illuminate\Database\Eloquent\Collection;

    public function resumoParaArquivamento(
        string $planoTrabalhoId,
        \DateTimeInterface $limiteRecurso,
        ?string $encerradoAt = null
    ): ResumoConsolidacoesDTO;

    public function possuiConsolidacaoFinalizadaPorPlano(string $planoTrabalhoId): bool;

    public function possuiPeriodoAberto(string $planoTrabalhoId): bool;

    public function findAvaliadasComPrazoRecurso(string $usuarioId, int $prazoDias): \Illuminate\Database\Eloquent\Collection;

    public function findConsolidacoesParaImpactoDispensa(string $usuarioId, string $dataInicio, string $dataFim): \Illuminate\Support\Collection;

    public function findConsolidacoesVigentes(string $planoTrabalhoId, ?string $encerradoAt): \Illuminate\Database\Eloquent\Collection;

    public function countConsolidacoesAtrasadas(string $usuarioId, array $unidadesIds): int;

    /**
     * @param string[] $unidadesIds
     * @return string[]
     */
    public function idsPlanosComConsolidacoesAtrasadas(string $usuarioId, array $unidadesIds): array;

    /**
     * @param string[] $unidadesIds
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator<\App\Models\PlanoTrabalho>
     */
    public function buscarPlanosComConsolidacoesAtrasadas(string $usuarioId, array $unidadesIds, int $page = 1, int $perPage = 15, ?string $orderBy = null, ?string $orderDir = null): \Illuminate\Contracts\Pagination\LengthAwarePaginator;

    /** @return \Illuminate\Database\Eloquent\Collection<int, PlanoTrabalhoConsolidacao> */
    public function findFuturasIncluidas(string $planoTrabalhoId, string $dataEncerramento): \Illuminate\Database\Eloquent\Collection;
}
