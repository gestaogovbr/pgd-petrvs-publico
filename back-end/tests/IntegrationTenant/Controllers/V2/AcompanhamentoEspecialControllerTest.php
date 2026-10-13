<?php

use App\Models\AcompanhamentoEspecialEntrega;
use App\Models\Entrega;
use App\Models\PlanoEntrega;
use App\Models\PlanoEntregaEntrega;
use App\Models\Programa;
use App\Models\Unidade;
use App\Models\UnidadeIntegrante;
use App\Models\UnidadeIntegranteAtribuicao;
use App\Models\Usuario;
use App\V2\AcompanhamentoEspecial\AcompanhamentoEspecialConstantes;
use App\V2\AcompanhamentoEspecial\AcompanhamentoEspecialController;
use App\V2\AcompanhamentoEspecial\AcompanhamentoEspecialService;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    if (! Schema::connection('tenant')->hasTable('acompanhamento_especial_entregas')) {
        $this->artisan('migrate', [
            '--path' => 'database/migrations/tenant/2026_09_09_000000_create_acompanhamento_especial_tables.php',
            '--database' => 'tenant',
            '--force' => true,
        ]);
    }

    if (! Route::has('__tests.v2.acompanhamento-especial.index')) {
        Route::middleware(['api'])->group(function () {
            Route::get('/api/__tests/v2/acompanhamento-especial/marcacoes', [AcompanhamentoEspecialController::class, 'marcacoes'])
                ->name('__tests.v2.acompanhamento-especial.marcacoes');
            Route::get('/api/__tests/v2/acompanhamento-especial/categorias', [AcompanhamentoEspecialController::class, 'categorias'])
                ->name('__tests.v2.acompanhamento-especial.categorias');
            Route::post('/api/__tests/v2/acompanhamento-especial/categorias', [AcompanhamentoEspecialController::class, 'criarCategoria'])
                ->name('__tests.v2.acompanhamento-especial.categorias.store');
            Route::put('/api/__tests/v2/acompanhamento-especial/categorias/{id}', [AcompanhamentoEspecialController::class, 'renomearCategoria'])
                ->name('__tests.v2.acompanhamento-especial.categorias.update')
                ->whereUuid('id');
            Route::delete('/api/__tests/v2/acompanhamento-especial/categorias/{id}', [AcompanhamentoEspecialController::class, 'excluirCategoria'])
                ->name('__tests.v2.acompanhamento-especial.categorias.destroy')
                ->whereUuid('id');
            Route::post('/api/__tests/v2/acompanhamento-especial/entregas/{entregaId}', [AcompanhamentoEspecialController::class, 'marcar'])
                ->name('__tests.v2.acompanhamento-especial.marcar')
                ->whereUuid('entregaId');
            Route::delete('/api/__tests/v2/acompanhamento-especial/entregas/{entregaId}', [AcompanhamentoEspecialController::class, 'desmarcar'])
                ->name('__tests.v2.acompanhamento-especial.desmarcar')
                ->whereUuid('entregaId');
            Route::put('/api/__tests/v2/acompanhamento-especial/entregas/{entregaId}/categoria', [AcompanhamentoEspecialController::class, 'associarCategoria'])
                ->name('__tests.v2.acompanhamento-especial.associar')
                ->whereUuid('entregaId');
            Route::get('/api/__tests/v2/acompanhamento-especial', [AcompanhamentoEspecialController::class, 'index'])
                ->name('__tests.v2.acompanhamento-especial.index');
        });
    }

    $this->usuario = Usuario::factory()->create();
    $this->unidade = Unidade::factory()->create();
    $this->programa = Programa::factory()->create();
    $this->plano = PlanoEntrega::factory()->create([
        'unidade_id' => $this->unidade->id,
        'programa_id' => $this->programa->id,
        'criacao_usuario_id' => $this->usuario->id,
    ]);

    acompEspLotar($this->usuario, $this->unidade);
});

afterEach(function () {
    Mockery::close();
});

function acompEspLotar(Usuario $usuario, Unidade $unidade): void
{
    $vinculo = UnidadeIntegrante::query()->create([
        'unidade_id' => $unidade->id,
        'usuario_id' => $usuario->id,
    ]);
    UnidadeIntegranteAtribuicao::query()->create([
        'atribuicao' => 'LOTADO',
        'unidade_integrante_id' => $vinculo->id,
    ]);
}

