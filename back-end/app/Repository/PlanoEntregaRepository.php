<?php

declare(strict_types=1);

namespace App\Repository;

use App\Models\PlanoEntrega;
use App\Models\PlanoEntregaEntrega;
use App\V2\PlanoEntrega\DTOs\PlanoEntregaAvaliacaoDTO;
use App\Repository\Interfaces\EnvioRepositoryInterface;
use App\Repository\PlanoEntrega\Contracts\PlanoEntregaReadRepositoryContract;
use App\Repository\PlanoEntrega\Contracts\PlanoEntregaWriteRepositoryContract;
use App\V2\PlanoEntrega\DTOs\PlanoEntregaIndexDTO;
use App\V2\PlanoEntrega\DTOs\PlanoEntregaLegadoDTO;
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

    /**
     * #2495 RN39: Planos de Entregas "Em execução" (ATIVO) da unidade.
     *
     * @return list<array{id: string, nome: string}>
     */
    public function listarEmExecucaoDaUnidade(string $unidadeId): array
    {
        return $this->readRepository->listarEmExecucaoDaUnidade($unidadeId);
    }

    public function findByIdComRelacoes(string $id): ?PlanoEntrega
    {
        return $this->readRepository->findByIdComRelacoes($id);
    }

    public function buscarIndicadores(string $planoEntregaId): \App\V2\PlanoEntrega\DTOs\PlanoEntregaIndicadoresDTO
    {
        return $this->readRepository->buscarIndicadores($planoEntregaId);
    }

    public function buscarAvaliacao(string $planoEntregaId): ?PlanoEntregaAvaliacaoDTO
    {
        return $this->readRepository->buscarAvaliacao($planoEntregaId);
    }

    public function buscarDadosLegado(string $planoEntregaId): PlanoEntregaLegadoDTO
    {
        return $this->readRepository->buscarDadosLegado($planoEntregaId);
    }

    /** @return array<int, array<string, mixed>> */
    public function buscarNotasAvaliacao(string $planoEntregaId): array
    {
        return $this->readRepository->buscarNotasAvaliacao($planoEntregaId);
    }

    /**
     * @param array<string, mixed> $attributes
     */
    public function create(array $attributes): PlanoEntrega
    {
        /** @var PlanoEntrega */
        return $this->writeRepository->create($attributes);
    }

    public function delete(string $id): bool
    {
        return $this->writeRepository->delete($id);
    }

    /**
     * @param array<string, mixed> $attributes
     */
    public function update(string $id, array $attributes): ?PlanoEntrega
    {
        /** @var PlanoEntrega|null */
        return $this->writeRepository->update($id, $attributes);
    }

    public function existeSobreposicaoPeriodoNaUnidade(string $unidadeId, string $dataInicio, string $dataFim, ?string $excluirPlanoEntregaId = null): bool
    {
        return $this->readRepository->existeSobreposicaoPeriodoNaUnidade($unidadeId, $dataInicio, $dataFim, $excluirPlanoEntregaId);
    }

    public function existeEntregaForaDoPeriodo(string $planoEntregaId, string $dataInicio, string $dataFim): bool
    {
        return $this->readRepository->existeEntregaForaDoPeriodo($planoEntregaId, $dataInicio, $dataFim);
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

    /**
     * Todas as Entregas de um plano com o registro completo, para checagem de
     * integridade do cadastro (ex.: envio para homologação).
     */
    public function findAllEntregasCompletasByPlanoId(string $planoEntregaId): Collection
    {
        return $this->readRepository->findAllEntregasCompletasByPlanoId($planoEntregaId);
    }

    /**
     * #2461 RN49: indica se o plano possui ao menos uma Entrega ainda não Finalizada.
     */
    public function existeEntregaNaoFinalizada(string $planoEntregaId): bool
    {
        return $this->readRepository->existeEntregaNaoFinalizada($planoEntregaId);
    }

    /** @return array<int, array<string, mixed>> */
    public function resumoEntregasPorPlano(string $planoEntregaId): array
    {
        return $this->readRepository->resumoEntregasPorPlano($planoEntregaId);
    }

    /**
     * @return array<string, \App\V2\PlanoEntrega\Entrega\DTOs\EsforcosEntregaDTO>
     */
    public function esforcosPorPlano(string $planoEntregaId): array
    {
        return $this->readRepository->esforcosPorPlano($planoEntregaId);
    }

    /** @return array<string, array<int, array{nome: string}>> */
    public function participantesPorPlano(string $planoEntregaId): array
    {
        return $this->readRepository->participantesPorPlano($planoEntregaId);
    }

    public function findEntregaById(string $entregaId): ?PlanoEntregaEntrega
    {
        return $this->readRepository->findEntregaById($entregaId);
    }

    public function buscarPlanosEntregaListagem(PlanoEntregaIndexDTO $filtro): LengthAwarePaginator
    {
        return $this->readRepository->buscarPlanosEntregaListagem($filtro);
    }

    /**
     * #2461 RN38/RN39: esforço planejado/realizado por Plano de Entrega, em lote,
     * na MESMA fórmula canônica de `esforcosPorPlano`.
     *
     * @param array<string> $planosEntregaIds
     * @return array<string, \App\V2\PlanoEntrega\Entrega\DTOs\EsforcosEntregaDTO> [plano_entrega_id => esforcos]
     */
    public function esforcosPorPlanosEntrega(array $planosEntregaIds): array
    {
        return $this->readRepository->esforcosPorPlanosEntrega($planosEntregaIds);
    }

    /**
     * @param array<string> $planosEntregaIds
     * @return array<string, array{da_unidade: int, de_outras_unidades: int}>
     */
    public function participantesPorPlanosEntrega(array $planosEntregaIds): array
    {
        return $this->readRepository->participantesPorPlanosEntrega($planosEntregaIds);
    }

    /**
     * @param array<string> $planosEntregaIds
     * @return array<string, int>
     */
    public function planosTrabalhoCountPorPlanosEntrega(array $planosEntregaIds): array
    {
        return $this->readRepository->planosTrabalhoCountPorPlanosEntrega($planosEntregaIds);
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
