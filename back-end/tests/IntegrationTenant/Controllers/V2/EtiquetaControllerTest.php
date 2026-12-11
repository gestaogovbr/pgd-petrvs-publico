<?php

use App\Models\PlanoEntrega;
use App\Models\PlanoEntregaEntrega;
use App\Models\Unidade;
use App\Models\UnidadeIntegrante;
use App\Models\UnidadeIntegranteAtribuicao;
use App\Models\Usuario;
use App\V2\PlanoEntrega\Entrega\Etiqueta\EtiquetaController;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

uses()->group('etiqueta-e2e');

beforeEach(function () {
    Route::middleware(['api'])->prefix('api/__tests/v2/pe/{planoEntregaId}/entrega/{entregaId}/etiquetas')->group(function () {
        Route::get('/disponiveis', [EtiquetaController::class, 'disponiveis']);
        Route::patch('/', [EtiquetaController::class, 'sincronizar']);
    });

    $this->gestor = Usuario::factory()->create();
    $this->plano = PlanoEntrega::factory()->create();
    $this->unidade = Unidade::query()->findOrFail($this->plano->unidade_id);
    $this->unidade->etiquetas = [['key' => 'cat1', 'value' => 'Catálogo 1', 'color' => '#111', 'icon' => null]];
    $this->unidade->save();

    $this->entrega = PlanoEntregaEntrega::factory()
        ->forPlanoEntrega($this->plano)
        ->create(['meta' => ['quantitativo' => 10], 'etiquetas' => []]);

    etiquetaTornarGestor($this->gestor, $this->unidade);
});

afterEach(fn () => Mockery::close());

function etiquetaUrl(string $planoId, string $entregaId, string $sufixo = ''): string
{
    return "/api/__tests/v2/pe/{$planoId}/entrega/{$entregaId}/etiquetas{$sufixo}";
}

function etiquetaTornarGestor(Usuario $usuario, Unidade $unidade): void
{
    $vinculo = UnidadeIntegrante::query()->create([
        'id' => Str::uuid()->toString(),
        'unidade_id' => $unidade->id,
        'usuario_id' => $usuario->id,
    ]);
    UnidadeIntegranteAtribuicao::query()->create([
        'id' => Str::uuid()->toString(),
        'atribuicao' => 'GESTOR',
        'unidade_integrante_id' => $vinculo->id,
    ]);
}

test('GET disponiveis lista o catálogo da unidade (RN41)', function () {
    $this->actingAs($this->gestor);

    $resp = $this->getJson(etiquetaUrl($this->plano->id, $this->entrega->id, '/disponiveis'));

    $resp->assertOk()->assertJsonPath('success', true);
    $keys = collect($resp->json('data.disponiveis'))->pluck('key')->all();
    expect($keys)->toContain('cat1')
        ->and($resp->json('data.aplicadas'))->toBe([]);
});

test('PATCH etiquetas persiste o conjunto na entrega', function () {
    $this->actingAs($this->gestor);

    $resp = $this->patchJson(etiquetaUrl($this->plano->id, $this->entrega->id), [
        'etiquetas' => [['key' => 'cat1', 'value' => 'Catálogo 1', 'color' => '#111', 'icon' => null]],
    ]);

    $resp->assertOk()->assertJsonCount(1, 'data');

    $this->entrega->refresh();
    $keys = collect($this->entrega->etiquetas)->map(fn ($e) => (array) $e)->pluck('key')->all();
    expect($keys)->toBe(['cat1']);
});

test('PATCH com etiqueta nova a incorpora ao catálogo da unidade (RN41 criação)', function () {
    $this->actingAs($this->gestor);

    $resp = $this->patchJson(etiquetaUrl($this->plano->id, $this->entrega->id), [
        'etiquetas' => [
            ['key' => 'cat1', 'value' => 'Catálogo 1', 'color' => '#111', 'icon' => null],
            ['key' => 'nova', 'value' => 'Nova Etiqueta', 'color' => '#222', 'icon' => 'fa-tag'],
        ],
    ]);

    $resp->assertOk();

    $this->unidade->refresh();
    $catalogoKeys = collect($this->unidade->etiquetas)->map(fn ($e) => (array) $e)->pluck('key')->all();
    expect($catalogoKeys)->toContain('cat1')->toContain('nova');
});

test('PATCH etiquetas retorna 403 para usuário sem gestão (RN04)', function () {
    $semGestao = Usuario::factory()->create();
    $this->actingAs($semGestao);

    $resp = $this->patchJson(etiquetaUrl($this->plano->id, $this->entrega->id), [
        'etiquetas' => [['key' => 'cat1', 'value' => 'Catálogo 1', 'color' => null, 'icon' => null]],
    ]);

    $resp->assertStatus(403);
});

test('PATCH etiquetas com payload inválido retorna 422 (value ausente)', function () {
    $this->actingAs($this->gestor);

    $resp = $this->patchJson(etiquetaUrl($this->plano->id, $this->entrega->id), [
        'etiquetas' => [['key' => 'x']],
    ]);

    $resp->assertStatus(422);
});

test('PATCH etiquetas com lista vazia limpa as etiquetas da entrega', function () {
    $this->actingAs($this->gestor);
    $this->entrega->etiquetas = [['key' => 'cat1', 'value' => 'Catálogo 1', 'color' => null, 'icon' => null]];
    $this->entrega->save();

    $resp = $this->patchJson(etiquetaUrl($this->plano->id, $this->entrega->id), ['etiquetas' => []]);

    $resp->assertOk()->assertJsonCount(0, 'data');
    $this->entrega->refresh();
    expect($this->entrega->etiquetas)->toBe([]);
});
