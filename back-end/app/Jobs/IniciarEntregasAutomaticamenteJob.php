<?php

namespace App\Jobs;

use App\Models\Tenant;
use App\Repository\PlanoEntregaEntregaRepository;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * RN19/RN37: inicia automaticamente as Entregas do Plano de Entregas cujo toggle
 * Iniciar Automaticamente está habilitado e cuja data prevista de início já foi
 * alcançada, para todos os tenants. Executa diariamente (ver Console\Kernel).
 *
 * A transição é feita pelo repositório sem registrar histórico de situação
 * (status_justificativas exige usuario_id, inexistente no contexto agendado),
 * definindo também o início efetivo (iniciada_em).
 */
class IniciarEntregasAutomaticamenteJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function handle(): void
    {
        $dataRef = now()->toDateString();

        $tenants = Tenant::all();

        foreach ($tenants as $tenant) {
            /** @var Tenant $tenant */
            tenancy()->initialize($tenant);

            $this->processarTenant((string) $tenant->id, $dataRef);
        }
    }

    /**
     * Inicia as entregas elegíveis do tenant corrente (já inicializado). Exposto para
     * permitir teste direto sobre o tenant ativo, sem depender do loop global.
     */
    public function processarTenant(string $tenantId, string $dataRef): void
    {
        /** @var PlanoEntregaEntregaRepository $repository */
        $repository = app(PlanoEntregaEntregaRepository::class);

        DB::transaction(function () use ($repository, $tenantId, $dataRef) {
            $entregas = $repository->findElegiveisInicioAutomatico($dataRef);

            foreach ($entregas as $entrega) {
                $repository->iniciarPeloSistema($entrega);
            }

            Log::info("Tenant {$tenantId}: Entregas iniciadas automaticamente: {$entregas->count()}");
        });
    }
}
