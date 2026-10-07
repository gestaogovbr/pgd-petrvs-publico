<?php

declare(strict_types=1);

namespace App\Repository\PlanoEntregaCiencia\Contracts;

use App\Models\PlanoEntregaCiencia;
use Illuminate\Database\Eloquent\Collection;

/**
 * @see \App\Repository\PlanoEntregaCiencia\Eloquent\EloquentPlanoEntregaCienciaReadRepository
 */
interface PlanoEntregaCienciaReadRepositoryContract
{
    public function findById(string|int $id): ?PlanoEntregaCiencia;

    /** Ciência pendente (confirmado_at null) com o audit e o plano carregados. */
    public function findPendenteComRelacoes(string $id): ?PlanoEntregaCiencia;

    /**
     * #2461 RN29: quantidade de ciências pendentes das unidades informadas.
     *
     * @param array<string> $unidadeIds
     */
    public function countPendentesPorUnidades(array $unidadeIds): int;

    /**
     * @param array<string> $unidadeIds
     * @return Collection<int, PlanoEntregaCiencia>
     */
    public function pendentesPorUnidades(array $unidadeIds): Collection;

    /**
     * #2461 RN31: ciências do PE indexadas por audit_id (para o Histórico anexar o
     * status da ciência à respectiva edição), com o usuário que registrou a ciência.
     *
     * @return array<int, PlanoEntregaCiencia> [audit_id => ciencia]
     */
    public function indexadasPorAudit(string $planoEntregaId): array;
}
