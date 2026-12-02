<?php

declare(strict_types=1);

namespace App\Repository\Planejamento\Eloquent;

use App\Models\Planejamento;
use App\Repository\Eloquent\AbstractEloquentReadRepository;
use App\Repository\Planejamento\Contracts\PlanejamentoReadRepositoryContract;
use Carbon\CarbonPeriod;

/**
 * @extends AbstractEloquentReadRepository<Planejamento>
 */
class EloquentPlanejamentoReadRepository extends AbstractEloquentReadRepository implements PlanejamentoReadRepositoryContract
{
    public function __construct(Planejamento $model)
    {
        $this->model = $model;
    }

    public function listarTodos(?CarbonPeriod $periodo = null): array
    {
        // RN24: com o período da Entrega informado, apenas Planejamentos com pelo
        // menos 1 dia em comum (data_inicio <= fim do período E data_fim >= início).
        $dataFim = $periodo?->getEndDate();
        $dataInicio = $periodo?->getStartDate();

        return $this->query()
            ->when(
                $dataFim !== null,
                static fn ($q) => $q->where('data_inicio', '<=', $dataFim),
            )
            ->when(
                $dataInicio !== null,
                static fn ($q) => $q->where('data_fim', '>=', $dataInicio),
            )
            ->orderBy('nome')
            ->get(['id', 'nome'])
            ->map(static fn (Planejamento $p): array => ['id' => (string) $p->id, 'nome' => (string) $p->nome])
            ->all();
    }
}
