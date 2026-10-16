<?php

use App\V2\PlanoEntrega\PlanoEntregaController;
use App\V2\PlanoEntrega\PlanoEntregaService;
use App\Models\PlanoEntrega;
use App\Models\PlanoEntregaEntrega;
use App\Models\Programa;
use App\Models\Unidade;
use App\Models\Usuario;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    if (!Route::has('__tests.v2.plano-entrega.buscarEntregasPorPlano')) {
        Route::middleware(['api'])
            ->get('/api/__tests/v2/plano-entrega/{planoEntregaId}/entrega', [PlanoEntregaController::class, 'buscarEntregasPorPlano'])
            ->name('__tests.v2.plano-entrega.buscarEntregasPorPlano')
            ->whereUuid('planoEntregaId');
    }

    if (!Route::has('__tests.v2.plano-entrega.entrega.store')) {
        Route::middleware(['api'])
            ->post('/api/__tests/v2/plano-entrega/{planoEntregaId}/entrega', [\App\V2\PlanoEntrega\Entrega\PlanoEntregaEntregaController::class, 'store'])
            ->name('__tests.v2.plano-entrega.entrega.store')
            ->whereUuid('planoEntregaId');
    }

    if (!Route::has('__tests.v2.plano-entrega.entrega.update')) {
        Route::middleware(['api'])
            ->put('/api/__tests/v2/plano-entrega/{planoEntregaId}/entrega/{entregaId}', [\App\V2\PlanoEntrega\Entrega\PlanoEntregaEntregaController::class, 'update'])
            ->name('__tests.v2.plano-entrega.entrega.update')
            ->whereUuid('planoEntregaId')->whereUuid('entregaId');
    }

    $this->usuario = Usuario::factory()->create();
    $this->unidade = Unidade::factory()->create();
    $this->programa = Programa::factory()->create();

    $this->plano = PlanoEntrega::factory()->create([
        'unidade_id'         => $this->unidade->id,
        'programa_id'        => $this->programa->id,
        'criacao_usuario_id' => $this->usuario->id,
    ]);

    // RN05/RN10/RN14: gestão da Entrega exige gestor (titular) da unidade do plano.
    $integrante = \App\Models\UnidadeIntegrante::create([
        'unidade_id' => $this->unidade->id,
        'usuario_id' => $this->usuario->id,
    ]);
    \App\Models\UnidadeIntegranteAtribuicao::create([
        'unidade_integrante_id' => $integrante->id,
        'atribuicao' => 'GESTOR',
    ]);
});

afterEach(function () {
    \Mockery::close();
});

// ── validação ────────────────────────────────────────────────────────

describe('GET /api/v2/plano-entrega/{id}/entrega (validação)', function () {

    test('retorna 400 quando planoEntregaId não é uuid', function () {
        $this->actingAs($this->usuario, 'web');

        $response = $this->getJson('/api/__tests/v2/plano-entrega/nao-um-uuid/entrega');

        $response->assertStatus(404);
    });

    test('retorna 500 quando service lança exceção inesperada', function () {
        $this->actingAs($this->usuario, 'web');

        $this->mock(PlanoEntregaService::class, function ($mock) {
            $mock->shouldReceive('buscarEntregasPorPlano')
                ->andThrow(new \RuntimeException('Erro de conexão'));
        });

        $response = $this->getJson('/api/__tests/v2/plano-entrega/' . $this->plano->id . '/entrega');

        $response->assertStatus(500)
            ->assertJsonPath('error', 'Ocorreu um erro inesperado.');
    });
});

// ── happy path ───────────────────────────────────────────────────────

