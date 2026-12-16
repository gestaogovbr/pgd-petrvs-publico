<?php

declare(strict_types=1);

namespace App\Jobs\Envio;

use App\Jobs\Contratos\ContratoJobSchedule;
use App\Services\Envio\ReenviarEnviosAntigosService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ReenviarEnviosAntigosJob implements ShouldQueue, ContratoJobSchedule
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 60 * 60;

    public int $tries = 1;

    public function __construct(private readonly ?string $tenantId = null)
    {
    }

    public static function getDescricao(): string
    {
        return 'Reenviar envios sem sucesso há mais de 24 horas';
    }

    public function handle(ReenviarEnviosAntigosService $service): void
    {
        if ($this->tenantId === null) {
            return;
        }

        $service->executar($this->tenantId);
    }
}
