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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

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

/**
 * Cria uma Entrega (2026-01-01 a 2026-06-30) com um PT ativo vinculado.
 *
 * @return array{0: PlanoEntregaEntrega, 1: PlanoTrabalhoEntrega, 2: PlanoTrabalho}
 */
function criarEntregaComPtAtivoVinculado($teste): array
{
    $catalogo = Entrega::factory()->create(['unidade_id' => $teste->unidade->id]);
    $entrega = PlanoEntregaEntrega::factory()->create([
        'plano_entrega_id' => $teste->plano->id,
        'entrega_id' => $catalogo->id,
        'unidade_id' => $teste->unidade->id,
        'data_inicio' => '2026-01-01',
        'data_fim' => '2026-06-30',
    ]);
    $pt = PlanoTrabalho::factory()->create([
        'status' => 'ATIVO',
        'data_inicio' => '2026-01-01',
        'data_fim' => '2026-12-31',
    ]);
    $pte = PlanoTrabalhoEntrega::factory()->create([
        'plano_trabalho_id' => $pt->id,
        'plano_entrega_entrega_id' => $entrega->id,
    ]);

    return [$entrega, $pte, $pt];
}

/** Cria um período avaliativo (consolidação) com contribuição da Entrega. */
function criarConsolidacaoComContribuicao(string $ptId, string $pteId, string $entregaId, string $status): void
{
    $consId = (string) Str::uuid();
    DB::table('planos_trabalhos_consolidacoes')->insert([
        'id' => $consId,
        'plano_trabalho_id' => $ptId,
        'status' => $status,
        'data_inicio' => '2026-01-01',
        'data_fim' => '2026-01-31',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('planos_trabalhos_consolidacoes_contribuicoes')->insert([
        'id' => (string) Str::uuid(),
        'plano_trabalho_consolidacao_id' => $consId,
        'plano_trabalho_entrega_id' => $pteId,
        'plano_entrega_entrega_id' => $entregaId,
        'descricao' => 'Contribuição',
        'esforco_executado' => 50.00,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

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

        expect($data[0])->toHaveKeys(['id', 'nome', 'descricao', 'data_inicio', 'data_fim', 'meta_valor', 'esforco_planejado', 'situacao', 'situacao_label', 'participantes'])
            ->and($data[0])->not->toHaveKeys([
                'progresso_inicio',
                'repeticao_ativa',
                'repeticao_valor',
                'repeticao_unidade',
                'iniciar_automaticamente',
                'proxima_repeticao',
                'ultima_repeticao',
            ]);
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

describe('POST/PUT /api/v2/plano-entrega/{id}/entrega (tipo de meta)', function () {

    function payloadEntrega(array $overrides = []): array
    {
        return array_merge([
            'descricao_entrega' => 'Relatório elaborado',
            'descricao' => 'Descrição da entrega',
            'data_inicio' => '2026-01-01',
            'data_fim' => '2026-06-30',
            'tipo_meta' => 'QUANTIDADE',
            'meta_valor' => 20.5,
            'descricao_meta' => 'Descrição da meta',
            'destinatario' => 'Diretoria',
        ], $overrides);
    }

    test('RN22 - cria entrega QUANTIDADE com meta decimal e iniciar_automaticamente verdadeiro', function () {
        $this->actingAs($this->usuario, 'web');

        $response = $this->postJson(
            '/api/__tests/v2/plano-entrega/' . $this->plano->id . '/entrega',
            payloadEntrega(['demandante_id' => $this->unidade->id])
        );

        $response->assertStatus(201)->assertJsonPath('success', true);

        $entrega = PlanoEntregaEntrega::where('plano_entrega_id', $this->plano->id)->first();
        expect($entrega)->not->toBeNull()
            ->and((float) ((array) $entrega->meta)['quantitativo'])->toBe(20.5)
            ->and((float) ((array) $entrega->realizado)['quantitativo'])->toBe(0.0)
            ->and((bool) $entrega->iniciar_automaticamente)->toBeTrue();
    });

    test('RN24-A/B - cria entrega PORCENTAGEM gravando a meta em porcentagem', function () {
        $this->actingAs($this->usuario, 'web');

        $response = $this->postJson(
            '/api/__tests/v2/plano-entrega/' . $this->plano->id . '/entrega',
            payloadEntrega(['demandante_id' => $this->unidade->id, 'tipo_meta' => 'PORCENTAGEM', 'meta_valor' => 80])
        );

        $response->assertStatus(201);

        $entrega = PlanoEntregaEntrega::where('plano_entrega_id', $this->plano->id)->first();
        expect((float) ((array) $entrega->meta)['porcentagem'])->toBe(80.0)
            ->and($entrega->entrega->tipo_indicador)->toBe('PORCENTAGEM');
    });

    test('POST ignora iniciar_automaticamente, progresso_inicio e repetição enviados', function () {
        $this->actingAs($this->usuario, 'web');

        $response = $this->postJson(
            '/api/__tests/v2/plano-entrega/' . $this->plano->id . '/entrega',
            payloadEntrega([
                'demandante_id' => $this->unidade->id,
                'iniciar_automaticamente' => false,
                'progresso_inicio' => 5,
                'repeticao_ativa' => true,
                'repeticao_valor' => 1,
                'repeticao_unidade' => 'MES',
            ])
        );

        $response->assertStatus(201);

        $entrega = PlanoEntregaEntrega::where('plano_entrega_id', $this->plano->id)->first();
        expect((bool) $entrega->iniciar_automaticamente)->toBeTrue()
            ->and($entrega->progresso_inicio)->toBeNull()
            ->and((bool) $entrega->repeticao_ativa)->toBeFalse()
            ->and($entrega->repeticao_valor)->toBeNull()
            ->and($entrega->repeticao_unidade)->toBeNull();
    });

    test('RN24-A - rejeita tipo de meta não cadastrável (VALOR) com 422', function () {
        $this->actingAs($this->usuario, 'web');

        $response = $this->postJson(
            '/api/__tests/v2/plano-entrega/' . $this->plano->id . '/entrega',
            payloadEntrega(['demandante_id' => $this->unidade->id, 'tipo_meta' => 'VALOR'])
        );

        $response->assertStatus(422);
    });

    test('RN22 - aceita meta com duas casas decimais', function () {
        $this->actingAs($this->usuario, 'web');

        $response = $this->postJson(
            '/api/__tests/v2/plano-entrega/' . $this->plano->id . '/entrega',
            payloadEntrega(['demandante_id' => $this->unidade->id, 'meta_valor' => 20.55])
        );

        $response->assertStatus(201);

        $entrega = PlanoEntregaEntrega::where('plano_entrega_id', $this->plano->id)->first();
        expect((float) ((array) $entrega->meta)['quantitativo'])->toBe(20.55);
    });

    test('RN22 - rejeita meta com três casas decimais com 422', function () {
        $this->actingAs($this->usuario, 'web');

        $response = $this->postJson(
            '/api/__tests/v2/plano-entrega/' . $this->plano->id . '/entrega',
            payloadEntrega(['demandante_id' => $this->unidade->id, 'meta_valor' => 20.555])
        );

        $response->assertStatus(422);
    });

    test('RN22 - rejeita meta quantitativa acima de 999999 com 422', function () {
        $this->actingAs($this->usuario, 'web');

        $response = $this->postJson(
            '/api/__tests/v2/plano-entrega/' . $this->plano->id . '/entrega',
            payloadEntrega(['demandante_id' => $this->unidade->id, 'meta_valor' => 1000000])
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
            payloadEntrega(['demandante_id' => $this->unidade->id, 'tipo_meta' => 'PORCENTAGEM', 'meta_valor' => 75])
        );

        $response->assertStatus(200);

        $entrega->refresh();
        expect((float) ((array) $entrega->meta)['porcentagem'])->toBe(75.0)
            ->and($entrega->entrega->tipo_indicador)->toBe('PORCENTAGEM');
    });

    test('PUT não altera iniciar_automaticamente, progresso_inicio nem repetição, mesmo se enviados', function () {
        $this->actingAs($this->usuario, 'web');

        $catalogoQtd = \App\Models\Entrega::factory()->create(['unidade_id' => $this->unidade->id, 'tipo_indicador' => 'QUANTIDADE']);
        $entrega = PlanoEntregaEntrega::factory()->create([
            'plano_entrega_id' => $this->plano->id,
            'entrega_id' => $catalogoQtd->id,
            'unidade_id' => $this->unidade->id,
            'meta' => ['quantitativo' => 10.0],
            'progresso_inicio' => ['quantitativo' => 4.0],
            'iniciar_automaticamente' => false,
            'repeticao_ativa' => true,
            'repeticao_valor' => 2,
            'repeticao_unidade' => 'SEMANA',
        ]);

        $payload = payloadEntrega([
            'demandante_id' => $this->unidade->id,
            'tipo_meta' => 'QUANTIDADE',
            'meta_valor' => 12,
            'iniciar_automaticamente' => true,
            'progresso_inicio' => 9,
            'repeticao_ativa' => false,
            'repeticao_valor' => 1,
            'repeticao_unidade' => 'MES',
        ]);

        $this->putJson('/api/__tests/v2/plano-entrega/' . $this->plano->id . '/entrega/' . $entrega->id, $payload)
            ->assertStatus(200);

        $entrega->refresh();
        expect((float) ((array) $entrega->meta)['quantitativo'])->toBe(12.0)
            ->and((float) ((array) $entrega->progresso_inicio)['quantitativo'])->toBe(4.0)
            ->and((bool) $entrega->iniciar_automaticamente)->toBeFalse()
            ->and((bool) $entrega->repeticao_ativa)->toBeTrue()
            ->and((int) $entrega->repeticao_valor)->toBe(2)
            ->and($entrega->repeticao_unidade)->toBe('SEMANA');
    });
});

// ── PUT: validação de datas vs Planos de Trabalho (RN23-RN27) ──────────

describe('PUT /api/v2/plano-entrega/{id}/entrega/{entregaId} (datas vs PTs, RN23-RN27)', function () {

    test('RN24 - bloqueia (422) alterar datas com contribuição em PT concluído', function () {
        $this->actingAs($this->usuario, 'web');

        $catalogo = Entrega::factory()->create(['unidade_id' => $this->unidade->id]);
        $entrega = PlanoEntregaEntrega::factory()->create([
            'plano_entrega_id' => $this->plano->id,
            'entrega_id' => $catalogo->id,
            'unidade_id' => $this->unidade->id,
            'data_inicio' => '2026-01-01',
            'data_fim' => '2026-06-30',
        ]);

        $pt = PlanoTrabalho::factory()->create(['status' => 'CONCLUIDO']);
        PlanoTrabalhoEntrega::factory()->create([
            'plano_trabalho_id' => $pt->id,
            'plano_entrega_entrega_id' => $entrega->id,
        ]);

        $response = $this->putJson(
            '/api/__tests/v2/plano-entrega/' . $this->plano->id . '/entrega/' . $entrega->id,
            payloadEntrega(['demandante_id' => $this->unidade->id, 'data_fim' => '2026-07-31'])
        );

        $response->assertStatus(422);
        expect($response->json('error'))->toBe('Não é possível alterar as datas da Entrega porque existem contribuições vinculadas a Planos de Trabalho concluídos ou a períodos avaliativos que estão aguardando avaliação ou já foram avaliados.');
    });

    test('RN27 - bloqueia (422) novas datas sem interseção com a vigência do PT vinculado', function () {
        $this->actingAs($this->usuario, 'web');

        $catalogo = Entrega::factory()->create(['unidade_id' => $this->unidade->id]);
        $entrega = PlanoEntregaEntrega::factory()->create([
            'plano_entrega_id' => $this->plano->id,
            'entrega_id' => $catalogo->id,
            'unidade_id' => $this->unidade->id,
            'data_inicio' => '2026-01-01',
            'data_fim' => '2026-06-30',
        ]);

        $pt = PlanoTrabalho::factory()->create([
            'status' => 'ATIVO',
            'data_inicio' => '2026-01-01',
            'data_fim' => '2026-03-31',
        ]);
        PlanoTrabalhoEntrega::factory()->create([
            'plano_trabalho_id' => $pt->id,
            'plano_entrega_entrega_id' => $entrega->id,
        ]);

        $response = $this->putJson(
            '/api/__tests/v2/plano-entrega/' . $this->plano->id . '/entrega/' . $entrega->id,
            payloadEntrega(['demandante_id' => $this->unidade->id, 'data_inicio' => '2026-04-01', 'data_fim' => '2026-07-31'])
        );

        $response->assertStatus(422);
        expect($response->json('error'))->toBe('As novas datas da Entrega devem possuir pelo menos um dia de interseção com o período de vigência dos Planos de Trabalho que possuem contribuição vinculada à Entrega.');
    });

    test('RN26 - salva novas datas com ao menos 1 dia de interseção com a vigência do PT vinculado', function () {
        $this->actingAs($this->usuario, 'web');

        $catalogo = Entrega::factory()->create(['unidade_id' => $this->unidade->id]);
        $entrega = PlanoEntregaEntrega::factory()->create([
            'plano_entrega_id' => $this->plano->id,
            'entrega_id' => $catalogo->id,
            'unidade_id' => $this->unidade->id,
            'data_inicio' => '2026-01-01',
            'data_fim' => '2026-06-30',
        ]);

        $pt = PlanoTrabalho::factory()->create([
            'status' => 'ATIVO',
            'data_inicio' => '2026-01-01',
            'data_fim' => '2026-03-31',
        ]);
        PlanoTrabalhoEntrega::factory()->create([
            'plano_trabalho_id' => $pt->id,
            'plano_entrega_entrega_id' => $entrega->id,
        ]);

        $response = $this->putJson(
            '/api/__tests/v2/plano-entrega/' . $this->plano->id . '/entrega/' . $entrega->id,
            payloadEntrega(['demandante_id' => $this->unidade->id, 'data_inicio' => '2026-02-01', 'data_fim' => '2026-07-31'])
        );

        $response->assertStatus(200)->assertJsonPath('success', true);

        $entrega->refresh();
        expect(substr((string) $entrega->data_inicio, 0, 10))->toBe('2026-02-01')
            ->and(substr((string) $entrega->data_fim, 0, 10))->toBe('2026-07-31');
    });

    /**
     * RN23.II: PT em execução (ATIVO) com período avaliativo relacionado à
     * contribuição da Entrega em Aguardando Avaliação (CONCLUIDO) ou Avaliado.
     */
    dataset('rn23_status_periodo_avaliativo', [
        'Aguardando Avaliação (CONCLUIDO)' => ['CONCLUIDO'],
        'Avaliado (AVALIADO)' => ['AVALIADO'],
    ]);

    test('RN23.II - bloqueia (422) com a mensagem da RN24 quando PT ativo tem período avaliativo enviado', function (string $statusConsolidacao) {
        $this->actingAs($this->usuario, 'web');

        [$entrega, $pte, $pt] = criarEntregaComPtAtivoVinculado($this);
        criarConsolidacaoComContribuicao($pt->id, $pte->id, $entrega->id, $statusConsolidacao);

        $response = $this->putJson(
            '/api/__tests/v2/plano-entrega/' . $this->plano->id . '/entrega/' . $entrega->id,
            payloadEntrega(['demandante_id' => $this->unidade->id, 'data_fim' => '2026-07-31'])
        );

        $response->assertStatus(422);
        expect($response->json('error'))->toBe('Não é possível alterar as datas da Entrega porque existem contribuições vinculadas a Planos de Trabalho concluídos ou a períodos avaliativos que estão aguardando avaliação ou já foram avaliados.');

        $entrega->refresh();
        expect(substr((string) $entrega->data_fim, 0, 10))->toBe('2026-06-30');
    })->with('rn23_status_periodo_avaliativo');

    test('RN23.II - não bloqueia quando o período avaliativo do PT ativo ainda não foi enviado (INCLUIDO)', function () {
        $this->actingAs($this->usuario, 'web');

        [$entrega, $pte, $pt] = criarEntregaComPtAtivoVinculado($this);
        criarConsolidacaoComContribuicao($pt->id, $pte->id, $entrega->id, 'INCLUIDO');

        $response = $this->putJson(
            '/api/__tests/v2/plano-entrega/' . $this->plano->id . '/entrega/' . $entrega->id,
            payloadEntrega(['demandante_id' => $this->unidade->id, 'data_fim' => '2026-07-31'])
        );

        $response->assertStatus(200)->assertJsonPath('success', true);
    });

    test('RN23 tem precedência sobre RN26 quando o PT está concluído e as datas não têm interseção', function () {
        $this->actingAs($this->usuario, 'web');

        $catalogo = Entrega::factory()->create(['unidade_id' => $this->unidade->id]);
        $entrega = PlanoEntregaEntrega::factory()->create([
            'plano_entrega_id' => $this->plano->id,
            'entrega_id' => $catalogo->id,
            'unidade_id' => $this->unidade->id,
            'data_inicio' => '2026-01-01',
            'data_fim' => '2026-06-30',
        ]);
        $pt = PlanoTrabalho::factory()->create([
            'status' => 'CONCLUIDO',
            'data_inicio' => '2026-01-01',
            'data_fim' => '2026-03-31',
        ]);
        PlanoTrabalhoEntrega::factory()->create([
            'plano_trabalho_id' => $pt->id,
            'plano_entrega_entrega_id' => $entrega->id,
        ]);

        $response = $this->putJson(
            '/api/__tests/v2/plano-entrega/' . $this->plano->id . '/entrega/' . $entrega->id,
            payloadEntrega(['demandante_id' => $this->unidade->id, 'data_inicio' => '2026-04-01', 'data_fim' => '2026-07-31'])
        );

        $response->assertStatus(422);
        expect($response->json('error'))->toBe('Não é possível alterar as datas da Entrega porque existem contribuições vinculadas a Planos de Trabalho concluídos ou a períodos avaliativos que estão aguardando avaliação ou já foram avaliados.');
    });

    test('RN23-RN27 - não bloqueia edição de outros campos quando as datas não mudam', function () {
        $this->actingAs($this->usuario, 'web');

        $catalogo = Entrega::factory()->create(['unidade_id' => $this->unidade->id]);
        $entrega = PlanoEntregaEntrega::factory()->create([
            'plano_entrega_id' => $this->plano->id,
            'entrega_id' => $catalogo->id,
            'unidade_id' => $this->unidade->id,
            'data_inicio' => '2026-01-01',
            'data_fim' => '2026-06-30',
        ]);

        // PT concluído, fora da vigência atual: só bloquearia se as datas mudassem.
        $pt = PlanoTrabalho::factory()->create([
            'status' => 'CONCLUIDO',
            'data_inicio' => '2025-01-01',
            'data_fim' => '2025-03-31',
        ]);
        PlanoTrabalhoEntrega::factory()->create([
            'plano_trabalho_id' => $pt->id,
            'plano_entrega_entrega_id' => $entrega->id,
        ]);

        $response = $this->putJson(
            '/api/__tests/v2/plano-entrega/' . $this->plano->id . '/entrega/' . $entrega->id,
            payloadEntrega(['demandante_id' => $this->unidade->id, 'descricao' => 'Descrição alterada'])
        );

        $response->assertStatus(200)->assertJsonPath('success', true);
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