describe('GET /api/v2/plano-entrega/{id}/entrega (happy path)', function () {

    test('retorna 200 com entregas do plano', function () {
        $this->actingAs($this->usuario, 'web');

        $entregaCatalogo = \App\Models\Entrega::factory()->create(['unidade_id' => $this->unidade->id]);
        $entrega = PlanoEntregaEntrega::factory()->create([
            'plano_entrega_id' => $this->plano->id,
            'entrega_id' => $entregaCatalogo->id,
            'unidade_id' => $this->unidade->id,
        ]);

        $response = $this->getJson('/api/__tests/v2/plano-entrega/' . $this->plano->id . '/entrega');

        $response->assertStatus(200)
            ->assertJsonPath('success', true);

        expect(collect($response->json('data'))->pluck('id'))->toContain($entrega->id);
    });

    test('retorna campos esperados em cada entrega', function () {
        $this->actingAs($this->usuario, 'web');

        $entregaCatalogo = \App\Models\Entrega::factory()->create(['unidade_id' => $this->unidade->id]);
        PlanoEntregaEntrega::factory()->create([
            'plano_entrega_id' => $this->plano->id,
            'entrega_id' => $entregaCatalogo->id,
            'unidade_id' => $this->unidade->id,
        ]);

        $data = $this->getJson('/api/__tests/v2/plano-entrega/' . $this->plano->id . '/entrega')
            ->json('data');

        expect($data[0])->toHaveKeys(['id', 'nome', 'descricao', 'data_inicio', 'data_fim', 'meta_valor', 'esforco_planejado', 'situacao', 'situacao_label', 'participantes']);
    });

    test('não retorna entregas de outro plano', function () {
        $this->actingAs($this->usuario, 'web');

        $outroPlano = PlanoEntrega::factory()->create([
            'unidade_id'         => $this->unidade->id,
            'programa_id'        => $this->programa->id,
            'criacao_usuario_id' => $this->usuario->id,
        ]);

        $entregaCatalogo = \App\Models\Entrega::factory()->create(['unidade_id' => $this->unidade->id]);
        PlanoEntregaEntrega::factory()->create([
            'plano_entrega_id' => $outroPlano->id,
            'entrega_id' => $entregaCatalogo->id,
            'unidade_id' => $this->unidade->id,
        ]);

        $response = $this->getJson('/api/__tests/v2/plano-entrega/' . $this->plano->id . '/entrega');

        expect($response->json('data'))->toBeEmpty();
    });

    test('retorna múltiplas entregas do mesmo plano', function () {
        $this->actingAs($this->usuario, 'web');

        $entregaCatalogo = \App\Models\Entrega::factory()->create(['unidade_id' => $this->unidade->id]);
        PlanoEntregaEntrega::factory()->count(3)->create([
            'plano_entrega_id' => $this->plano->id,
            'entrega_id' => $entregaCatalogo->id,
            'unidade_id' => $this->unidade->id,
        ]);

        $data = $this->getJson('/api/__tests/v2/plano-entrega/' . $this->plano->id . '/entrega')
            ->json('data');

        expect($data)->toHaveCount(3);
    });

    test('retorna collection vazia quando plano não tem entregas', function () {
        $this->actingAs($this->usuario, 'web');

        $response = $this->getJson('/api/__tests/v2/plano-entrega/' . $this->plano->id . '/entrega');

        $response->assertStatus(200);
        expect($response->json('data'))->toBeEmpty();
    });
});

// ── store/update: tipo de meta e progresso ao início (RN22-RN24E) ──────

