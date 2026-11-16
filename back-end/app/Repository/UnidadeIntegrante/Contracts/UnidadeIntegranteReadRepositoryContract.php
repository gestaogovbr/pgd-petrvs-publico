<?php

declare(strict_types=1);

namespace App\Repository\UnidadeIntegrante\Contracts;

use Illuminate\Database\Eloquent\Collection;

/**
 * @see \App\Repository\UnidadeIntegrante\Eloquent\EloquentUnidadeIntegranteReadRepository
 */
interface UnidadeIntegranteReadRepositoryContract
{
    public function findAllCuradoresByUsuario(string $usuarioId): Collection;
    public function findAllColaboracoesByUsuario(string $usuarioId): Collection;
    public function findAllGerenciasSubstitutasByUsuario(string $usuarioId): Collection;
    public function findAllGerenciasDelegadasByUsuario(string $usuarioId): Collection;
    public function findAllGerenciasTitularesByUsuario(string $usuarioId): Collection;
    public function findAllLotacoesByUsuario(string $usuarioId): Collection;
    public function findGestorByUnidade(string $unidadeId): ?\App\Models\UnidadeIntegrante;
    public function findUnidadeIntegrante(string $usuarioId, string $unidadeId): ?\App\Models\UnidadeIntegrante;
    public function findAllByUsuario(string $usuarioId): Collection;

    /** Integrantes com ao menos uma atribuição não excluída (escopo Plano de Trabalho). */
    public function findAllComAtribuicoesAtivasByUsuario(string $usuarioId): Collection;

    public function isUsuarioIntegranteAtivo(string $unidadeId, string $usuarioId): bool;

    public function countLotadosByUnidade(string $unidadeId): int;

    public function countAtivosByUnidade(string $unidadeId): int;

    /**
     * @return list<string>
     */
    public function findIdsAtivosByUnidade(string $unidadeId): array;
    /**
     * RN05: chefia titular ou substituta em unidade executora.
     */
    public function usuarioEhChefiaDeUnidadeExecutora(string $usuarioId): bool;
}
