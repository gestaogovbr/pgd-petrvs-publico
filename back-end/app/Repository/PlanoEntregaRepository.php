<?php

declare(strict_types=1);

namespace App\Repository;

use App\Models\PlanoEntrega;
use App\Models\PlanoEntregaEntrega;
use App\Repository\Interfaces\EnvioRepositoryInterface;
use App\Repository\PlanoEntrega\Contracts\PlanoEntregaReadRepositoryContract;
use App\Repository\PlanoEntrega\Contracts\PlanoEntregaWriteRepositoryContract;
use App\V2\PlanoEntrega\DTOs\AvaliacaoPendentePEBuscaDTO;
use App\V2\PlanoEntrega\DTOs\HomologacaoPendentePEBuscaDTO;
use App\V2\PlanoEntrega\DTOs\RegistroExecucaoAtrasoPEBuscaDTO;
use App\V2\PlanoEntrega\DTOs\VigentesPEBuscaDTO;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * @implements EnvioRepositoryInterface<PlanoEntrega>
 */
class PlanoEntregaRepository implements EnvioRepositoryInterface
{
    public function __construct(
        private readonly PlanoEntregaReadRepositoryContract $readRepository,
        private readonly PlanoEntregaWriteRepositoryContract $writeRepository
    ) {}

    public function findById(string|int $id, $deleteTrashed = false): ?PlanoEntrega
    {
        return $this->readRepository->findById($id);
    }

    public function findOneParaEnvio(string|int $id): ?PlanoEntrega
    {
        return $this->readRepository->findOneParaEnvio($id);
    }

    public function findAllParaEnvio(int $chunkSize, callable $onChunk): void
    {
        $this->readRepository->findAllParaEnvio($chunkSize, $onChunk);
    }

    public function chunkEnviosSemSucessoHaMaisDe(Carbon $antesDe, int $size, callable $callback): void
    {
        $this->readRepository->chunkEnviosSemSucessoHaMaisDe($antesDe, $size, $callback);
    }

    public function getPlanosEntregaAvaliacao(array $unidadesIds, ?string $criadosApos = null): Collection
    {
        return $this->readRepository->getPlanosEntregaAvaliacao($unidadesIds, $criadosApos);
    }

    public function paginatePlanosEntregaAvaliacao(AvaliacaoPendentePEBuscaDTO $busca): LengthAwarePaginator
    {
        return $this->readRepository->paginatePlanosEntregaAvaliacao($busca);
    }

    public function getPlanosEntregaHomologacao(array $unidadesIds): Collection
    {
        return $this->readRepository->getPlanosEntregaHomologacao($unidadesIds);
    }

    public function paginatePlanosEntregaHomologacao(HomologacaoPendentePEBuscaDTO $busca): LengthAwarePaginator
    {
        return $this->readRepository->paginatePlanosEntregaHomologacao($busca);
    }

    public function getEntregasPlanoEntregaHomologacao(array $unidadesIds): Collection
    {
        return $this->readRepository->getEntregasPlanoEntregaHomologacao($unidadesIds);
    }

    public function getEntregasPlanoEntregaExecucao(array $unidadesIds, ?string $planoEntregaCriadoApos = null): Collection
    {
        return $this->readRepository->getEntregasPlanoEntregaExecucao($unidadesIds, $planoEntregaCriadoApos);
    }

    public function agendarEnvio(Model $planoEntrega, Carbon $dataAgendamento): void
    {
        /** @var PlanoEntrega $planoEntrega */
        $this->writeRepository->agendarEnvio($planoEntrega, $dataAgendamento);
    }

    public function registrarTentativa(Model $planoEntrega): void
    {
        /** @var PlanoEntrega $planoEntrega */
        $this->writeRepository->registrarTentativa($planoEntrega);
    }

    public function registrarSucesso(Model $planoEntrega): void
    {
        /** @var PlanoEntrega $planoEntrega */
        $this->writeRepository->registrarSucesso($planoEntrega);
    }

    public function registrarInsucesso(Model $planoEntrega, string $mensagem): void
    {
        /** @var PlanoEntrega $planoEntrega */
        $this->writeRepository->registrarInsucesso($planoEntrega, $mensagem);
    }

    public function registrarConclusao(Model $planoEntrega, string $mensagem): void
    {
        /** @var PlanoEntrega $planoEntrega */
        $this->writeRepository->registrarConclusao($planoEntrega, $mensagem);
    }

    public function registrarLog(Model $planoEntrega, string $mensagem): void
    {
       /** @var PlanoEntrega $planoEntrega */
        $this->writeRepository->registrarLog($planoEntrega, $mensagem);
    }

    public function garantirCodUnidadeAutorizadora(Model $planoEntrega, string $tenantId): void
    {
        /** @var PlanoEntrega $planoEntrega */
        $this->writeRepository->garantirCodUnidadeAutorizadora($planoEntrega, $tenantId);
    }

    public function atualizarCodUnidadeAutorizadora(string $codUnidadeAutorizadora, bool $somenteSemCodigo = false): int
    {
        return $this->writeRepository->atualizarCodUnidadeAutorizadora($codUnidadeAutorizadora, $somenteSemCodigo);
    }

    public function findAllByUnidadeId(string $unidadeId, ?string $dataInicio = null, ?string $dataFim = null): Collection
    {
        return $this->readRepository->findAllByUnidadeId($unidadeId, $dataInicio, $dataFim);
    }

    public function findAllEntregasByPlanoId(string $planoEntregaId): Collection
    {
        return $this->readRepository->findAllEntregasByPlanoId($planoEntregaId);
    }

    public function findEntregaById(string $entregaId): ?PlanoEntregaEntrega
    {
        return $this->readRepository->findEntregaById($entregaId);
    }

    public function countPlanosEntregaHomologacao(array $unidadesIds): int
    {
        return $this->readRepository->countPlanosEntregaHomologacao($unidadesIds);
    }

    public function countPlanosEntregaAvaliacao(array $unidadesIds, ?string $criadosApos = null): int
    {
        return $this->readRepository->countPlanosEntregaAvaliacao($unidadesIds, $criadosApos);
    }

    public function countEntregasSemProgresso(array $unidadesIds, ?string $planoEntregaCriadoApos = null): int
    {
        return $this->readRepository->countEntregasSemProgresso($unidadesIds, $planoEntregaCriadoApos);
    }

    public function paginatePlanosEntregaComRegistroAtraso(RegistroExecucaoAtrasoPEBuscaDTO $busca): LengthAwarePaginator
    {
        return $this->readRepository->paginatePlanosEntregaComRegistroAtraso($busca);
    }

    public function paginatePlanosEntregaVigentes(VigentesPEBuscaDTO $busca): LengthAwarePaginator
    {
        return $this->readRepository->paginatePlanosEntregaVigentes($busca);
    }
}