function acompEspCriarEntrega($ctx, ?Unidade $unidade = null): PlanoEntregaEntrega
{
    $unidade = $unidade ?? $ctx->unidade;
    $plano = $ctx->plano;

    if ($unidade->id !== $ctx->unidade->id) {
        $plano = PlanoEntrega::factory()->create([
            'unidade_id' => $unidade->id,
            'programa_id' => $ctx->programa->id,
            'criacao_usuario_id' => $ctx->usuario->id,
        ]);
    }

    $catalogo = Entrega::factory()->create(['unidade_id' => $unidade->id]);

    return PlanoEntregaEntrega::factory()->create([
        'plano_entrega_id' => $plano->id,
        'entrega_id' => $catalogo->id,
        'unidade_id' => $unidade->id,
    ]);
}

function acompEspIdsDasEntregas(array $grupos): array
{
    $ids = [];

    foreach ($grupos as $grupo) {
        foreach ($grupo['entregas'] ?? [] as $entrega) {
            $ids[] = $entrega['id'];
        }

        $ids = array_merge($ids, acompEspIdsDasEntregas($grupo['children'] ?? []));
    }

    return $ids;
}

function acompEspEntregaNoIndex(array $grupos, string $id): ?array
{
    foreach ($grupos as $grupo) {
        foreach ($grupo['entregas'] ?? [] as $entrega) {
            if (($entrega['id'] ?? null) === $id) {
                return $entrega;
            }
        }

        $encontrada = acompEspEntregaNoIndex($grupo['children'] ?? [], $id);
        if ($encontrada !== null) {
            return $encontrada;
        }
    }

    return null;
}

// ── validação ────────────────────────────────────────────────────────

describe('GET /api/v2/acompanhamento-especial (validação)', function () {

    test('retorna 422 quando agrupamento é inválido', function () {
        $this->actingAs($this->usuario, 'web');

        $this->getJson('/api/__tests/v2/acompanhamento-especial?agrupamento=invalido')
            ->assertStatus(422);
    });

    test('retorna 422 quando unidade_id não é uuid', function () {
        $this->actingAs($this->usuario, 'web');

        $this->getJson('/api/__tests/v2/acompanhamento-especial?unidade_id=nao-uuid')
            ->assertStatus(422);
    });

    test('retorna 500 quando service lança exceção inesperada', function () {
        $this->actingAs($this->usuario, 'web');

        $this->mock(AcompanhamentoEspecialService::class, function ($mock) {
            $mock->shouldReceive('index')
                ->andThrow(new RuntimeException('Erro inesperado'));
        });

        $this->getJson('/api/__tests/v2/acompanhamento-especial')
            ->assertStatus(500)
            ->assertJsonPath('error', 'Ocorreu um erro inesperado.');
    });
});

describe('POST /api/v2/acompanhamento-especial/categorias (validação)', function () {

    test('retorna 422 quando nome está ausente', function () {
        $this->actingAs($this->usuario, 'web');

        $this->postJson('/api/__tests/v2/acompanhamento-especial/categorias', [])
            ->assertStatus(422);
    });
});

// ── marcar / desmarcar ───────────────────────────────────────────────

describe('POST /api/v2/acompanhamento-especial/entregas/{id}', function () {

    test('retorna 201 e persiste a marcação do usuário autenticado', function () {
        $this->actingAs($this->usuario, 'web');
        $entrega = acompEspCriarEntrega($this);

        $response = $this->postJson('/api/__tests/v2/acompanhamento-especial/entregas/' . $entrega->id);

        $response->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.plano_entrega_entrega_id', $entrega->id)
            ->assertJsonPath('data.marcado', true);

        $this->assertDatabaseHas('acompanhamento_especial_entregas', [
            'usuario_id' => $this->usuario->id,
            'plano_entrega_entrega_id' => $entrega->id,
            'marcado' => 1,
        ]);
    });

    test('retorna 404 quando a entrega não existe', function () {
        $this->actingAs($this->usuario, 'web');

        $this->postJson('/api/__tests/v2/acompanhamento-especial/entregas/' . fake()->uuid())
            ->assertStatus(404)
            ->assertJsonPath('error', 'Entrega não encontrada.');
    });
});

