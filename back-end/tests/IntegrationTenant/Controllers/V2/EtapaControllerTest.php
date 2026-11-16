<?php

use App\Models\PlanoEntrega;
use App\Models\PlanoEntregaEntrega;
use App\Models\Unidade;
use App\Models\UnidadeIntegrante;
use App\Models\UnidadeIntegranteAtribuicao;
use App\Models\Usuario;
use App\V2\PlanoEntrega\Entrega\Etapa\EtapaController;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

uses()->group('etapa-e2e');

beforeEach(function () {
    Route::middleware(['api'])->prefix('api/__tests/v2/pe/{planoEntregaId}/entrega/{entregaId}/etapas')->group(function () {
        Route::get('/', [EtapaController::class, 'index']);
        Route::patch('/', [EtapaController::class, 'sincronizar']);
    });

    $this->gestor = Usuario::factory()->create();
    $this->plano = PlanoEntrega::factory()->create();
    $this->unidade = Unidade::query()->findOrFail($this->plano->unidade_id);

    $this->entrega = PlanoEntregaEntrega::factory()
        ->forPlanoEntrega($this->plano)
        ->create(['meta' => ['quantitativo' => 10], 'checklist' => []]);

    etapaTornarGestor($this->gestor, $this->unidade);
});

afterEach(fn () => Mockery::close());

function etapaUrl(string $planoId, string $entregaId): string
{
    return "/api/__tests/v2/pe/{$planoId}/entrega/{$entregaId}/etapas";
}

function etapaTornarGestor(Usuario $usuario, Unidade $unidade): void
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

test('GET etapas retorna lista vazia quando não há checklist', function () {
    $this->actingAs($this->gestor);

    $resp = $this->getJson(etapaUrl($this->plano->id, $this->entrega->id));

    $resp->assertOk()->assertJsonPath('success', true);
    expect($resp->json('data'))->toBe([]);
});

test('PATCH etapas persiste o to-do list na entrega (RN42-44)', function () {
    $this->actingAs($this->gestor);

    $resp = $this->patchJson(etapaUrl($this->plano->id, $this->entrega->id), [
        'etapas' => [
            ['texto' => 'Levantar requisitos', 'checked' => false],
            ['texto' => 'Fazer protótipo', 'checked' => true],
        ],
    ]);

    $resp->assertOk()->assertJsonCount(2, 'data');
    // RN42-44: cada etapa ganha id (gerado), texto e checked.
    expect($resp->json('data.0.texto'))->toBe('Levantar requisitos')
        ->and($resp->json('data.0.id'))->not->toBeEmpty()
        ->and($resp->json('data.1.checked'))->toBeTrue();

    $this->entrega->refresh();
    $textos = collect($this->entrega->checklist)->map(fn ($e) => (array) $e)->pluck('texto')->all();
    expect($textos)->toBe(['Levantar requisitos', 'Fazer protótipo']);
});

test('PATCH preserva o id ao editar/reordenar (RN43)', function () {
    $this->actingAs($this->gestor);
    $this->entrega->checklist = [
        ['id' => 'etapa-1', 'texto' => 'Original', 'checked' => false],
    ];
    $this->entrega->save();

    $resp = $this->patchJson(etapaUrl($this->plano->id, $this->entrega->id), [
        'etapas' => [['id' => 'etapa-1', 'texto' => 'Editada', 'checked' => true]],
    ]);

    $resp->assertOk();
    expect($resp->json('data.0.id'))->toBe('etapa-1')
        ->and($resp->json('data.0.texto'))->toBe('Editada')
        ->and($resp->json('data.0.checked'))->toBeTrue();
});

test('PATCH etapas retorna 403 para usuário sem gestão (RN04)', function () {
    $semGestao = Usuario::factory()->create();
    $this->actingAs($semGestao);

    $resp = $this->patchJson(etapaUrl($this->plano->id, $this->entrega->id), [
        'etapas' => [['texto' => 'X', 'checked' => false]],
    ]);

    $resp->assertStatus(403);
});

test('PATCH etapas com texto acima de 150 chars retorna 422 (RN42)', function () {
    $this->actingAs($this->gestor);

    $resp = $this->patchJson(etapaUrl($this->plano->id, $this->entrega->id), [
        'etapas' => [['texto' => str_repeat('a', 151), 'checked' => false]],
    ]);

    $resp->assertStatus(422);
});

test('PATCH etapas com lista vazia limpa as etapas', function () {
    $this->actingAs($this->gestor);
    $this->entrega->checklist = [['id' => 'etapa-1', 'texto' => 'X', 'checked' => false]];
    $this->entrega->save();

    $resp = $this->patchJson(etapaUrl($this->plano->id, $this->entrega->id), ['etapas' => []]);

    $resp->assertOk()->assertJsonCount(0, 'data');
    $this->entrega->refresh();
    expect($this->entrega->checklist)->toBe([]);
});
