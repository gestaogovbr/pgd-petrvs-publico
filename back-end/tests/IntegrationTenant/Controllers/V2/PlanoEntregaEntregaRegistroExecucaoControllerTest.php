<?php

use App\Models\Entrega;
use App\Models\PlanoEntrega;
use App\Models\PlanoEntregaEntrega;
use App\Models\PlanoEntregaEntregaRegistroExecucao;
use App\Models\Programa;
use App\Models\Unidade;
use App\Models\UnidadeIntegrante;
use App\Models\UnidadeIntegranteAtribuicao;
use App\Models\Usuario;
use App\V2\PlanoEntrega\Entrega\RegistroExecucao\PlanoEntregaEntregaRegistroExecucaoController;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    // O observer da tabela nova agenda exportação ao PGD; nos testes E2E o Bus é fake
    // para isolar o fluxo HTTP do envio externo.
    Bus::fake();

    if (!Route::has('__tests.registro-execucao.index')) {
        Route::middleware(['api'])->group(function () {
            Route::get('/api/__tests/plano-entrega/{planoEntregaId}/entrega/{entregaId}/registro-execucao', [PlanoEntregaEntregaRegistroExecucaoController::class, 'index'])
                ->name('__tests.registro-execucao.index')->whereUuid('planoEntregaId')->whereUuid('entregaId');
            Route::post('/api/__tests/plano-entrega/{planoEntregaId}/entrega/{entregaId}/registro-execucao', [PlanoEntregaEntregaRegistroExecucaoController::class, 'store'])
                ->name('__tests.registro-execucao.store')->whereUuid('planoEntregaId')->whereUuid('entregaId');
            Route::put('/api/__tests/plano-entrega/{planoEntregaId}/entrega/{entregaId}/registro-execucao/{registroId}', [PlanoEntregaEntregaRegistroExecucaoController::class, 'update'])
                ->name('__tests.registro-execucao.update')->whereUuid('planoEntregaId')->whereUuid('entregaId')->whereUuid('registroId');
            Route::delete('/api/__tests/plano-entrega/{planoEntregaId}/entrega/{entregaId}/registro-execucao/{registroId}', [PlanoEntregaEntregaRegistroExecucaoController::class, 'destroy'])
                ->name('__tests.registro-execucao.destroy')->whereUuid('planoEntregaId')->whereUuid('entregaId')->whereUuid('registroId');
        });
    }

    $this->usuario = Usuario::factory()->create();
    $this->unidade = Unidade::factory()->create();
    $this->programa = Programa::factory()->create();

    $this->plano = PlanoEntrega::factory()->create([
        'unidade_id'         => $this->unidade->id,
        'programa_id'        => $this->programa->id,
        'criacao_usuario_id' => $this->usuario->id,
        'status'             => 'ATIVO', // RN: registro de execução exige PE Em Execução
    ]);

    $this->entregaCatalogo = Entrega::factory()->create(['unidade_id' => $this->unidade->id]);

    $this->entrega = PlanoEntregaEntrega::factory()->create([
        'plano_entrega_id' => $this->plano->id,
        'entrega_id'       => $this->entregaCatalogo->id,
        'unidade_id'       => $this->unidade->id,
        'ponto_focal_id'   => $this->usuario->id, // RN02: usuário é Ponto Focal → pode gerir
        'meta'             => ['quantitativo' => 200],
        'realizado'        => ['quantitativo' => 0],
        'situacao'         => 'EM_ANDAMENTO',
        'repeticao_ativa'  => false,
        'data_inicio'      => '2026-01-01 00:00:00',
        'data_fim'         => '2026-12-31 00:00:00',
    ]);
});

afterEach(fn () => \Mockery::close());

function tornarChefia(Usuario $usuario, Unidade $unidade): void
{
    $integrante = UnidadeIntegrante::create([
        'unidade_id' => $unidade->id,
        'usuario_id' => $usuario->id,
    ]);

    UnidadeIntegranteAtribuicao::create([
        'unidade_integrante_id' => $integrante->id,
        'atribuicao' => 'GESTOR',
    ]);
}

function urlRE(PlanoEntrega $plano, PlanoEntregaEntrega $entrega, ?string $registroId = null): string
{
    $base = "/api/__tests/plano-entrega/{$plano->id}/entrega/{$entrega->id}/registro-execucao";

    return $registroId !== null ? "{$base}/{$registroId}" : $base;
}

