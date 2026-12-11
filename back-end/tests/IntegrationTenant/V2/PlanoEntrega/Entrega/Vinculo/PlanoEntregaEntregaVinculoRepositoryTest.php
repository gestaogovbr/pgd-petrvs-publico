<?php

namespace Tests\IntegrationTenant\V2\PlanoEntrega\Entrega\Vinculo;

use App\Models\PlanoEntrega;
use App\Models\PlanoEntregaEntrega;
use App\Models\PlanoEntregaEntregaVinculo;
use App\Repository\PlanoEntregaEntregaVinculoRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\DatabaseTenantTestCase;

/**
 * #2495: leitura das entregas superiores/subordinadas na tabela
 * planos_entregas_entregas_vinculos, cobrindo as duas representações de
 * hierarquia (shape A: dona filha aponta para pai; shape B: dona aponta para
 * entrega de unidade subordinada) e a direção persistida.
 */
test('listarEntregaSuperiorIds e listarEntregaSubordinadaIds cobrem as duas representações', function () {
    $plano = PlanoEntrega::factory()->create();
    $dona = PlanoEntregaEntrega::factory()->forPlanoEntrega($plano)->create();
    $superior = PlanoEntregaEntrega::factory()->forPlanoEntrega($plano)->create();
    $subordinada = PlanoEntregaEntrega::factory()->forPlanoEntrega($plano)->create();

    // Shape A (hierarquia): dona filha aponta para o pai com direcao SUPERIOR.
    criarVinculo($dona->id, $superior->id, 'SUPERIOR');
    // Shape B (modal): dona aponta para entrega de unidade subordinada com direcao SUBORDINADA.
    criarVinculo($dona->id, $subordinada->id, 'SUBORDINADA');

    $repo = app(PlanoEntregaEntregaVinculoRepository::class);

    expect($repo->listarEntregaSuperiorIds($dona->id))->toBe([$superior->id])
        ->and($repo->listarEntregaSubordinadaIds($dona->id))->toBe([$subordinada->id]);
});

test('listarEntregaSuperiorIds resolve o outro lado quando a entrega é a vinculada (shape B invertido)', function () {
    $plano = PlanoEntrega::factory()->create();
    $pai = PlanoEntregaEntrega::factory()->forPlanoEntrega($plano)->create();
    $donaSubordinada = PlanoEntregaEntrega::factory()->forPlanoEntrega($plano)->create();

    // Row onde o pai é a vinculada de uma dona cujo lado oposto é superior a ele.
    criarVinculo($donaSubordinada->id, $pai->id, 'SUBORDINADA');

    $repo = app(PlanoEntregaEntregaVinculoRepository::class);

    expect($repo->listarEntregaSuperiorIds($pai->id))->toBe([$donaSubordinada->id])
        ->and($repo->listarEntregaSubordinadaIds($pai->id))->toBe([]);
});

test('listarEntregaSuperiorIds e listarEntregaSubordinadaIds deduplicam e ignoram soft-deletes', function () {
    $plano = PlanoEntrega::factory()->create();
    $dona = PlanoEntregaEntrega::factory()->forPlanoEntrega($plano)->create();
    $superior = PlanoEntregaEntrega::factory()->forPlanoEntrega($plano)->create();

    // Duplicata ativa + duplicata soft-deletada: a ativa vale, a removida não entra.
    criarVinculo($dona->id, $superior->id, 'SUPERIOR');
    criarVinculo($dona->id, $superior->id, 'SUPERIOR', softDeletado: true);

    $repo = app(PlanoEntregaEntregaVinculoRepository::class);

    expect($repo->listarEntregaSuperiorIds($dona->id))->toBe([$superior->id])
        ->and($repo->listarEntregaSubordinadaIds($superior->id))->toBe([$dona->id]);
});

test('listarEntregaSuperiorIds ordena por created_at', function () {
    $plano = PlanoEntrega::factory()->create();
    $dona = PlanoEntregaEntrega::factory()->forPlanoEntrega($plano)->create();
    $paiMaisAntigo = PlanoEntregaEntrega::factory()->forPlanoEntrega($plano)->create();
    $paiMaisNovo = PlanoEntregaEntrega::factory()->forPlanoEntrega($plano)->create();

    criarVinculo($dona->id, $paiMaisNovo->id, 'SUPERIOR', createdAgo: 60);
    criarVinculo($dona->id, $paiMaisAntigo->id, 'SUPERIOR', createdAgo: 120);

    $repo = app(PlanoEntregaEntregaVinculoRepository::class);

    expect($repo->listarEntregaSuperiorIds($dona->id))->toBe([$paiMaisAntigo->id, $paiMaisNovo->id]);
});

test('direcoes MESMA_UNIDADE e INDEFINIDA não contam como superior nem subordinada', function () {
    $plano = PlanoEntrega::factory()->create();
    $dona = PlanoEntregaEntrega::factory()->forPlanoEntrega($plano)->create();
    $mesmaUnidade = PlanoEntregaEntrega::factory()->forPlanoEntrega($plano)->create();
    $indefinida = PlanoEntregaEntrega::factory()->forPlanoEntrega($plano)->create();

    criarVinculo($dona->id, $mesmaUnidade->id, 'MESMA_UNIDADE');
    criarVinculo($dona->id, $indefinida->id, 'INDEFINIDA');

    $repo = app(PlanoEntregaEntregaVinculoRepository::class);

    expect($repo->listarEntregaSuperiorIds($dona->id))->toBe([])
        ->and($repo->listarEntregaSubordinadaIds($dona->id))->toBe([]);
});

test('entrega sem vínculos devolve listas vazias', function () {
    $plano = PlanoEntrega::factory()->create();
    $isolada = PlanoEntregaEntrega::factory()->forPlanoEntrega($plano)->create();
    $outra = PlanoEntregaEntrega::factory()->forPlanoEntrega($plano)->create();

    criarVinculo($outra->id, $isolada->id, 'MESMA_UNIDADE');

    $repo = app(PlanoEntregaEntregaVinculoRepository::class);

    expect($repo->listarEntregaSuperiorIds($isolada->id))->toBe([])
        ->and($repo->listarEntregaSubordinadaIds($isolada->id))->toBe([]);
});

/**
 * Cria o vínculo na tabela de junção com a direção informada. forceFill é necessário
 * porque created_at/updated_at não fazem parte do $fillable do model (o mass
 * assignment descartaria os valores e o ORDER BY created_at ficaria não determinístico).
 */
function criarVinculo(string $entregaId, string $entregaVinculadaId, string $direcao, bool $softDeletado = false, int $createdAgo = 0): PlanoEntregaEntregaVinculo
{
    $vinculo = (new PlanoEntregaEntregaVinculo())->forceFill([
        'id' => (string) Str::uuid(),
        'entrega_id' => $entregaId,
        'entrega_vinculada_id' => $entregaVinculadaId,
        'direcao' => $direcao,
        'created_at' => now()->subSeconds($createdAgo),
        'updated_at' => now()->subSeconds($createdAgo),
        'deleted_at' => $softDeletado ? now() : null,
    ]);
    $vinculo->save();

    return $vinculo;
}
