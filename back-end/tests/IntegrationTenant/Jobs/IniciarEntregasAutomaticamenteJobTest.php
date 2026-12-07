<?php

namespace Tests\IntegrationTenant\Jobs;

use App\Enums\EntregaSituacao;
use App\Enums\PlanoEntregaStatus;
use App\Jobs\IniciarEntregasAutomaticamenteJob;
use App\Models\PlanoEntrega;
use App\Models\PlanoEntregaEntrega;
use Illuminate\Support\Facades\Bus;

/**
 * RN19/RN37: o job de início automático transiciona (Incluída → Em andamento) as
 * Entregas elegíveis — toggle habilitado, data prevista de início alcançada e Plano
 * de Entregas Em execução — definindo o início efetivo, sem registrar histórico.
 */
describe('IniciarEntregasAutomaticamenteJob', function () {

    beforeEach(function () {
        Bus::fake();
    });

    test('inicia apenas as entregas elegíveis e define iniciada_em', function () {
        $plano = PlanoEntrega::factory()->create([
            'status' => PlanoEntregaStatus::ATIVO->value,
            'data_inicio' => now()->subMonths(2),
            'data_fim' => now()->addMonths(2),
        ]);

        // Elegível: toggle on, Incluída, data prevista passada.
        $elegivel = PlanoEntregaEntrega::factory()->forPlanoEntrega($plano)->create([
            'iniciar_automaticamente' => true,
            'situacao' => EntregaSituacao::INCLUIDA->value,
            'data_inicio' => now()->subDay(),
            'meta' => ['quantitativo' => 10],
        ]);

        // Não elegível: data prevista futura.
        $dataFutura = PlanoEntregaEntrega::factory()->forPlanoEntrega($plano)->create([
            'iniciar_automaticamente' => true,
            'situacao' => EntregaSituacao::INCLUIDA->value,
            'data_inicio' => now()->addDays(10),
        ]);

        // Não elegível: toggle desabilitado.
        $semToggle = PlanoEntregaEntrega::factory()->forPlanoEntrega($plano)->create([
            'iniciar_automaticamente' => false,
            'situacao' => EntregaSituacao::INCLUIDA->value,
            'data_inicio' => now()->subDay(),
        ]);

        (new IniciarEntregasAutomaticamenteJob())->processarTenant((string) tenant('id'), now()->toDateString());

        $elegivel->refresh();
        expect($elegivel->situacao)->toBe(EntregaSituacao::EM_ANDAMENTO)
            ->and($elegivel->iniciada_em)->not->toBeNull();

        $dataFutura->refresh();
        expect($dataFutura->situacao)->toBe(EntregaSituacao::INCLUIDA)
            ->and($dataFutura->iniciada_em)->toBeNull();

        $semToggle->refresh();
        expect($semToggle->situacao)->toBe(EntregaSituacao::INCLUIDA)
            ->and($semToggle->iniciada_em)->toBeNull();

        // Opção 2: início agendado não registra histórico de situação.
        $this->assertDatabaseMissing('status_justificativas', [
            'plano_entrega_entrega_id' => $elegivel->id,
            'codigo' => EntregaSituacao::EM_ANDAMENTO->value,
        ]);
    });

    test('não inicia entregas de plano fora de execução', function () {
        $plano = PlanoEntrega::factory()->create([
            'status' => PlanoEntregaStatus::INCLUIDO->value,
            'data_inicio' => now()->subMonths(2),
            'data_fim' => now()->addMonths(2),
        ]);

        $entrega = PlanoEntregaEntrega::factory()->forPlanoEntrega($plano)->create([
            'iniciar_automaticamente' => true,
            'situacao' => EntregaSituacao::INCLUIDA->value,
            'data_inicio' => now()->subDay(),
        ]);

        (new IniciarEntregasAutomaticamenteJob())->processarTenant((string) tenant('id'), now()->toDateString());

        $entrega->refresh();
        expect($entrega->situacao)->toBe(EntregaSituacao::INCLUIDA)
            ->and($entrega->iniciada_em)->toBeNull();
    });
});
