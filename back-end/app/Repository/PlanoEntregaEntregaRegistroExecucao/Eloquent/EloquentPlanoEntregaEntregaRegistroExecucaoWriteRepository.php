<?php

declare(strict_types=1);

namespace App\Repository\PlanoEntregaEntregaRegistroExecucao\Eloquent;

use App\Models\PlanoEntregaEntregaRegistroExecucao;
use App\Repository\Eloquent\AbstractEloquentWriteRepository;
use App\Repository\PlanoEntregaEntregaRegistroExecucao\Contracts\PlanoEntregaEntregaRegistroExecucaoWriteRepositoryContract;
use App\V2\PlanoEntrega\Entrega\RegistroExecucao\Dominio\RegraValorRegistroExecucao;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * @extends AbstractEloquentWriteRepository<PlanoEntregaEntregaRegistroExecucao>
 */
class EloquentPlanoEntregaEntregaRegistroExecucaoWriteRepository extends AbstractEloquentWriteRepository implements PlanoEntregaEntregaRegistroExecucaoWriteRepositoryContract
{
    public function __construct(PlanoEntregaEntregaRegistroExecucao $model)
    {
        $this->model = $model;
    }

    /**
     * Uma única query para a cadeia recalculada; o timestamp é mantido manualmente
     * porque o query builder não toca os eventos Eloquent nem as colunas de data.
     *
     * @param array<string, string> $acumulados id => acumulado
     */
    public function updateAcumuladosEmLote(array $acumulados): void
    {
        if ($acumulados === []) {
            return;
        }

        $chave = $this->model->getQualifiedKeyName();

        $this->model->newQuery()
            ->whereKey(array_keys($acumulados))
            ->update([
                'acumulado' => DB::raw('CASE ' . $chave . ' ' . collect($acumulados)
                    ->map(fn (string $acumulado, string $id): string => sprintf(
                        "WHEN '%s' THEN %s",
                        $id,
                        number_format((float) $acumulado, RegraValorRegistroExecucao::CASAS_DECIMAIS, '.', ''),
                    ))
                    ->implode(' ')
                    . ' END'),
                'updated_at' => Carbon::now(),
            ]);
    }
}
