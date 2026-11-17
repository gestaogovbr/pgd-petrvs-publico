<?php

declare(strict_types=1);

namespace App\Repository\Eloquent;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

trait EnvioSemSucessoAntigoQuery
{
    /**
     * Pendente de sucesso na API e com última tentativa/agendamento anterior a $antesDe.
     *
     * @param  Builder<\Illuminate\Database\Eloquent\Model>|QueryBuilder  $query
     */
    protected function aplicarFiltroEnvioSemSucessoHaMaisDe(Builder|QueryBuilder $query, Carbon $antesDe): void
    {
        $query->where(function ($pendente) {
            $pendente->whereNull('data_envio_api_pgd')
                ->orWhereColumn('updated_at', '>', 'data_envio_api_pgd');
        })->where(function ($antigo) use ($antesDe) {
            $antigo->where('data_tentativa_envio', '<=', $antesDe)
                ->orWhere(function ($somenteAgendado) use ($antesDe) {
                    $somenteAgendado->whereNull('data_tentativa_envio')
                        ->whereNotNull('data_agendamento_envio')
                        ->where('data_agendamento_envio', '<=', $antesDe);
                });
        });
    }
}
