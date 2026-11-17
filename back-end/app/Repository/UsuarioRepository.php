<?php

declare(strict_types=1);

namespace App\Repository;

use App\Models\Usuario;
use App\Repository\Interfaces\EnvioRepositoryInterface;
use App\Repository\Usuario\Contracts\UsuarioReadRepositoryContract;
use App\Repository\Usuario\Contracts\UsuarioWriteRepositoryContract;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * @implements EnvioRepositoryInterface<Usuario>
 */
class UsuarioRepository implements EnvioRepositoryInterface
{
    public function __construct(
        private readonly UsuarioReadRepositoryContract $readRepository,
        private readonly UsuarioWriteRepositoryContract $writeRepository
    ) {
    }

    public function findById(string|int $id, $deleteTrashed = false): ?Usuario
    {
        return $this->readRepository->findById($id, $deleteTrashed);
    }

    public function findByIdComAreasTrabalho(string|int $id): ?Usuario
    {
        return $this->readRepository->findByIdComAreasTrabalho($id);
    }

    public function findByCpfOrEmail(string $cpf, ?string $email, ?string $exceptId = null, bool $withTrashed = false): ?Usuario
    {
        return $this->readRepository->findByCpfOrEmail($cpf, $email, $exceptId, $withTrashed);
    }

    public function isIntegrante(string $usuarioId, string $unidadeId, string $atribuicao): bool
    {
        return $this->readRepository->isIntegrante($usuarioId, $unidadeId, $atribuicao);
    }

    public function getAtribuicoes(string $usuarioId, string $unidadeId): array
    {
        return $this->readRepository->getAtribuicoes($usuarioId, $unidadeId);
    }

    public function isLotacao(string $usuarioId, string $unidadeId): bool
    {
        return $this->readRepository->isLotacao($usuarioId, $unidadeId);
    }

    public function findAllSemMatricula(): Collection
    {
        return $this->readRepository->findAllSemMatricula();
    }

    public function findByCpfAndLotacao(string $cpf, string $unidadeId, string $lotacaoAtribuicao = 'LOTADO'): ?Usuario
    {
        return $this->readRepository->findByCpfAndLotacao($cpf, $unidadeId, $lotacaoAtribuicao);
    }

    public function findAllByCpf(string $cpf): Collection
    {
        return $this->readRepository->findAllByCpf($cpf);
    }

    public function getUnidadesVinculadas(string $cpf): Collection
    {
        return $this->readRepository->getUnidadesVinculadas($cpf);
    }

    public function search(array $params, int $limit = 0)
    {
        return $this->readRepository->search($params, $limit);
    }

    public function create(array $attributes): Usuario
    {
        return $this->writeRepository->create($attributes);
    }

    public function newUsuario(array $attributes = []): Usuario
    {
        return $this->writeRepository->newUsuario($attributes);
    }

    public function update(string $id, array $attributes): ?Usuario
    {
        return $this->writeRepository->update($id, $attributes);
    }

    public function delete(string $id): bool
    {
        return $this->writeRepository->delete($id);
    }

    public function updateFotoPerfil(string $usuarioId, string $tipo, string $url, string $downloadedUrl): bool
    {
        return $this->writeRepository->updateFotoPerfil($usuarioId, $tipo, $url, $downloadedUrl);
    }

    public function limparEmail(string $usuarioId): bool
    {
        return $this->writeRepository->limparEmail($usuarioId);
    }

    public function removerVinculos(string $usuarioId): void
    {
        $this->writeRepository->removerVinculos($usuarioId);
    }

    public function findByMatricula(string $matricula): ?Usuario
    {
        return $this->readRepository->findByMatricula($matricula);
    }

    public function findAllByNomeMatricula(string $nomeMatricula, ?string $unidadeId = null): Collection
    {
        return $this->readRepository->findAllByNomeMatricula($nomeMatricula, $unidadeId);
    }

    public function findAgentesPublicosNoEscopoCadastrante(string $nomeMatricula, string $cadastranteId, int $limite = 50): Collection
    {
        return $this->readRepository->findAgentesPublicosNoEscopoCadastrante($nomeMatricula, $cadastranteId, $limite);
    }

    public function agenteEstaLotadoOuVinculadoNaUnidade(string $agenteId, string $unidadeId): bool
    {
        return $this->readRepository->agenteEstaLotadoOuVinculadoNaUnidade($agenteId, $unidadeId);
    }

    public function findByEmail(string $email): ?Usuario
    {
        return $this->readRepository->findByEmail($email);
    }