describe('DELETE /api/v2/acompanhamento-especial/entregas/{id}', function () {

    test('desmarca sem alterar a categoria associada', function () {
        $this->actingAs($this->usuario, 'web');
        $entrega = acompEspCriarEntrega($this);

        $this->postJson('/api/__tests/v2/acompanhamento-especial/entregas/' . $entrega->id)
            ->assertStatus(201);

        $categoriaId = $this->postJson('/api/__tests/v2/acompanhamento-especial/categorias', [
            'nome' => 'Prioridade alta',
            'entrega_id' => $entrega->id,
        ])->assertStatus(201)->json('data.id');

        $this->deleteJson('/api/__tests/v2/acompanhamento-especial/entregas/' . $entrega->id)
            ->assertStatus(200)
            ->assertJsonPath('success', true);

        $this->assertDatabaseHas('acompanhamento_especial_entregas', [
            'usuario_id' => $this->usuario->id,
            'plano_entrega_entrega_id' => $entrega->id,
            'marcado' => 0,
            'categoria_id' => $categoriaId,
        ]);
    });

    test('retorna 404 quando a entrega não está marcada', function () {
        $this->actingAs($this->usuario, 'web');
        $entrega = acompEspCriarEntrega($this);

        $this->deleteJson('/api/__tests/v2/acompanhamento-especial/entregas/' . $entrega->id)
            ->assertStatus(404)
            ->assertJsonPath('error', 'Entrega não está no Acompanhamento Especial.');
    });
});

describe('POST /api/v2/acompanhamento-especial/entregas/{id} (remarcar)', function () {

    test('reaplica a marcação preservando a categoria anterior', function () {
        $this->actingAs($this->usuario, 'web');
        $entrega = acompEspCriarEntrega($this);

        $this->postJson('/api/__tests/v2/acompanhamento-especial/entregas/' . $entrega->id)
            ->assertStatus(201);

        $categoriaId = $this->postJson('/api/__tests/v2/acompanhamento-especial/categorias', [
            'nome' => 'Em acompanhamento',
            'entrega_id' => $entrega->id,
        ])->json('data.id');

        $this->deleteJson('/api/__tests/v2/acompanhamento-especial/entregas/' . $entrega->id)
            ->assertStatus(200);

        $response = $this->postJson('/api/__tests/v2/acompanhamento-especial/entregas/' . $entrega->id);

        $response->assertStatus(201)
            ->assertJsonPath('data.categoria_id', $categoriaId)
            ->assertJsonPath('data.marcado', true);

        $this->assertDatabaseHas('acompanhamento_especial_entregas', [
            'usuario_id' => $this->usuario->id,
            'plano_entrega_entrega_id' => $entrega->id,
            'marcado' => 1,
            'categoria_id' => $categoriaId,
        ]);
    });
});

// ── listagem ─────────────────────────────────────────────────────────

describe('GET /api/v2/acompanhamento-especial (happy path)', function () {

    test('retorna 200 sem entregas quando o usuário autenticado ainda não marcou nada', function () {
        $this->actingAs($this->usuario, 'web');

        $response = $this->getJson('/api/__tests/v2/acompanhamento-especial');

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.totalEntregas', 0);
    });

    test('lista apenas as entregas marcadas pelo usuário autenticado', function () {
        $this->actingAs($this->usuario, 'web');
        $entrega = acompEspCriarEntrega($this);

        $this->postJson('/api/__tests/v2/acompanhamento-especial/entregas/' . $entrega->id)
            ->assertStatus(201);

        $response = $this->getJson('/api/__tests/v2/acompanhamento-especial');

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.totalEntregas', 1);

        expect(acompEspIdsDasEntregas($response->json('data.grupos')))->toContain($entrega->id);
    });

    test('não lista marcação de outro usuário', function () {
        $entrega = acompEspCriarEntrega($this);

        $this->actingAs($this->usuario, 'web');
        $this->postJson('/api/__tests/v2/acompanhamento-especial/entregas/' . $entrega->id)
            ->assertStatus(201);

        $outroUsuario = Usuario::factory()->create();
        acompEspLotar($outroUsuario, $this->unidade);
        $this->actingAs($outroUsuario, 'web');

        $response = $this->getJson('/api/__tests/v2/acompanhamento-especial');

        $response->assertStatus(200)
            ->assertJsonPath('data.totalEntregas', 0);

        expect(acompEspIdsDasEntregas($response->json('data.grupos')))->not->toContain($entrega->id);
    });

    test('não lista entrega marcada em unidade sem atribuição do usuário', function () {
        $outraUnidade = Unidade::factory()->create();
        $entregaFora = acompEspCriarEntrega($this, $outraUnidade);

        $this->actingAs($this->usuario, 'web');
        $this->postJson('/api/__tests/v2/acompanhamento-especial/entregas/' . $entregaFora->id)
            ->assertStatus(201);

        $response = $this->getJson('/api/__tests/v2/acompanhamento-especial');

        $response->assertStatus(200)
            ->assertJsonPath('data.totalEntregas', 0);

        $this->assertDatabaseHas('acompanhamento_especial_entregas', [
            'usuario_id' => $this->usuario->id,
            'plano_entrega_entrega_id' => $entregaFora->id,
            'marcado' => 1,
        ]);
    });
});

