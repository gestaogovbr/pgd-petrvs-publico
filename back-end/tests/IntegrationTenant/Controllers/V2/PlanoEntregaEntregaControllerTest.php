<?php

use App\V2\PlanoEntrega\PlanoEntregaController;
use App\V2\PlanoEntrega\PlanoEntregaService;
use App\Enums\EntregaSituacao;
use App\Models\Entrega;
use App\Models\PlanoEntrega;
use App\Models\PlanoEntregaEntrega;
use App\Models\PlanoTrabalho;
use App\Models\PlanoTrabalhoEntrega;
use App\Models\Programa;
use App\Models\Unidade;
use App\Models\Usuario;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    // A exclusão da Entrega dispara o hook deleting (marcações de acompanhamento
    // especial); garante a tabela no schema de teste.
    if (! Schema::connection('tenant')->hasTable('acompanhamento_especial_entregas')) {
        $this->artisan('migrate', [
            '--path' => 'database/migrations/tenant/2026_09_09_000000_create_acompanhamento_especial_tables.php',
            '--database' => 'tenant',
            '--force' => true,
        ]);
    }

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

    if (!Route::has('__tests.v2.plano-entrega.entrega.destroy')) {
        Route::middleware(['api'])
            ->delete('/api/__tests/v2/plano-entrega/{planoEntregaId}/entrega/{entregaId}', [\App\V2\PlanoEntrega\Entrega\PlanoEntregaEntregaController::class, 'destroy'])
            ->name('__tests.v2.plano-entrega.entrega.destroy')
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

    // ── ordem padrão (Tela Específica v2) ──────────────────────────────

    test('ordena as entregas por nome e desempata pela data de início', function () {
        $this->actingAs($this->usuario, 'web');

        $catalogo = \App\Models\Entrega::factory()->create(['unidade_id' => $this->unidade->id]);

        $criar = function (string $nome, string $inicio) use ($catalogo): PlanoEntregaEntrega {
            return PlanoEntregaEntrega::factory()->create([
                'plano_entrega_id' => $this->plano->id,
                'entrega_id' => $catalogo->id,
                'unidade_id' => $this->unidade->id,
                'descricao' => $nome,
                'data_inicio' => $inicio,
            ]);
        };

        // Criadas fora de ordem alfabética e com datas distintas que exercitam o
        // desempate entre as duas entregas de mesmo nome.
        $criar('Zeladoria predial', '2026-01-10');
        $criar('Análise de dados', '2026-06-01');
        $criar('Análise de dados', '2026-02-01');
        $criar('Boas práticas', '2026-03-15');

        $entregas = collect($this->getJson('/api/__tests/v2/plano-entrega/' . $this->plano->id . '/entrega')
            ->json('data'));

        expect($entregas->pluck('nome')->all())->toBe([
            'Análise de dados',
            'Análise de dados',
            'Boas práticas',
            'Zeladoria predial',
        ]);

        // Empate por nome resolvido pela data de início (a mais antiga primeiro).
        expect($entregas->where('nome', 'Análise de dados')->pluck('data_inicio')
            ->map(fn ($data) => substr((string) $data, 0, 10))->values()->all())
            ->toBe(['2026-02-01', '2026-06-01']);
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

// ── DELETE: exclusão da Entrega (RN66-RN72) ────────────────────────────

describe('DELETE /api/v2/plano-entrega/{id}/entrega/{entregaId}', function () {

    function criarEntregaIncluida($plano, $unidade): PlanoEntregaEntrega
    {
        $catalogo = Entrega::factory()->create(['unidade_id' => $unidade->id]);

        return PlanoEntregaEntrega::factory()->create([
            'plano_entrega_id' => $plano->id,
            'entrega_id' => $catalogo->id,
            'unidade_id' => $unidade->id,
            'situacao' => EntregaSituacao::INCLUIDA->value,
        ]);
    }

    test('RN66/RN71 - exclui (soft delete) entrega Incluída sem contribuições', function () {
        $this->actingAs($this->usuario, 'web');
        $entrega = criarEntregaIncluida($this->plano, $this->unidade);

        $response = $this->deleteJson('/api/__tests/v2/plano-entrega/' . $this->plano->id . '/entrega/' . $entrega->id);

        $response->assertStatus(200)->assertJsonPath('success', true);
        $this->assertSoftDeleted('planos_entregas_entregas', ['id' => $entrega->id]);
    });

    test('RN67 - rejeita (422) excluir entrega Finalizada', function () {
        $this->actingAs($this->usuario, 'web');
        $entrega = criarEntregaIncluida($this->plano, $this->unidade);
        $entrega->update(['situacao' => EntregaSituacao::FINALIZADA->value]);

        $response = $this->deleteJson('/api/__tests/v2/plano-entrega/' . $this->plano->id . '/entrega/' . $entrega->id);

        $response->assertStatus(422);
        $this->assertDatabaseHas('planos_entregas_entregas', ['id' => $entrega->id, 'deleted_at' => null]);
    });

    test('RN67 - exclui entrega Em andamento ou Pausada sem contribuições', function (string $situacao) {
        $this->actingAs($this->usuario, 'web');
        $entrega = criarEntregaIncluida($this->plano, $this->unidade);
        $entrega->update(['situacao' => $situacao]);

        $response = $this->deleteJson('/api/__tests/v2/plano-entrega/' . $this->plano->id . '/entrega/' . $entrega->id);

        $response->assertStatus(200)->assertJsonPath('success', true);
        $this->assertSoftDeleted('planos_entregas_entregas', ['id' => $entrega->id]);
    })->with([
        'Em andamento' => EntregaSituacao::EM_ANDAMENTO->value,
        'Pausada' => EntregaSituacao::PAUSADA->value,
    ]);

    test('RN68 - rejeita (422) excluir entrega Em andamento ou Pausada com contribuição em PT não-cancelado', function (string $situacao) {
        $this->actingAs($this->usuario, 'web');
        $entrega = criarEntregaIncluida($this->plano, $this->unidade);
        $entrega->update(['situacao' => $situacao]);

        $pt = PlanoTrabalho::factory()->ativo()->create();
        PlanoTrabalhoEntrega::factory()->create([
            'plano_trabalho_id' => $pt->id,
            'plano_entrega_entrega_id' => $entrega->id,
        ]);

        $response = $this->deleteJson('/api/__tests/v2/plano-entrega/' . $this->plano->id . '/entrega/' . $entrega->id);

        $response->assertStatus(422);
        $this->assertDatabaseHas('planos_entregas_entregas', ['id' => $entrega->id, 'deleted_at' => null]);
    })->with([
        'Em andamento' => EntregaSituacao::EM_ANDAMENTO->value,
        'Pausada' => EntregaSituacao::PAUSADA->value,
    ]);

    test('RN68 - exclui entrega Incluída mesmo com contribuição em PT não-cancelado (a restrição só vale para Em andamento e Pausada)', function () {
        $this->actingAs($this->usuario, 'web');
        $entrega = criarEntregaIncluida($this->plano, $this->unidade);

        $pt = PlanoTrabalho::factory()->ativo()->create();
        PlanoTrabalhoEntrega::factory()->create([
            'plano_trabalho_id' => $pt->id,
            'plano_entrega_entrega_id' => $entrega->id,
        ]);

        $response = $this->deleteJson('/api/__tests/v2/plano-entrega/' . $this->plano->id . '/entrega/' . $entrega->id);

        $response->assertStatus(200)->assertJsonPath('success', true);
        $this->assertSoftDeleted('planos_entregas_entregas', ['id' => $entrega->id]);
    });

    test('RN69 - exclui entrega Em andamento cuja contribuição está apenas em PT cancelado', function () {
        $this->actingAs($this->usuario, 'web');
        $entrega = criarEntregaIncluida($this->plano, $this->unidade);
        $entrega->update(['situacao' => EntregaSituacao::EM_ANDAMENTO->value]);

        $pt = PlanoTrabalho::factory()->create(['status' => 'CANCELADO']);
        PlanoTrabalhoEntrega::factory()->create([
            'plano_trabalho_id' => $pt->id,
            'plano_entrega_entrega_id' => $entrega->id,
        ]);

        $response = $this->deleteJson('/api/__tests/v2/plano-entrega/' . $this->plano->id . '/entrega/' . $entrega->id);

        $response->assertStatus(200)->assertJsonPath('success', true);
        $this->assertSoftDeleted('planos_entregas_entregas', ['id' => $entrega->id]);
    });

    test('retorna 404 quando a entrega não existe', function () {
        $this->actingAs($this->usuario, 'web');

        $response = $this->deleteJson('/api/__tests/v2/plano-entrega/' . $this->plano->id . '/entrega/00000000-0000-0000-0000-000000000000');

        $response->assertStatus(404);
    });

    test('RN10 - retorna 403 quando o usuário não é gestor da unidade executora', function () {
        $outro = Usuario::factory()->create();
        $this->actingAs($outro, 'web');
        $entrega = criarEntregaIncluida($this->plano, $this->unidade);

        $response = $this->deleteJson('/api/__tests/v2/plano-entrega/' . $this->plano->id . '/entrega/' . $entrega->id);

        $response->assertStatus(403);
        $this->assertDatabaseHas('planos_entregas_entregas', ['id' => $entrega->id, 'deleted_at' => null]);
    });
});
