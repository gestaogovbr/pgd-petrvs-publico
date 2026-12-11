<?php

namespace App\Observers;

use App\Models\PlanoEntregaEntregaRegistroExecucao;
use App\Services\API_PGD\PlanoEntregaEnvioAgrupador;
use Illuminate\Support\Facades\Log;

/**
 * Agenda a exportação (envio à API PGD) do Plano de Entregas quando um Registro de
 * Execução é criado, atualizado ou removido. Agendamentos agrupados por PE
 * ({@see PlanoEntregaEnvioAgrupador}).
 */
class PlanoEntregaEntregaRegistroExecucaoObserver
{
    public $afterCommit = true;

    public function __construct()
    {
        if (app()->environment('testing')) {
            $this->afterCommit = false;
        }
    }

    public function created(PlanoEntregaEntregaRegistroExecucao $registro): void
    {
        $this->scheduleExport($registro);
    }

    public function updated(PlanoEntregaEntregaRegistroExecucao $registro): void
    {
        $this->scheduleExport($registro);
    }

    public function deleted(PlanoEntregaEntregaRegistroExecucao $registro): void
    {
        $this->scheduleExport($registro);
    }

    public function scheduleExport(PlanoEntregaEntregaRegistroExecucao $registro): void
    {
        if (!tenancy()->initialized) {
            Log::warning('Tentativa de agendar envio de plano de entrega sem tenant inicializado');
            return;
        }

        $entrega = $registro->planoEntregaEntrega;
        if ($entrega === null) {
            return;
        }

        PlanoEntregaEnvioAgrupador::agendar(
            (string) tenant('id'),
            (string) $entrega->plano_entrega_id,
            static fn () => $entrega->planoEntrega,
            'PlanoEntregaEntregaRegistroExecucao',
        );
    }
}