    public function findAllByEmailWithoutGlobalScopes(string $email, ?string $ignoreId = null): Collection
    {
        return $this->readRepository->findAllByEmailWithoutGlobalScopes($email, $ignoreId);
    }

    public function findAllExternosPresentesNaIntegracao(): Collection
    {
        return $this->readRepository->findAllExternosPresentesNaIntegracao();
    }

    public function findActivesByCpf(string $cpf): Collection
    {
        return $this->readRepository->findActivesByCpf($cpf);
    }

    public function loadUserWithRelations(string $userId, string $entidadeId): ?Usuario
    {
        return $this->readRepository->loadUserWithRelations($userId, $entidadeId);
    }

    public function findWithAreaTrabalho(string $userId, string $unidadeId): ?Usuario
    {
        return $this->readRepository->findWithAreaTrabalho($userId, $unidadeId);
    }

    public function findByCpf(string $cpf): ?Usuario
    {
        return $this->readRepository->findByCpf($cpf);
    }

    /**
     * @return Collection<int, Usuario>
     */
    public function findAllByCpfWithLotacao(string $cpf): Collection
    {
        return $this->readRepository->findAllByCpfWithLotacao($cpf);
    }

    /**
     * @return Collection<int, Usuario>
     */
    public function findAllByCpfUnfiltered(string $cpf): Collection
    {
        return $this->readRepository->findAllByCpfUnfiltered($cpf);
    }

    public function restore(string $id): bool
    {
        return $this->writeRepository->restore($id);
    }

    public function findAllParaEnvio(int $chunkSize, callable $onChunk): void
    {
        $this->readRepository->findAllParaEnvio($chunkSize, $onChunk);
    }

    public function chunkEnviosSemSucessoHaMaisDe(Carbon $antesDe, int $size, callable $callback): void
    {
        $this->readRepository->chunkEnviosSemSucessoHaMaisDe($antesDe, $size, $callback);
    }

    public function findOneParaEnvio(string $id): ?Usuario
    {
        return $this->readRepository->findOneParaEnvio($id);
    }

    public function agendarEnvio(Model $usuario, Carbon $dataAgendamento): void
    {
        /** @var Usuario $usuario */
        $this->writeRepository->agendarEnvio($usuario, $dataAgendamento);
    }

    public function registrarTentativa(Model $usuario): void
    {
        /** @var Usuario $usuario */
        $this->writeRepository->registrarTentativa($usuario);
    }

    public function registrarSucesso(Model $usuario): void
    {
        /** @var Usuario $usuario */
        $this->writeRepository->registrarSucesso($usuario);
    }

    public function registrarInsucesso(Model $usuario, string $mensagem): void
    {
        /** @var Usuario $usuario */
        $this->writeRepository->registrarInsucesso($usuario, $mensagem);
    }

    public function registrarConclusao(Model $usuario, string $mensagem): void
    {
        /** @var Usuario $usuario */
        $this->writeRepository->registrarConclusao($usuario, $mensagem);
    }

    public function registrarLog(Model $usuario, string $mensagem): void
    {
        /** @var Usuario $usuario */
        $this->writeRepository->registrarLog($usuario, $mensagem);
    }

    public function garantirCodUnidadeAutorizadora(Model $usuario, string $tenantId): void
    {
        /** @var Usuario $usuario */
        $this->writeRepository->garantirCodUnidadeAutorizadora($usuario, $tenantId);
    }

    public function atualizarCodUnidadeAutorizadora(string $codUnidadeAutorizadora, bool $somenteSemCodigo = false): int
    {
        return $this->writeRepository->atualizarCodUnidadeAutorizadora($codUnidadeAutorizadora, $somenteSemCodigo);
    }

    public function updateConfig(string $usuarioId, string $unidadeId): bool
    {
        return $this->writeRepository->updateConfig($usuarioId, $unidadeId);
    }

    /**
     * @param list<string> $unidadeIds
     * @return LengthAwarePaginator<Usuario>
     */
    public function findAgentesVisiveis(
        string $usuarioId,
        array $unidadeIds,
        ?string $termo = null,
        int $page = 1,
        int $perPage = 20
    ): LengthAwarePaginator {
        return $this->readRepository->findAgentesVisiveis($usuarioId, $unidadeIds, $termo, $page, $perPage);
    }

    /**
     * @param string[] $unidadeIds
     * @param string[] $atribuicoes
     * @return Collection<int, Usuario>
     */
    public function findIntegrantesPorUnidades(array $unidadeIds, array $atribuicoes): Collection
    {
        return $this->readRepository->findIntegrantesPorUnidades($unidadeIds, $atribuicoes);
    }
}
