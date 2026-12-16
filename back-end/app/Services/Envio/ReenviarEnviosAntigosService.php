<?php

declare(strict_types=1);

namespace App\Services\Envio;

use App\Exceptions\EnvioNaoAgendadoException;
use App\Repository\PlanoEntregaRepository;
use App\Repository\PlanoTrabalhoRepository;
use App\Repository\UsuarioRepository;
use App\Services\API_PGD\PlanoEntregaEnvioService;
use App\Services\API_PGD\PlanoTrabalhoEnvioService;
use App\Services\API_PGD\UsuarioEnvioService;
use App\Services\TenantService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

class ReenviarEnviosAntigosService
{
    public const CHUNK_SIZE = 100;

    public const HORAS_SEM_SUCESSO = 24;

    private const ORIGEM_LOG = 'ReenviarEnviosAntigosJob';

    public function __construct(
        private readonly PlanoTrabalhoRepository $planoTrabalhoRepository,
        private readonly PlanoEntregaRepository $planoEntregaRepository,
        private readonly UsuarioRepository $usuarioRepository,
        private readonly TenantService $tenantService,
    ) {
    }

    public function executar(int|string $tenantId): void
    {
        $this->tenantService->runInTenant($tenantId, function () use ($tenantId): void {
            $this->executarNoTenant($tenantId);
        });
    }

    public function executarNoTenant(int|string $tenantId): void
    {
        $antesDe = Carbon::now()->subHours(self::HORAS_SEM_SUCESSO);

        Log::info("Iniciando reenvio de envios sem sucesso há mais de ".self::HORAS_SEM_SUCESSO."h para tenant {$tenantId}", [
            'antes_de' => $antesDe->toDateTimeString(),
        ]);

        $qtdeParticipantes = $this->reenviarParticipantes($tenantId, $antesDe);
        $qtdePlanosEntrega = $this->reenviarPlanosEntrega($tenantId, $antesDe);
        $qtdePlanosTrabalho = $this->reenviarPlanosTrabalho($tenantId, $antesDe);

        Log::info("Reenvio de envios antigos finalizado para tenant {$tenantId}", [
            'participantes' => $qtdeParticipantes,
            'planos_entrega' => $qtdePlanosEntrega,
            'planos_trabalho' => $qtdePlanosTrabalho,
        ]);
    }

    private function reenviarParticipantes(int|string $tenantId, Carbon $antesDe): int
    {
        $qtde = 0;

        $this->usuarioRepository->chunkEnviosSemSucessoHaMaisDe(
            $antesDe,
            self::CHUNK_SIZE,
            function ($usuarios) use (&$qtde, $tenantId): void {
                foreach ($usuarios as $usuario) {
                    $qtde++;

                    $model = $this->usuarioRepository->findById((string) $usuario->id);
                    if ($model === null) {
                        continue;
                    }

                    UsuarioEnvioService::processar($tenantId, $model, self::ORIGEM_LOG);
                }
            }
        );

        return $qtde;
    }

    private function reenviarPlanosEntrega(int|string $tenantId, Carbon $antesDe): int
    {
        $qtde = 0;

        $this->planoEntregaRepository->chunkEnviosSemSucessoHaMaisDe(
            $antesDe,
            self::CHUNK_SIZE,
            function ($planosEntrega) use (&$qtde, $tenantId): void {
                foreach ($planosEntrega as $planoEntrega) {
                    $qtde++;

                    $model = $this->planoEntregaRepository->findById((string) $planoEntrega->id);
                    if ($model === null) {
                        continue;
                    }

                    try {
                        PlanoEntregaEnvioService::processar($tenantId, $model, self::ORIGEM_LOG);
                    } catch (EnvioNaoAgendadoException $e) {
                        Log::error("Erro ao reagendar via Job o {$model->identificacaoEnvio()}: {$e->getMessage()}");
                    }
                }
            }
        );

        return $qtde;
    }

    private function reenviarPlanosTrabalho(int|string $tenantId, Carbon $antesDe): int
    {
        $qtde = 0;

        $this->planoTrabalhoRepository->chunkEnviosSemSucessoHaMaisDe(
            $antesDe,
            self::CHUNK_SIZE,
            function ($planosTrabalho) use (&$qtde, $tenantId): void {
                foreach ($planosTrabalho as $planoTrabalho) {
                    $qtde++;

                    $model = $this->planoTrabalhoRepository->findById((string) $planoTrabalho->id);
                    if ($model === null) {
                        continue;
                    }

                    try {
                        PlanoTrabalhoEnvioService::processar($tenantId, $model, self::ORIGEM_LOG);
                    } catch (EnvioNaoAgendadoException $e) {
                        Log::error("Erro ao reagendar via Job o {$model->identificacaoEnvio()}: {$e->getMessage()}");
                    }
                }
            }
        );

        return $qtde;
    }
}
