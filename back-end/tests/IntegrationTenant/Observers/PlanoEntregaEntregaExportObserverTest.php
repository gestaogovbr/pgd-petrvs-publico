<?php

declare(strict_types=1);

use App\Enums\StatusEnum;
use App\Jobs\Envio\ExportarPlanoEntregaJob;
use App\Models\Entrega;
use App\Models\PlanoEntrega;
use App\Models\PlanoEntregaEntrega;
use App\Models\Unidade;
use App\Services\API_PGD\PlanoEntregaEnvioAgrupador;
use Illuminate\Support\Facades\Bus;

describe('PlanoEntregaEntregaExportObserver — agendamento de envio', function () {
    beforeEach(function () {
        Bus::fake();
        $this->unidade = Unidade::factory()->create();
        $this->catalogo = Entrega::factory()->create(['unidade_id' => $this->unidade->id]);
    });

    test('agenda envio ao criar entrega de plano em status de envio', function () {
        $plano = PlanoEntrega::factory()->create([
            'unidade_id' => $this->unidade->id,
            'status' => StatusEnum::ATIVO->value,
        ]);

        PlanoEntregaEntrega::factory()->forPlanoEntrega($plano)->create([
            'entrega_id' => $this->catalogo->id,
        ]);

        Bus::assertDispatched(ExportarPlanoEntregaJob::class);
    });

    test('não agenda envio ao criar entrega de plano em status que não permite envio', function () {
        $plano = PlanoEntrega::factory()->create([
            'unidade_id' => $this->unidade->id,
            'status' => StatusEnum::INCLUIDO->value,
        ]);

        PlanoEntregaEntrega::factory()->forPlanoEntrega($plano)->create([
            'entrega_id' => $this->catalogo->id,
        ]);

        Bus::assertNotDispatched(ExportarPlanoEntregaJob::class);
    });

    test('agenda envio ao atualizar entrega de plano em status de envio', function () {
        $plano = PlanoEntrega::factory()->create([
            'unidade_id' => $this->unidade->id,
            'status' => StatusEnum::ATIVO->value,
        ]);

        $entrega = PlanoEntregaEntrega::factory()->forPlanoEntrega($plano)->create([
            'entrega_id' => $this->catalogo->id,
        ]);

        // Simula o início do processamento do job da criação (libera a marca de pendência).
        PlanoEntregaEnvioAgrupador::liberar((string) tenant('id'), $plano->id);
        Bus::fake();

        $entrega->descricao = 'Alterada';
        $entrega->save();

        Bus::assertDispatched(ExportarPlanoEntregaJob::class);
    });

    test('agrupa gravações de várias entregas do mesmo PE em um único envio pendente', function () {
        $plano = PlanoEntrega::factory()->create([
            'unidade_id' => $this->unidade->id,
            'status' => StatusEnum::ATIVO->value,
        ]);
        Bus::fake();

        $entregas = PlanoEntregaEntrega::factory()->count(3)->forPlanoEntrega($plano)->create([
            'entrega_id' => $this->catalogo->id,
        ]);
        $entregas->first()->update(['descricao' => 'Alterada']);

        Bus::assertDispatchedTimes(ExportarPlanoEntregaJob::class, 1);
    });

    test('volta a agendar após o job pendente iniciar o processamento', function () {
        $plano = PlanoEntrega::factory()->create([
            'unidade_id' => $this->unidade->id,
            'status' => StatusEnum::ATIVO->value,
        ]);
        Bus::fake();

        $entrega = PlanoEntregaEntrega::factory()->forPlanoEntrega($plano)->create([
            'entrega_id' => $this->catalogo->id,
        ]);
        PlanoEntregaEnvioAgrupador::liberar((string) tenant('id'), $plano->id);
        $entrega->update(['descricao' => 'Alterada']);

        Bus::assertDispatchedTimes(ExportarPlanoEntregaJob::class, 2);
    });

    test('PE fora de status de envio não deixa marca de pendência', function () {
        $plano = PlanoEntrega::factory()->create([
            'unidade_id' => $this->unidade->id,
            'status' => StatusEnum::INCLUIDO->value,
        ]);
        $entrega = PlanoEntregaEntrega::factory()->forPlanoEntrega($plano)->create([
            'entrega_id' => $this->catalogo->id,
        ]);

        $plano->status = StatusEnum::ATIVO->value;
        $plano->saveQuietly();
        Bus::fake();

        $entrega->refresh()->update(['descricao' => 'Alterada']);

        Bus::assertDispatchedTimes(ExportarPlanoEntregaJob::class, 1);
    });
});
