<?php

declare(strict_types=1);

namespace App\Repository\PlanoTrabalhoEntrega\Contracts;

use App\V2\PlanoTrabalho\Entrega\DTOs\ResumoForcaTrabalhoDTO;
use App\V2\PlanoTrabalho\Entrega\DTOs\SomatoriosEsforcoDTO;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * @see \App\Repository\PlanoTrabalhoEntrega\Eloquent\EloquentPlanoTrabalhoEntregaReadRepository
 */
interface PlanoTrabalhoEntregaReadRepositoryContract
{
    /** @return \App\Models\PlanoTrabalhoEntrega|null */
    public function findById(string|int $id): ?Model;

    /** @return \App\Models\PlanoTrabalhoEntrega|null */
    public function find(string|int $id): ?Model;

    public function existeVinculo(string $planoTrabalhoId, string $planoEntregaEntregaId, ?string $excludeId = null): bool;

    /**
     * @return Collection<int, \App\Models\PlanoTrabalhoEntrega>
     */
    public function findAllByPlanoTrabalho(string $planoTrabalhoId): Collection;

    /**
     * @return list<string>
     */
    public function idsPlanosTrabalhoPorPlanoEntregaEntrega(string $planoEntregaEntregaId): array;

    /**
     * RN68/RN69: indica se a Entrega do Plano de Entregas possui contribuição
     * (entrega de Plano de Trabalho) vinculada a um Plano de Trabalho que NÃO
     * esteja cancelado. Planos de Trabalho cancelados são a ressalva da regra.
     */
    public function possuiContribuicaoEmPlanoNaoCancelado(string $planoEntregaEntregaId): bool;

    public function resumoForcaTrabalhoPorPlano(string $planoTrabalhoId): ResumoForcaTrabalhoDTO;

    public function somatoriosEsforcoProjetados(
        string $planoTrabalhoId,
        ?string $entregaIdEmEdicao,
        float $forcaTrabalhoProjeto,
        float $esforcoExecutadoProjeto,
    ): SomatoriosEsforcoDTO;

    /**
     * Busca entregas com unidade do PE para cálculo de indicadores.
     *
     * @param array<string> $planoIds
     * @return Collection
     */
    public function buscarEntregasParaIndicadores(array $planoIds): Collection;
}
