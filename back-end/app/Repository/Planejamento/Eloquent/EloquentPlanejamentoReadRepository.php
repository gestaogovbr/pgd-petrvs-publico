<?php

declare(strict_types=1);

namespace App\Repository\Planejamento\Eloquent;

use App\Models\Planejamento;
use App\Repository\Eloquent\AbstractEloquentReadRepository;
use App\Repository\Planejamento\Contracts\PlanejamentoReadRepositoryContract;
use App\V2\PlanoEntrega\Entrega\Vinculo\DTOs\PeriodoEntregaQueryDTO;

/**
 * @extends AbstractEloquentReadRepository<Planejamento>
 */
class EloquentPlanejamentoReadRepository extends AbstractEloquentReadRepository implements PlanejamentoReadRepositoryContract
{
    public function __construct(Planejamento $model)
    {
        $this->model = $model;
    }

    public function listarTodos(PeriodoEntregaQueryDTO $periodo): array
    {
        // RN24: com o período da Entrega informado, apenas Planejamentos com pelo
        // menos 1 dia em comum (data_inicio <= fim da entrega E data_fim >= início).
        return $this->query()
            ->when(
                $periodo->dataFim !== null,
                static fn ($q) => $q->where('data_inicio', '<=', $periodo->dataFim),
            )
            ->when(
                $periodo->dataInicio !== null,
                static fn ($q) => $q->where('data_fim', '>=', $periodo->dataInicio),
            )
            ->orderBy('nome')
            ->get(['id', 'nome'])
            ->map(static fn (Planejamento $p): array => ['id' => (string) $p->id, 'nome' => (string) $p->nome])
            ->all();
    }
}
