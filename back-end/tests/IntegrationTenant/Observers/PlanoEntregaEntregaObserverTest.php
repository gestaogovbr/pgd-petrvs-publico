<?php

declare(strict_types=1);

use App\Models\Entrega;
use App\Models\PlanoEntrega;
use App\Models\PlanoEntregaEntrega;
use App\Models\Unidade;
use App\Repository\PlanoEntregaEntregaRepository;
use Illuminate\Support\Facades\DB;

describe('PlanoEntregaEntregaObserver — geração do número', function () {
    beforeEach(function () {
        $this->unidade = Unidade::factory()->create();
        $this->plano = PlanoEntrega::factory()->create(['unidade_id' => $this->unidade->id]);
        $this->catalogo = Entrega::factory()->create(['unidade_id' => $this->unidade->id]);
    });

    test('atribui numero sequencial maior que zero ao criar entrega', function () {
        $entrega = PlanoEntregaEntrega::factory()->forPlanoEntrega($this->plano)->create([
            'entrega_id' => $this->catalogo->id,
        ]);

        expect($entrega->numero)->toBeGreaterThan(0);
    });

    test('numeros são sequenciais entre criações consecutivas', function () {
        $primeira = PlanoEntregaEntrega::factory()->forPlanoEntrega($this->plano)->create([
            'entrega_id' => $this->catalogo->id,
        ]);
        $segunda = PlanoEntregaEntrega::factory()->forPlanoEntrega($this->plano)->create([
            'entrega_id' => $this->catalogo->id,
        ]);

        expect($segunda->numero)->toBe($primeira->numero + 1);
    });

    /**
     * Regressão do bug #0: a geração do número roda no evento `creating`, que precisa
     * ocorrer ANTES do INSERT e DENTRO da transação. Quando a geração estava num observer
     * com $afterCommit, o `creating` era adiado para depois do commit e o INSERT gravava
     * o default 0. Este teste garante que criar dentro de uma transação continua gerando
     * o número corretamente (persistido, não o default do banco).
     */
    test('persiste numero diferente de zero ao criar dentro de uma transação', function () {
        $entrega = DB::transaction(function () {
            return PlanoEntregaEntrega::factory()->forPlanoEntrega($this->plano)->create([
                'entrega_id' => $this->catalogo->id,
            ]);
        });

        $persistido = DB::table('planos_entregas_entregas')->where('id', $entrega->id)->value('numero');

        expect($persistido)->not->toBe(0)
            ->and((int) $persistido)->toBeGreaterThan(0);
    });

    test('não sobrescreve um numero já atribuído explicitamente', function () {
        $entrega = PlanoEntregaEntrega::factory()->forPlanoEntrega($this->plano)->make([
            'entrega_id' => $this->catalogo->id,
        ]);
        $entrega->numero = 777;
        $entrega->save();

        expect($entrega->numero)->toBe(777);
    });

    test('proximoNumero do repository avança o contador da sequência', function () {
        $repo = app(PlanoEntregaEntregaRepository::class);

        $primeiro = $repo->proximoNumero();
        $segundo = $repo->proximoNumero();

        expect($segundo)->toBe($primeiro + 1);
    });
});
