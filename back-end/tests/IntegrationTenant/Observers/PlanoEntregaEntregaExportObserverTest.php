<?php

declare(strict_types=1);

use App\Enums\StatusEnum;
use App\Jobs\Envio\ExportarPlanoEntregaJob;
use App\Models\Entrega;
use App\Models\PlanoEntrega;
use App\Models\PlanoEntregaEntrega;
use App\Models\Unidade;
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

        Bus::fake();

        $entrega->descricao = 'Alterada';
        $entrega->save();

        Bus::assertDispatched(ExportarPlanoEntregaJob::class);
    });
});