describe('POST registro-execucao (v2 — tabela nova)', function () {
    test('cria registro por realizado_periodo e sincroniza a Entrega com o acumulado', function () {
        $this->actingAs($this->usuario, 'web');

        $response = $this->postJson(urlRE($this->plano, $this->entrega), [
            'periodo_inicio' => '2026-02-01',
            'periodo_fim' => '2026-02-10',
            'realizado_periodo' => 50,
            'detalhamento' => 'primeira quinzena concluída',
        ]);

        $response->assertStatus(201)->assertJsonPath('success', true);

        $this->assertDatabaseHas('planos_entregas_entregas_registros_execucao', [
            'plano_entrega_entrega_id' => $this->entrega->id,
            'usuario_id' => $this->usuario->id,
            'detalhamento' => 'primeira quinzena concluída',
        ]);

        $this->entrega->refresh();
        expect((float) data_get($this->entrega->realizado, 'quantitativo'))->toEqual(50.0);

        expect($response->json('data'))->toHaveCount(1)
            ->and($response->json('data.0.realizado_periodo'))->toEqual(50)
            ->and($response->json('data.0.acumulado'))->toEqual(50)
            ->and($response->json('data.0.periodo_fim'))->toBe('2026-02-10')
            ->and($response->json('data.0.pode_gerir'))->toBeTrue();
    });

    test('cria registro por acumulado: realizado do período é derivado', function () {
        $this->actingAs($this->usuario, 'web');

        $this->postJson(urlRE($this->plano, $this->entrega), [
            'periodo_inicio' => '2026-02-01',
            'periodo_fim' => '2026-02-10',
            'realizado_periodo' => 50,
        ])->assertStatus(201);

        $this->postJson(urlRE($this->plano, $this->entrega), [
            'periodo_inicio' => '2026-03-01',
            'periodo_fim' => '2026-03-10',
            'acumulado' => 80,
        ])->assertStatus(201);

        $registros = PlanoEntregaEntregaRegistroExecucao::query()
            ->where('plano_entrega_entrega_id', $this->entrega->id)
            ->orderBy('periodo_fim')
            ->get();

        expect($registros)->toHaveCount(2)
            ->and((float) $registros[1]->realizado_periodo)->toEqual(30.0)
            ->and((float) $registros[1]->acumulado)->toEqual(80.0);

        $this->entrega->refresh();
        expect((float) data_get($this->entrega->realizado, 'quantitativo'))->toEqual(80.0);
    });

    test('permite chefia titular da unidade da Entrega registrar (RN01)', function () {
        $chefe = Usuario::factory()->create();
        tornarChefia($chefe, $this->unidade);
        $this->actingAs($chefe, 'web');

        $this->postJson(urlRE($this->plano, $this->entrega), [
            'periodo_inicio' => '2026-02-01',
            'periodo_fim' => '2026-02-10',
            'realizado_periodo' => 10,
        ])->assertStatus(201);
    });

    test('nega usuário sem permissão (RN04)', function () {
        $outro = Usuario::factory()->create();
        $this->actingAs($outro, 'web');

        $this->postJson(urlRE($this->plano, $this->entrega), [
            'periodo_inicio' => '2026-02-01',
            'periodo_fim' => '2026-02-10',
            'realizado_periodo' => 10,
        ])->assertStatus(403);
    });

    test('recusa período com início posterior ao fim (validação de input)', function () {
        $this->actingAs($this->usuario, 'web');

        $this->postJson(urlRE($this->plano, $this->entrega), [
            'periodo_inicio' => '2026-02-20',
            'periodo_fim' => '2026-02-10',
            'realizado_periodo' => 10,
        ])->assertStatus(422);
    });

    test('recusa quando realizado_periodo e acumulado são informados juntos', function () {
        $this->actingAs($this->usuario, 'web');

        $this->postJson(urlRE($this->plano, $this->entrega), [
            'periodo_inicio' => '2026-02-01',
            'periodo_fim' => '2026-02-10',
            'realizado_periodo' => 10,
            'acumulado' => 10,
        ])->assertStatus(422);
    });

    test('recusa período fora do prazo da Entrega', function () {
        $this->actingAs($this->usuario, 'web');

        $this->postJson(urlRE($this->plano, $this->entrega), [
            'periodo_inicio' => '2025-12-01',
            'periodo_fim' => '2025-12-10',
            'realizado_periodo' => 10,
        ])->assertStatus(422);
    });

    test('recusa período com sobreposição de registro existente', function () {
        $this->actingAs($this->usuario, 'web');

        $this->postJson(urlRE($this->plano, $this->entrega), [
            'periodo_inicio' => '2026-02-01',
            'periodo_fim' => '2026-02-10',
            'realizado_periodo' => 10,
        ])->assertStatus(201);

        $this->postJson(urlRE($this->plano, $this->entrega), [
            'periodo_inicio' => '2026-02-05',
            'periodo_fim' => '2026-02-20',
            'realizado_periodo' => 10,
        ])->assertStatus(422);
    });

    test('recusa realizado negativo', function () {
        $this->actingAs($this->usuario, 'web');

        $this->postJson(urlRE($this->plano, $this->entrega), [
            'periodo_inicio' => '2026-02-01',
            'periodo_fim' => '2026-02-10',
            'realizado_periodo' => -5,
        ])->assertStatus(422);
    });

    test('recusa inclusão quando o Plano não está Em Execução (fora de ATIVO)', function () {
        // 'status' não está no $fillable do model; update direto por query
        \Illuminate\Support\Facades\DB::table('planos_entregas')
            ->where('id', $this->plano->id)
            ->update(['status' => 'INCLUIDO']);
        $this->actingAs($this->usuario, 'web');

        $this->postJson(urlRE($this->plano, $this->entrega), [
            'periodo_inicio' => '2026-02-01',
            'periodo_fim' => '2026-02-10',
            'realizado_periodo' => 10,
        ])->assertStatus(422);
    });

    test('recusa inclusão em Entrega Finalizada', function () {
        $this->entrega->update(['situacao' => 'FINALIZADA']);
        $this->actingAs($this->usuario, 'web');

        $this->postJson(urlRE($this->plano, $this->entrega), [
            'periodo_inicio' => '2026-02-01',
            'periodo_fim' => '2026-02-10',
            'realizado_periodo' => 10,
        ])->assertStatus(422);
    });
});

