<?php

declare(strict_types=1);

namespace App\Repository\Planejamento\Eloquent;

use App\Models\Planejamento;
use App\Repository\Eloquent\AbstractEloquentReadRepository;
use App\Repository\Planejamento\Contracts\PlanejamentoReadRepositoryContract;

/**
 * @extends AbstractEloquentReadRepository<Planejamento>
 */
class EloquentPlanejamentoReadRepository extends AbstractEloquentReadRepository implements PlanejamentoReadRepositoryContract
{
    public function __construct(Planejamento $model)
    {
        $this->model = $model;
    }

    public function listarTodos(): array
    {
        return $this->query()
            ->orderBy('nome')
            ->get(['id', 'nome'])
            ->map(static fn (Planejamento $p): array => ['id' => (string) $p->id, 'nome' => (string) $p->nome])
            ->all();
    }
}
