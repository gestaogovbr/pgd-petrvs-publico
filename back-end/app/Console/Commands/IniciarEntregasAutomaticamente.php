<?php

namespace App\Console\Commands;

use App\Jobs\IniciarEntregasAutomaticamenteJob;
use Illuminate\Console\Command;

class IniciarEntregasAutomaticamente extends Command
{
    protected $signature = 'entregas:iniciar-automaticamente';

    protected $description = 'Inicia automaticamente as Entregas do Plano de Entregas cuja data prevista de início foi alcançada (RN19/RN37)';

    public function handle(): void
    {
        IniciarEntregasAutomaticamenteJob::dispatch();
        $this->info('Job de início automático de entregas despachado para todos os tenants');
    }
}
