<?php

declare(strict_types=1);

namespace App\Repository\PlanoEntregaCiencia\Eloquent;

use App\Models\PlanoEntregaCiencia;
use App\Repository\Eloquent\AbstractEloquentReadRepository;
use App\Repository\PlanoEntregaCiencia\Contracts\PlanoEntregaCienciaReadRepositoryContract;
use Illuminate\Database\Eloquent\Collection;

/**
 * @extends AbstractEloquentReadRepository<PlanoEntregaCiencia>
 */
class EloquentPlanoEntregaCienciaReadRepository extends AbstractEloquentReadRepository implements PlanoEntregaCienciaReadRepositoryContract
{
    public function __construct(PlanoEntregaCiencia $model)
    {
        $this->model = $model;
    }

    public function findById(string|int $id): ?PlanoEntregaCiencia
    {
        /** @var PlanoEntregaCiencia|null */
        return parent::findById($id);
    }

    public function findPendenteComRelacoes(string $id): ?PlanoEntregaCiencia
    {
        /** @var PlanoEntregaCiencia|null */
        return $this->query()
            ->whereKey($id)
            ->whereNull('confirmado_at')
            ->with(['audit', 'planoEntrega'])
            ->first();
    }

    public function countPendentesPorUnidades(array $unidadeIds): int
    {
        if (empty($unidadeIds)) {
            return 0;
        }

        return $this->query()
            ->whereIn('unidade_id', $unidadeIds)
            ->whereNull('confirmado_at')
            ->count();
    }

    public function pendentesPorUnidades(array $unidadeIds): Collection
    {
        if (empty($unidadeIds)) {
            return new Collection();
        }

        /** @var Collection<int, PlanoEntregaCiencia> */
        return $this->query()
            ->whereIn('unidade_id', $unidadeIds)
            ->whereNull('confirmado_at')
            ->with(['planoEntrega:id,numero,nome,unidade_id', 'audit'])
            ->orderByDesc('created_at')
            ->get();
    }

    public function indexadasPorAudit(string $planoEntregaId): array
    {
        /** @var array<int, PlanoEntregaCiencia> $indexadas */
        $indexadas = $this->query()
            ->where('plano_entrega_id', $planoEntregaId)
            ->with(['usuarioCiente:id,nome'])
            ->get()
            ->keyBy('audit_id')
            ->all();

        return $indexadas;
    }
}
