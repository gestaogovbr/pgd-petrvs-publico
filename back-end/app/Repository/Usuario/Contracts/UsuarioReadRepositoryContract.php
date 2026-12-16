<?php

declare(strict_types=1);

namespace App\Repository\Usuario\Contracts;

use App\Models\Usuario;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

interface UsuarioReadRepositoryContract
{
    public function findById(string|int $id, bool $deleteTrashed = false): ?Usuario;

    /** Utilizador com eager load `areasTrabalho.unidade` (ex.: contexto de controllers). */
    public function findByIdComAreasTrabalho(string|int $id): ?Usuario;

    public function findByCpfOrEmail(string $cpf, ?string $email, ?string $exceptId = null, bool $withTrashed = false): ?Usuario;
    public function isIntegrante(string $usuarioId, string $unidadeId, string $atribuicao): bool;
    public function getAtribuicoes(string $usuarioId, string $unidadeId): array;
    public function isLotacao(string $usuarioId, string $unidadeId): bool;
    public function findAllSemMatricula(): Collection;
    public function findByCpfAndLotacao(string $cpf, string $unidadeId, string $lotacaoAtribuicao = 'LOTADO'): ?Usuario;
    public function findAllByCpf(string $cpf): Collection;
    public function getUnidadesVinculadas(string $cpf): Collection;
    public function search(array $params, int $limit = 0);
    public function findByMatricula(string $matricula): ?Usuario;
    public function findAllByNomeMatricula(string $nomeMatricula, ?string $unidadeId = null): Collection;
    public function findAgentesPublicosNoEscopoCadastrante(string $nomeMatricula, string $cadastranteId, int $limite = 50): Collection;
    public function agenteEstaLotadoOuVinculadoNaUnidade(string $agenteId, string $unidadeId): bool;

    /**
     * Builder base dos agentes públicos no escopo de unidades informado.
     *
     * Critérios: perfil diferente de Consulta e vínculo de lotação/vinculação
     * (LOTADO ou COLABORADOR) ou lotação SIAPE na unidade do escopo. Quando
     * `$somenteParticipantes` é true, restringe também a indicação de
     * participante no SIAPE (`participa_pgd = 'sim'`).
     *
     * Retorna um builder novo a cada chamada, para que filtros adicionais
     * (ex.: "possui plano de trabalho") não vazem entre as contagens.
     *
     * @param  list<string>  $unidadeIds
     * @return Builder<Usuario>
     */
    public function queryParticipantesPgdNasUnidades(array $unidadeIds, bool $somenteParticipantes = true): Builder;

    public function findByEmail(string $email): ?Usuario;
    public function findAllByEmailWithoutGlobalScopes(string $email, ?string $ignoreId = null): Collection;
    public function findAllExternosPresentesNaIntegracao(): Collection;
    public function findActivesByCpf(string $cpf): Collection;
    public function loadUserWithRelations(string $userId, string $entidadeId): ?Usuario;
    public function findWithAreaTrabalho(string $userId, string $unidadeId): ?Usuario;
    public function findByCpf(string $cpf): ?Usuario;
    /**
     * @return Collection<int, Usuario>
     */
    public function findAllByCpfWithLotacao(string $cpf): Collection;

    /**
     * @return Collection<int, Usuario>
     */
    public function findAllByCpfUnfiltered(string $cpf): Collection;
    public function findAllParaEnvio(int $chunkSize, callable $onChunk): void;

    public function chunkEnviosSemSucessoHaMaisDe(Carbon $antesDe, int $size, callable $callback): void;

    public function findOneParaEnvio(string $id): ?Usuario;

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
    ): LengthAwarePaginator;

    /**
     * @param string[] $unidadeIds
     * @param string[] $atribuicoes
     * @return Collection<int, Usuario>
     */
    public function findIntegrantesPorUnidades(array $unidadeIds, array $atribuicoes): Collection;

    /** @return list<string> */
    public function cpfsAtivosGerenciadosPeloSiape(): array;

    /** @return Collection<int, Usuario> */
    public function findComMatriculaByCpf(string $cpf): Collection;

    /** @return list<string> */
    public function matriculasElegiveisParaBlacklistSiape(string $cpf): array;
}
