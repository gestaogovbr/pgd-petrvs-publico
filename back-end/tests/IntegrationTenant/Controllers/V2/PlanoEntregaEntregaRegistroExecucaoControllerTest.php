<?php

use App\Models\Entrega;
use App\Models\PlanoEntrega;
use App\Models\PlanoEntregaEntrega;
use App\Models\Programa;
use App\Models\Unidade;
use App\Models\UnidadeIntegrante;
use App\Models\UnidadeIntegranteAtribuicao;
use App\Models\Usuario;
use App\V2\PlanoEntrega\Entrega\RegistroExecucao\PlanoEntregaEntregaRegistroExecucaoController;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    if (!Route::has('__tests.registro-execucao.index')) {
        Route::middleware(['api'])->group(function () {
            Route::get('/api/__tests/plano-entrega/{planoEntregaId}/entrega/{entregaId}/registro-execucao', [PlanoEntregaEntregaRegistroExecucaoController::class, 'index'])
                ->name('__tests.registro-execucao.index')->whereUuid('planoEntregaId')->whereUuid('entregaId');
            Route::post('/api/__tests/plano-entrega/{planoEntregaId}/entrega/{entregaId}/registro-execucao', [PlanoEntregaEntregaRegistroExecucaoController::class, 'store'])
                ->name('__tests.registro-execucao.store')->whereUuid('planoEntregaId')->whereUuid('entregaId');
            Route::put('/api/__tests/plano-entrega/{planoEntregaId}/entrega/{entregaId}/registro-execucao/{registroId}', [PlanoEntregaEntregaRegistroExecucaoController::class, 'update'])
                ->name('__tests.registro-execucao.update')->whereUuid('planoEntregaId')->whereUuid('entregaId')->whereUuid('registroId');
        });
    }

    $this->usuario = Usuario::factory()->create();
    $this->unidade = Unidade::factory()->create();
    $this->programa = Programa::factory()->create();

    $this->plano = PlanoEntrega::factory()->create([
        'unidade_id'         => $this->unidade->id,
        'programa_id'        => $this->programa->id,
        'criacao_usuario_id' => $this->usuario->id,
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

describe('POST registro-execucao', function () {
    test('cria registro de execução e sincroniza a Entrega (RN32/RN35)', function () {
        $this->actingAs($this->usuario, 'web');

        $response = $this->postJson(urlRE($this->plano, $this->entrega), [
            'valor_atingido' => 50,
            'data_referencia' => '2026-09-05',
            'detalhamento' => 'metade concluída',
        ]);

        $response->assertStatus(201)->assertJsonPath('success', true);

        $this->assertDatabaseHas('planos_entregas_entregas_progressos', [
            'plano_entrega_entrega_id' => $this->entrega->id,
            'usuario_id' => $this->usuario->id,
            'registro_execucao' => 'metade concluída',
        ]);

        $this->entrega->refresh();
        expect((float) data_get($this->entrega->realizado, 'quantitativo'))->toEqual(50.0);

        expect($response->json('data'))->toHaveCount(1)
            ->and($response->json('data.0.valor_atingido'))->toEqual(50)
            ->and($response->json('data.0.percentual_alcance'))->toEqual(25);
    });

    test('permite chefia titular da unidade da Entrega registrar (RN01)', function () {
        $chefe = Usuario::factory()->create();
        tornarChefia($chefe, $this->unidade);
        $this->actingAs($chefe, 'web');

        $this->postJson(urlRE($this->plano, $this->entrega), [
            'valor_atingido' => 10,
            'data_referencia' => '2026-09-05',
        ])->assertStatus(201);
    });

    test('nega usuário sem permissão (RN04)', function () {
        $outro = Usuario::factory()->create();
        $this->actingAs($outro, 'web');

        $this->postJson(urlRE($this->plano, $this->entrega), [
            'valor_atingido' => 10,
            'data_referencia' => '2026-09-05',
        ])->assertStatus(403);
    });

    test('recusa valor com mais de uma casa decimal (RN19)', function () {
        $this->actingAs($this->usuario, 'web');

        $this->postJson(urlRE($this->plano, $this->entrega), [
            'valor_atingido' => 10.55,
            'data_referencia' => '2026-09-05',
        ])->assertStatus(422);
    });

    test('recusa inclusão em Entrega Finalizada (RN51)', function () {
        $this->entrega->update(['situacao' => 'FINALIZADA']);
        $this->actingAs($this->usuario, 'web');

        $this->postJson(urlRE($this->plano, $this->entrega), [
            'valor_atingido' => 10,
            'data_referencia' => '2026-09-05',
        ])->assertStatus(422);
    });
});

describe('GET registro-execucao', function () {
    test('lista histórico em ordem decrescente por data de referência (RN39)', function () {
        $this->actingAs($this->usuario, 'web');

        $this->postJson(urlRE($this->plano, $this->entrega), ['valor_atingido' => 10, 'data_referencia' => '2026-09-01'])->assertStatus(201);
        $this->postJson(urlRE($this->plano, $this->entrega), ['valor_atingido' => 20, 'data_referencia' => '2026-09-10'])->assertStatus(201);

        $data = $this->getJson(urlRE($this->plano, $this->entrega))->assertStatus(200)->json('data');

        expect($data)->toHaveCount(2)
            ->and($data[0]['data_referencia'])->toBe('2026-09-10')
            ->and($data[1]['data_referencia'])->toBe('2026-09-01');
    });
});

describe('PUT registro-execucao', function () {
    test('edita o detalhamento de qualquer registro (RN43)', function () {
        $this->actingAs($this->usuario, 'web');

        $this->postJson(urlRE($this->plano, $this->entrega), ['valor_atingido' => 10, 'data_referencia' => '2026-09-01'])->assertStatus(201);
        $registroId = $this->getJson(urlRE($this->plano, $this->entrega))->json('data.0.id');

        $this->putJson(urlRE($this->plano, $this->entrega, $registroId), [
            'valor_atingido' => 10,
            'detalhamento' => 'texto editado',
        ])->assertStatus(200);

        $this->assertDatabaseHas('planos_entregas_entregas_progressos', [
            'id' => $registroId,
            'registro_execucao' => 'texto editado',
        ]);
    });
});