describe('GET registro-execucao (v2 — tabela nova)', function () {
    test('lista registros ordenados por periodo_fim com acumulado em cadeia', function () {
        $this->actingAs($this->usuario, 'web');

        $this->postJson(urlRE($this->plano, $this->entrega), ['periodo_inicio' => '2026-02-01', 'periodo_fim' => '2026-02-10', 'realizado_periodo' => 10])->assertStatus(201);
        $this->postJson(urlRE($this->plano, $this->entrega), ['periodo_inicio' => '2026-03-01', 'periodo_fim' => '2026-03-10', 'realizado_periodo' => 20])->assertStatus(201);

        $data = $this->getJson(urlRE($this->plano, $this->entrega))->assertStatus(200)->json('data');

        expect($data)->toHaveCount(2)
            ->and($data[0]['periodo_fim'])->toBe('2026-02-10')
            ->and($data[1]['periodo_fim'])->toBe('2026-03-10')
            ->and($data[0]['acumulado'])->toEqual(10)
            ->and($data[1]['acumulado'])->toEqual(30)
            ->and($data[1]['responsavel'])->not->toBeNull();
    });

    test('responsável usa o nome social quando existe e o nome civil quando não', function () {
        $this->usuario->update(['nome' => 'Nome Civil', 'nome_social' => 'Nome Social']);
        $this->actingAs($this->usuario->refresh(), 'web');
        $this->postJson(urlRE($this->plano, $this->entrega), ['periodo_inicio' => '2026-02-01', 'periodo_fim' => '2026-02-10', 'realizado_periodo' => 10])->assertStatus(201);

        expect($this->getJson(urlRE($this->plano, $this->entrega))->json('data.0.responsavel'))->toBe('Nome Social');

        $this->usuario->update(['nome_social' => null]);

        expect($this->getJson(urlRE($this->plano, $this->entrega))->json('data.0.responsavel'))->toBe('Nome Civil');
    });

    test('flags de edição/exclusão são negativas para usuário sem permissão de gestão', function () {
        $this->actingAs($this->usuario, 'web');
        $this->postJson(urlRE($this->plano, $this->entrega), ['periodo_inicio' => '2026-02-01', 'periodo_fim' => '2026-02-10', 'realizado_periodo' => 10])->assertStatus(201);

        $outro = Usuario::factory()->create();
        $this->actingAs($outro, 'web');

        $data = $this->getJson(urlRE($this->plano, $this->entrega))->assertStatus(200)->json('data');

        expect($data[0]['pode_gerir'])->toBeFalse();
    });
});

describe('PUT/DELETE registro-execucao (v2 — Task 5)', function () {
    test('edita período, valor e detalhamento do registro na tabela nova', function () {
        $this->actingAs($this->usuario, 'web');

        $this->postJson(urlRE($this->plano, $this->entrega), ['periodo_inicio' => '2026-02-01', 'periodo_fim' => '2026-02-10', 'realizado_periodo' => 10])->assertStatus(201);
        $registroId = $this->getJson(urlRE($this->plano, $this->entrega))->json('data.0.id');

        $this->putJson(urlRE($this->plano, $this->entrega, $registroId), [
            'periodo_inicio' => '2026-02-02',
            'periodo_fim' => '2026-02-12',
            'realizado_periodo' => 15,
            'detalhamento' => 'texto editado',
        ])->assertStatus(200);

        $this->assertDatabaseHas('planos_entregas_entregas_registros_execucao', [
            'id' => $registroId,
            'periodo_inicio' => '2026-02-02',
            'periodo_fim' => '2026-02-12',
            'detalhamento' => 'texto editado',
        ]);
    });

    test('exclui o registro (soft delete) e ressincroniza a Entrega', function () {
        $this->actingAs($this->usuario, 'web');

        $this->postJson(urlRE($this->plano, $this->entrega), ['periodo_inicio' => '2026-02-01', 'periodo_fim' => '2026-02-10', 'realizado_periodo' => 10])->assertStatus(201);
        $registroId = $this->getJson(urlRE($this->plano, $this->entrega))->json('data.0.id');

        $this->deleteJson(urlRE($this->plano, $this->entrega, $registroId))->assertStatus(200);

        $this->assertSoftDeleted('planos_entregas_entregas_registros_execucao', ['id' => $registroId]);
        expect((float) data_get($this->entrega->refresh()->realizado, 'quantitativo'))->toEqual(0.0);
    });
});
