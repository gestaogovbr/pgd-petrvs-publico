<?php

declare(strict_types=1);

namespace App\Repository;

use App\DTOs\PlanoTrabalho\PlanoTrabalhoConsolidacaoDataDTO;
use App\Models\PlanoTrabalhoConsolidacao;
use App\Repository\PlanoTrabalhoConsolidacao\Contracts\PlanoTrabalhoConsolidacaoReadRepositoryContract;
use App\Repository\PlanoTrabalhoConsolidacao\Contracts\PlanoTrabalhoConsolidacaoWriteRepositoryContract;
use App\V2\PlanoTrabalho\DTOs\ResumoConsolidacoesDTO;
use Illuminate\Database\Eloquent\Collection;

class PlanoTrabalhoConsolidacaoRepository
{
    public function __construct(
        private readonly PlanoTrabalhoConsolidacaoReadRepositoryContract $readRepository,
        private readonly PlanoTrabalhoConsolidacaoWriteRepositoryContract $writeRepository,
    ) {}

    public function getConsolidacaoData(string $id): ?PlanoTrabalhoConsolidacaoDataDTO
    {
        return $this->readRepository->getConsolidacaoData($id);
    }

    public function findConsolidacaoById(string $id): ?PlanoTrabalhoConsolidacao
    {
        return $this->readRepository->findConsolidacaoById($id);
    }

    public function findAllByPlanoTrabalhoId(string $planoTrabalhoId): Collection
    {
        return $this->readRepository->findAllByPlanoTrabalhoId($planoTrabalhoId);
    }

    /** @return Collection<int, PlanoTrabalhoConsolidacao> */
    public function findPeriodosByPlanoTrabalhoId(string $planoTrabalhoId): Collection
    {
        return $this->readRepository->findPeriodosByPlanoTrabalhoId($planoTrabalhoId);
    }

    public function findAllByPlanoTrabalhoIdAndPeriodo(string $planoTrabalhoId, string $dataInicio, string $dataFim): Collection
    {
        return $this->readRepository->findAllByPlanoTrabalhoIdAndPeriodo($planoTrabalhoId, $dataInicio, $dataFim);
    }

    public function getPendentesAvaliacao(
        array $unidadesGerenciadasIds,
        array $unidadesSubordinadasIds,
        string $usuarioId,
        \DateTimeInterface $dataCorte
    ): Collection {
        return $this->readRepository->getPendentesAvaliacao(
            $unidadesGerenciadasIds,
            $unidadesSubordinadasIds,
            $usuarioId,
            $dataCorte
        );
    }

    public function resumoParaArquivamento(
        string $planoTrabalhoId,
        \DateTimeInterface $limiteRecurso,
        ?string $encerradoAt = null
    ): ResumoConsolidacoesDTO {
        return $this->readRepository->resumoParaArquivamento($planoTrabalhoId, $limiteRecurso, $encerradoAt);
    }

    public function possuiConsolidacaoFinalizadaPorPlano(string $planoTrabalhoId): bool
    {
        return $this->readRepository->possuiConsolidacaoFinalizadaPorPlano($planoTrabalhoId);
    }

    public function possuiPeriodoAberto(string $planoTrabalhoId): bool
    {
        return $this->readRepository->possuiPeriodoAberto($planoTrabalhoId);
    }

    public function findAvaliadasComPrazoRecurso(string $usuarioId, int $prazoDias): Collection
    {
        return $this->readRepository->findAvaliadasComPrazoRecurso($usuarioId, $prazoDias);
    }

    public function findConsolidacoesParaImpactoDispensa(string $usuarioId, string $dataInicio, string $dataFim): \Illuminate\Support\Collection
    {
        return $this->readRepository->findConsolidacoesParaImpactoDispensa($usuarioId, $dataInicio, $dataFim);
    }

    public function findConsolidacoesVigentes(string $planoTrabalhoId, ?string $encerradoAt): Collection
    {
        return $this->readRepository->findConsolidacoesVigentes($planoTrabalhoId, $encerradoAt);
    }

    public function countConsolidacoesAtrasadas(string $usuarioId, array $unidadesIds): int
    {
        return $this->readRepository->countConsolidacoesAtrasadas($usuarioId, $unidadesIds);
    }

    /**
     * @param string[] $unidadesIds
     * @return string[]
     */
    public function idsPlanosComConsolidacoesAtrasadas(string $usuarioId, array $unidadesIds): array
    {
        return $this->readRepository->idsPlanosComConsolidacoesAtrasadas($usuarioId, $unidadesIds);
    }

    /**
     * @param string[] $unidadesIds
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator<\App\Models\PlanoTrabalho>
     */
    public function buscarPlanosComConsolidacoesAtrasadas(string $usuarioId, array $unidadesIds, int $page = 1, int $perPage = 15, ?string $orderBy = null, ?string $orderDir = null): \Illuminate\Contracts\Pagination\LengthAwarePaginator
    {
        return $this->readRepository->buscarPlanosComConsolidacoesAtrasadas($usuarioId, $unidadesIds, $page, $perPage, $orderBy, $orderDir);
    }

    public function create(array $attributes): PlanoTrabalhoConsolidacao
    {
        /** @var PlanoTrabalhoConsolidacao */
        return $this->writeRepository->create($attributes);
    }

    public function update(string $id, array $attributes): ?PlanoTrabalhoConsolidacao
    {
        /** @var PlanoTrabalhoConsolidacao|null */
        return $this->writeRepository->update($id, $attributes);
    }

    public function delete(string $id): bool
    {
        return $this->writeRepository->delete($id);
    }

    /**
     * @deprecated #2270 - Será eliminado com a remoção da tabela pivot
     */
    public function createAfastamentoVinculo(array $attributes): void
    {
        $this->writeRepository->createAfastamentoVinculo($attributes);
    }

    /**
     * @deprecated #2270 - Será eliminado com a remoção da tabela pivot
     */
    public function updateAfastamentoSnapshot(string $afastamentoId, string $snapshot): void
    {
        $this->writeRepository->updateAfastamentoSnapshot($afastamentoId, $snapshot);
    }

    /**
     * @deprecated #2270 - Será eliminado com a remoção da tabela pivot
     */
    public function deleteAfastamentoVinculos(string $afastamentoId): void
    {
        $this->writeRepository->deleteAfastamentoVinculos($afastamentoId);
    }

    public function ajustarDataFimVigente(string $planoTrabalhoId, string $dataEncerramento): void
    {
        $this->writeRepository->ajustarDataFimVigente($planoTrabalhoId, $dataEncerramento);
    }

    public function encerrarPeriodosFuturos(string $planoTrabalhoId, string $dataEncerramento, string $justificativa): void
    {
        $this->writeRepository->encerrarPeriodosFuturos($planoTrabalhoId, $dataEncerramento, $justificativa);
    }
}