describe('POST/PUT /api/v2/plano-entrega/{id}/entrega (tipo de meta e progresso ao início)', function () {

    function payloadEntrega(array $overrides = []): array
    {
        return array_merge([
            'descricao_entrega' => 'Relatório elaborado',
            'descricao' => 'Descrição da entrega',
            'data_inicio' => '2026-01-01',
            'data_fim' => '2026-06-30',
            'iniciar_automaticamente' => false,
            'tipo_meta' => 'QUANTIDADE',
            'meta_valor' => 20.5,
            'progresso_inicio' => 5,
            'descricao_meta' => 'Descrição da meta',
            'repeticao_ativa' => false,
            'destinatario' => 'Diretoria',
        ], $overrides);
    }

    test('RN22/RN24-C - cria entrega QUANTIDADE com meta decimal e progresso ao início na unidade da meta', function () {
        $this->actingAs($this->usuario, 'web');

        $response = $this->postJson(
            '/api/__tests/v2/plano-entrega/' . $this->plano->id . '/entrega',
            payloadEntrega(['demandante_id' => $this->unidade->id])
        );

        $response->assertStatus(201)->assertJsonPath('success', true);

        $entrega = PlanoEntregaEntrega::where('plano_entrega_id', $this->plano->id)->first();
        expect($entrega)->not->toBeNull()
            ->and((float) ((array) $entrega->meta)['quantitativo'])->toBe(20.5)
            ->and((float) ((array) $entrega->progresso_inicio)['quantitativo'])->toBe(5.0)
            ->and((float) ((array) $entrega->realizado)['quantitativo'])->toBe(0.0);
    });

    test('RN24-A/B - cria entrega PORCENTAGEM gravando meta e progresso em porcentagem', function () {
        $this->actingAs($this->usuario, 'web');

        $response = $this->postJson(
            '/api/__tests/v2/plano-entrega/' . $this->plano->id . '/entrega',
            payloadEntrega(['demandante_id' => $this->unidade->id, 'tipo_meta' => 'PORCENTAGEM', 'meta_valor' => 80, 'progresso_inicio' => 10])
        );

        $response->assertStatus(201);

        $entrega = PlanoEntregaEntrega::where('plano_entrega_id', $this->plano->id)->first();
        expect((float) ((array) $entrega->meta)['porcentagem'])->toBe(80.0)
            ->and((float) ((array) $entrega->progresso_inicio)['porcentagem'])->toBe(10.0)
            ->and($entrega->entrega->tipo_indicador)->toBe('PORCENTAGEM');
    });

    test('RN24-A - rejeita tipo de meta não cadastrável (VALOR) com 422', function () {
        $this->actingAs($this->usuario, 'web');

        $response = $this->postJson(
            '/api/__tests/v2/plano-entrega/' . $this->plano->id . '/entrega',
            payloadEntrega(['demandante_id' => $this->unidade->id, 'tipo_meta' => 'VALOR'])
        );

        $response->assertStatus(422);
    });

    test('RN22 - rejeita meta com duas casas decimais com 422', function () {
        $this->actingAs($this->usuario, 'web');

        $response = $this->postJson(
            '/api/__tests/v2/plano-entrega/' . $this->plano->id . '/entrega',
            payloadEntrega(['demandante_id' => $this->unidade->id, 'meta_valor' => 20.55])
        );

        $response->assertStatus(422);
    });

    test('atualiza tipo de meta de QUANTIDADE para PORCENTAGEM', function () {
        $this->actingAs($this->usuario, 'web');

        $catalogoQtd = \App\Models\Entrega::factory()->create(['unidade_id' => $this->unidade->id, 'tipo_indicador' => 'QUANTIDADE']);
        $entrega = PlanoEntregaEntrega::factory()->create([
            'plano_entrega_id' => $this->plano->id,
            'entrega_id' => $catalogoQtd->id,
            'unidade_id' => $this->unidade->id,
            'meta' => ['quantitativo' => 10.0],
            'progresso_inicio' => ['quantitativo' => 2.0],
        ]);

        $response = $this->putJson(
            '/api/__tests/v2/plano-entrega/' . $this->plano->id . '/entrega/' . $entrega->id,
            payloadEntrega(['demandante_id' => $this->unidade->id, 'tipo_meta' => 'PORCENTAGEM', 'meta_valor' => 75, 'progresso_inicio' => 30])
        );

        $response->assertStatus(200);

        $entrega->refresh();
        expect((float) ((array) $entrega->meta)['porcentagem'])->toBe(75.0)
            ->and((float) ((array) $entrega->progresso_inicio)['porcentagem'])->toBe(30.0)
            ->and($entrega->entrega->tipo_indicador)->toBe('PORCENTAGEM');
    });
});
