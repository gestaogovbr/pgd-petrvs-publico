<?php

namespace App\Observers;

use App\Exceptions\EnvioNaoAgendadoException;
use App\Models\PlanoEntregaEntrega;
use App\Services\API_PGD\PlanoEntregaEnvioService;
use Illuminate\Support\Facades\Log;

/**
 * Agenda a exportação (envio à API PGD) do Plano de Entregas quando uma Entrega é
 * criada, atualizada ou removida.
 *
 * Executa SEMPRE após o commit da transação ($afterCommit), garantindo que o envio
 * só seja agendado quando os dados já estiverem persistidos. Por esse motivo, as
 * responsabilidades síncronas de pré-persistência (ex.: geração do número) NÃO ficam
 * aqui — ver {@see PlanoEntregaEntregaObserver}.
 */
class PlanoEntregaEntregaExportObserver
{
    public $afterCommit = true;

    public function __construct()
    {
        if (app()->environment('testing')) {
            $this->afterCommit = false;
        }
    }

    public function created(PlanoEntregaEntrega $planoEntregaEntrega): void
    {
        $this->scheduleExport($planoEntregaEntrega);
    }

    public function updated(PlanoEntregaEntrega $planoEntregaEntrega): void
    {
        $this->scheduleExport($planoEntregaEntrega);
    }

    public function deleted(PlanoEntregaEntrega $planoEntregaEntrega): void
    {
        $this->scheduleExport($planoEntregaEntrega);
    }

    public function scheduleExport(PlanoEntregaEntrega $planoEntregaEntrega): void
    {
        if (!tenancy()->initialized) {
            Log::warning('Tentativa de agendar envio de plano de entrega sem tenant inicializado');
            return;
        }

        try {
            PlanoEntregaEnvioService::processar(tenant('id'), $planoEntregaEntrega->planoEntrega, 'PlanoEntregaEntrega');
        } catch (EnvioNaoAgendadoException $e) {
            Log::info("Envio do {$planoEntregaEntrega->planoEntrega->identificacaoEnvio()} não agendado: " . $e->getMessage());
        }
    }
}
