<?php

use App\Models\EixoTematico;
use App\Models\Planejamento;
use App\Models\PlanejamentoObjetivo;
use App\Models\PlanoEntrega;
use App\Models\PlanoEntregaEntrega;
use App\Models\PlanoEntregaEntregaObjetivo;
use App\Models\Unidade;
use App\Models\UnidadeIntegrante;
use App\Models\UnidadeIntegranteAtribuicao;
use App\Models\Usuario;
use App\V2\PlanoEntrega\Entrega\Vinculo\VinculoController;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

uses()->group('vinculo-e2e');

beforeEach(function () {
    if (! Schema::connection('tenant')->hasTable('planos_entregas_entregas_vinculos')) {
        $this->artisan('migrate', [
            '--path' => 'database/migrations/tenant/2026_10_07_120000_create_planos_entregas_entregas_vinculos_table.php',
            '--database' => 'tenant',
            '--force' => true,
        ]);
    }

    // Rotas de teste registradas por URL (sem nome) para evitar estado residual de nomes.
    Route::middleware(['api'])->prefix('api/__tests/v2/pe/{planoEntregaId}/entrega/{entregaId}/vinculos')->group(function () {
        Route::get('/', [VinculoController::class, 'index']);
        Route::get('/navegacao', [VinculoController::class, 'navegacao']);
        Route::patch('/planejamento', [VinculoController::class, 'sincronizarPlanejamento']);
        Route::patch('/cadeia-valor', [VinculoController::class, 'sincronizarCadeiaValor']);
        Route::patch('/entregas', [VinculoController::class, 'sincronizarEntregas']);
    });

    $this->gestor = Usuario::factory()->create();
    $this->plano = PlanoEntrega::factory()->create();
    $this->unidade = Unidade::query()->findOrFail($this->plano->unidade_id);
    $this->entidadeId = $this->unidade->entidade_id;

    $this->entrega = PlanoEntregaEntrega::factory()
        ->forPlanoEntrega($this->plano)
        ->create(['meta' => ['quantitativo' => 10]]);

    vinculoTornarGestor($this->gestor, $this->unidade);
});

afterEach(fn () => Mockery::close());

function vinculoUrl(string $planoId, string $entregaId, string $sufixo = ''): string
{
    return "/api/__tests/v2/pe/{$planoId}/entrega/{$entregaId}/vinculos{$sufixo}";
}

function vinculoTornarGestor(Usuario $usuario, Unidade $unidade): void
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

function vinculoCriarPlanejamento(string $entidadeId, string $nome = 'Planejamento'): Planejamento
{
    $unidade = Unidade::factory()->create(['entidade_id' => $entidadeId]);

    return Planejamento::query()->create([
        'id' => Str::uuid()->toString(),
        'data_inicio' => now(),
        'data_fim' => now()->addYear(),
        'nome' => $nome,
        'missao' => 'm',
        'visao' => 'v',
        'valores' => [],
        'entidade_id' => $entidadeId,
        'unidade_id' => $unidade->id,
    ]);
}

function vinculoCriarObjetivo(string $planejamentoId, string $nome, ?string $superiorId = null): PlanejamentoObjetivo
{
    $eixo = EixoTematico::query()->create([
        'id' => Str::uuid()->toString(),
        'nome' => 'Eixo',
        'icone' => 'fa',
        'cor' => '#fff',
    ]);

    return PlanejamentoObjetivo::query()->create([
        'id' => Str::uuid()->toString(),
        'nome' => $nome,
        'fundamentacao' => 'f',
        'sequencia' => 1,
        'eixo_tematico_id' => $eixo->id,
        'objetivo_superior_id' => $superiorId,
        'planejamento_id' => $planejamentoId,
        'integra_okr' => 0,
    ]);
}

test('GET vinculos retorna as 4 seções vazias', function () {
    $this->actingAs($this->gestor);

    $resp = $this->getJson(vinculoUrl($this->plano->id, $this->entrega->id));

    $resp->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonStructure(['data' => ['PLANEJAMENTO', 'CADEIA_VALOR', 'ENTREGA_SUPERIOR', 'ENTREGA_SUBORDINADA']]);

    expect($resp->json('data.PLANEJAMENTO'))->toBe([]);
});

