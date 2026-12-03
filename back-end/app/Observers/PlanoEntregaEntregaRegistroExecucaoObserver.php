<?php

namespace App\Observers;

use App\Models\PlanoEntregaEntregaRegistroExecucao;
use App\Services\API_PGD\PlanoEntregaEnvioService;
use App\Exceptions\EnvioNaoAgendadoException;
use Illuminate\Support\Facades\Log;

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
        Log::info('Agendamento de exportação para PlanoEntregaEntregaRegistroExecucao ID '.$registro->id);
        if (!tenancy()->initialized) {
            Log::warning('Tentativa de agendar envio de plano de entrega sem tenant inicializado');
            return;
        }

        try {
            PlanoEntregaEnvioService::processar(tenant('id'), $registro->planoEntregaEntrega->planoEntrega, 'PlanoEntregaEntregaRegistroExecucao');
        } catch (EnvioNaoAgendadoException $e) {
            Log::info("Envio do {$registro->planoEntregaEntrega->planoEntrega->identificacaoEnvio()} não agendado: " . $e->getMessage());
        }
    }
}