describe('GET /api/v2/acompanhamento-especial/marcacoes', function () {

    test('retorna apenas os ids marcados pelo usuário autenticado', function () {
        $this->actingAs($this->usuario, 'web');
        $marcada = acompEspCriarEntrega($this);
        $naoMarcada = acompEspCriarEntrega($this);

        $this->postJson('/api/__tests/v2/acompanhamento-especial/entregas/' . $marcada->id)
            ->assertStatus(201);

        $response = $this->getJson(
            '/api/__tests/v2/acompanhamento-especial/marcacoes?entrega_ids[]=' . $marcada->id
            . '&entrega_ids[]=' . $naoMarcada->id
        );

        $response->assertStatus(200)
            ->assertJsonPath('success', true);

        expect($response->json('data.ids'))->toContain($marcada->id)
            ->and($response->json('data.ids'))->not->toContain($naoMarcada->id);
    });
});

// ── categorias ───────────────────────────────────────────────────────

describe('POST /api/v2/acompanhamento-especial/categorias', function () {

    test('cria categoria do usuário autenticado', function () {
        $this->actingAs($this->usuario, 'web');

        $response = $this->postJson('/api/__tests/v2/acompanhamento-especial/categorias', [
            'nome' => 'Crítico',
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.nome', 'Crítico');

        $this->assertDatabaseHas('acompanhamento_especial_categorias', [
            'usuario_id' => $this->usuario->id,
            'nome' => 'Crítico',
        ]);
    });

    test('retorna 422 quando o nome já existe para o mesmo usuário', function () {
        $this->actingAs($this->usuario, 'web');

        $this->postJson('/api/__tests/v2/acompanhamento-especial/categorias', ['nome' => 'Duplicada'])
            ->assertStatus(201);

        $this->postJson('/api/__tests/v2/acompanhamento-especial/categorias', ['nome' => 'Duplicada'])
            ->assertStatus(422)
            ->assertJsonPath('error', AcompanhamentoEspecialConstantes::MENSAGEM_CATEGORIA_DUPLICADA);
    });

    test('permite o mesmo nome de categoria para outro usuário', function () {
        $this->actingAs($this->usuario, 'web');
        $this->postJson('/api/__tests/v2/acompanhamento-especial/categorias', ['nome' => 'Compartilhado'])
            ->assertStatus(201);

        $outroUsuario = Usuario::factory()->create();
        $this->actingAs($outroUsuario, 'web');

        $this->postJson('/api/__tests/v2/acompanhamento-especial/categorias', ['nome' => 'Compartilhado'])
            ->assertStatus(201);
    });
});

describe('PUT /api/v2/acompanhamento-especial/entregas/{id}/categoria', function () {

    test('associa categoria à entrega marcada do usuário autenticado', function () {
        $this->actingAs($this->usuario, 'web');
        $entrega = acompEspCriarEntrega($this);

        $this->postJson('/api/__tests/v2/acompanhamento-especial/entregas/' . $entrega->id)
            ->assertStatus(201);

        $categoriaId = $this->postJson('/api/__tests/v2/acompanhamento-especial/categorias', [
            'nome' => 'Monitorar',
        ])->json('data.id');

        $this->putJson('/api/__tests/v2/acompanhamento-especial/entregas/' . $entrega->id . '/categoria', [
            'categoria_id' => $categoriaId,
        ])->assertStatus(200)
            ->assertJsonPath('data.categoria_id', $categoriaId);

        $index = $this->getJson('/api/__tests/v2/acompanhamento-especial')->json('data.grupos');
        $row = acompEspEntregaNoIndex($index, $entrega->id);

        expect($row)->not->toBeNull()
            ->and($row['categoria_id'])->toBe($categoriaId)
            ->and($row['categoria_nome'])->toBe('Monitorar');
    });
});

describe('DELETE /api/v2/acompanhamento-especial/categorias/{id}', function () {

    test('exclui categoria do usuário autenticado e dissocia a entrega', function () {
        $this->actingAs($this->usuario, 'web');
        $entrega = acompEspCriarEntrega($this);

        $this->postJson('/api/__tests/v2/acompanhamento-especial/entregas/' . $entrega->id)
            ->assertStatus(201);

        $categoriaId = $this->postJson('/api/__tests/v2/acompanhamento-especial/categorias', [
            'nome' => 'Temporária',
            'entrega_id' => $entrega->id,
        ])->json('data.id');

        $this->deleteJson('/api/__tests/v2/acompanhamento-especial/categorias/' . $categoriaId)
            ->assertStatus(200)
            ->assertJsonPath('success', true);

        expect(
            AcompanhamentoEspecialEntrega::query()
                ->where('usuario_id', $this->usuario->id)
                ->where('plano_entrega_entrega_id', $entrega->id)
                ->value('categoria_id')
        )->toBeNull();
    });

    test('não permite excluir categoria de outro usuário', function () {
        $this->actingAs($this->usuario, 'web');
        $categoriaId = $this->postJson('/api/__tests/v2/acompanhamento-especial/categorias', [
            'nome' => 'Privada',
        ])->json('data.id');

        $outroUsuario = Usuario::factory()->create();
        $this->actingAs($outroUsuario, 'web');

        $this->deleteJson('/api/__tests/v2/acompanhamento-especial/categorias/' . $categoriaId)
            ->assertStatus(404)
            ->assertJsonPath('error', 'Categoria de Acompanhamento não encontrada.');
    });
});

describe('exclusão de entrega remove marcações de Acompanhamento Especial', function () {

    test('apaga as marcações de todos os usuários ao excluir a entrega', function () {
        $entrega = acompEspCriarEntrega($this);
        $outroUsuario = Usuario::factory()->create();
        acompEspLotar($outroUsuario, $this->unidade);

        AcompanhamentoEspecialEntrega::query()->create([
            'usuario_id' => $this->usuario->id,
            'plano_entrega_entrega_id' => $entrega->id,
            'marcado' => true,
        ]);
        AcompanhamentoEspecialEntrega::query()->create([
            'usuario_id' => $outroUsuario->id,
            'plano_entrega_entrega_id' => $entrega->id,
            'marcado' => true,
        ]);

        $entrega->deleteCascade();

        $this->assertDatabaseMissing('acompanhamento_especial_entregas', [
            'plano_entrega_entrega_id' => $entrega->id,
        ]);
        $this->assertSoftDeleted('planos_entregas_entregas', [
            'id' => $entrega->id,
        ]);
    });

    test('não apaga marcação de outra entrega', function () {
        $entregaExcluida = acompEspCriarEntrega($this);
        $entregaMantida = acompEspCriarEntrega($this);

        AcompanhamentoEspecialEntrega::query()->create([
            'usuario_id' => $this->usuario->id,
            'plano_entrega_entrega_id' => $entregaExcluida->id,
            'marcado' => true,
        ]);
        AcompanhamentoEspecialEntrega::query()->create([
            'usuario_id' => $this->usuario->id,
            'plano_entrega_entrega_id' => $entregaMantida->id,
            'marcado' => true,
        ]);

        $entregaExcluida->deleteCascade();

        $this->assertDatabaseMissing('acompanhamento_especial_entregas', [
            'plano_entrega_entrega_id' => $entregaExcluida->id,
        ]);
        $this->assertDatabaseHas('acompanhamento_especial_entregas', [
            'usuario_id' => $this->usuario->id,
            'plano_entrega_entrega_id' => $entregaMantida->id,
            'marcado' => 1,
        ]);
    });
});