test('navegacao de Planejamento lista planejamentos como ponto de partida (RN28)', function () {
    $this->actingAs($this->gestor);

    $planejamento = vinculoCriarPlanejamento($this->entidadeId);

    $resp = $this->getJson(vinculoUrl($this->plano->id, $this->entrega->id, '/navegacao').'?tipo=PLANEJAMENTO');

    $resp->assertOk();
    $alvo = collect($resp->json('data'))->firstWhere('id', $planejamento->id);

    expect($alvo)->not->toBeNull()
        ->and($alvo['selecionavel'])->toBeFalse();
});

test('PATCH planejamento persiste a inclusão do vínculo (RN11/RN20)', function () {
    $this->actingAs($this->gestor);

    $planejamento = vinculoCriarPlanejamento($this->entidadeId);
    $objetivo = vinculoCriarObjetivo($planejamento->id, 'Objetivo Alfa');

    $resp = $this->patchJson(vinculoUrl($this->plano->id, $this->entrega->id, '/planejamento'), ['ids' => [$objetivo->id]]);

    $resp->assertOk()->assertJsonPath('data.incluidos', 1);

    $this->assertDatabaseHas('planos_entregas_entregas_objetivos', [
        'entrega_id' => $this->entrega->id,
        'planejamento_objetivo_id' => $objetivo->id,
    ]);
});

test('PATCH planejamento com lista vazia remove (soft-delete) o vínculo existente (RN56)', function () {
    $this->actingAs($this->gestor);

    $planejamento = vinculoCriarPlanejamento($this->entidadeId);
    $objetivo = vinculoCriarObjetivo($planejamento->id, 'Objetivo Beta');

    PlanoEntregaEntregaObjetivo::query()->create([
        'id' => Str::uuid()->toString(),
        'entrega_id' => $this->entrega->id,
        'planejamento_objetivo_id' => $objetivo->id,
    ]);

    $resp = $this->patchJson(vinculoUrl($this->plano->id, $this->entrega->id, '/planejamento'), ['ids' => []]);

    $resp->assertOk()->assertJsonPath('data.removidos', 1);

    $this->assertSoftDeleted('planos_entregas_entregas_objetivos', [
        'entrega_id' => $this->entrega->id,
        'planejamento_objetivo_id' => $objetivo->id,
    ]);
});

test('PATCH planejamento retorna 403 para usuário sem gestão (RN04)', function () {
    $semGestao = Usuario::factory()->create();
    $this->actingAs($semGestao);

    $planejamento = vinculoCriarPlanejamento($this->entidadeId);
    $objetivo = vinculoCriarObjetivo($planejamento->id, 'Objetivo Gama');

    $resp = $this->patchJson(vinculoUrl($this->plano->id, $this->entrega->id, '/planejamento'), ['ids' => [$objetivo->id]]);

    $resp->assertStatus(403);
});

test('PATCH planejamento com id inexistente retorna 422 (regra de negócio)', function () {
    $this->actingAs($this->gestor);

    $resp = $this->patchJson(vinculoUrl($this->plano->id, $this->entrega->id, '/planejamento'), ['ids' => [Str::uuid()->toString()]]);

    $resp->assertStatus(422);
});

test('PATCH planejamento com payload inválido retorna 422 (input malformado)', function () {
    $this->actingAs($this->gestor);

    $resp = $this->patchJson(vinculoUrl($this->plano->id, $this->entrega->id, '/planejamento'), ['ids' => 'nao-array']);

    $resp->assertStatus(422);
});

test('GET vinculos reflete o encadeamento hierárquico do objetivo (RN48)', function () {
    $this->actingAs($this->gestor);

    $planejamento = vinculoCriarPlanejamento($this->entidadeId, 'Planejamento 2026');
    $pai = vinculoCriarObjetivo($planejamento->id, 'Objetivo Pai');
    $filho = vinculoCriarObjetivo($planejamento->id, 'Objetivo Filho', $pai->id);

    PlanoEntregaEntregaObjetivo::query()->create([
        'id' => Str::uuid()->toString(),
        'entrega_id' => $this->entrega->id,
        'planejamento_objetivo_id' => $filho->id,
    ]);

    $resp = $this->getJson(vinculoUrl($this->plano->id, $this->entrega->id));

    $resp->assertOk();
    $item = $resp->json('data.PLANEJAMENTO.0');

    expect($item['nome'])->toBe('Objetivo Filho')
        ->and($item['cadeia'])->toBe(['Planejamento 2026', 'Objetivo Pai', 'Objetivo Filho']);
});
