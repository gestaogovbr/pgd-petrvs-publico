<?php

namespace Tests\IntegrationTenant\V2\PlanoEntrega;

use App\Models\PlanoEntrega;
use App\Models\PlanoEntregaEntrega;
use App\Models\PlanoEntregaEntregaVinculo;
use App\Services\PlanoEntregaEntregaService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\DatabaseTenantTestCase;

/**
 * #2495: caracterização da hierarquia via repositório — o pai da DONA não pode ser
 * a própria entrega (bug do lookup antigo em rows shape B), e o pai da entrega
 * apontada por uma dona subordinada é a própria dona (representação invertida).
 */
test('construirHierarquia usa o repositório: pai correto em ambas as representações', function () {
    $plano = PlanoEntrega::factory()->create();
    $dona = PlanoEntregaEntrega::factory()->forPlanoEntrega($plano)->create();
    $superior = PlanoEntregaEntrega::factory()->forPlanoEntrega($plano)->create();
    $subordinada = PlanoEntregaEntrega::factory()->forPlanoEntrega($plano)->create();

    // Shape A (hierarquia): dona filha aponta para o pai (SUPERIOR).
    criarVinculoDirecao($dona->id, $superior->id, 'SUPERIOR');
    // Shape B (modal): dona aponta para entrega de unidade subordinada (SUBORDINADA).
    criarVinculoDirecao($dona->id, $subordinada->id, 'SUBORDINADA');

    /** @var PlanoEntregaEntregaService $service */
    $service = app(PlanoEntregaEntregaService::class);

    // Pai da DONA: deve ser a superior, nunca a própria dona (shape B não confunde).
    $hierarquiaDona = $service->hierarquia(['entrega_id' => $dona->id]);
    expect($hierarquiaDona['pai'])->not->toBeNull()
        ->and($hierarquiaDona['pai']->id)->toBe($superior->id)
        ->and($hierarquiaDona['pai']->id)->not->toBe($dona->id)
        // Filha subordinada na árvore.
        ->and(collect($hierarquiaDona['filhos'])->pluck('id'))->toContain($subordinada->id);

    // Pai da VINCULADA (representação invertida): a dona é superior a ela.
    $hierarquiaSubordinada = $service->hierarquia(['entrega_id' => $subordinada->id]);
    expect($hierarquiaSubordinada['pai'])->not->toBeNull()
        ->and($hierarquiaSubordinada['pai']->id)->toBe($dona->id)
        // E a subordinada não deve ter a própria entrega como pai.
        ->and($hierarquiaSubordinada['pai']->id)->not->toBe($subordinada->id);
});

/**
 * Cria o vínculo na tabela de junção com a direção informada.
 */
function criarVinculoDirecao(string $entregaId, string $entregaVinculadaId, string $direcao): PlanoEntregaEntregaVinculo
{
    return PlanoEntregaEntregaVinculo::query()->create([
        'id' => (string) Str::uuid(),
        'entrega_id' => $entregaId,
        'entrega_vinculada_id' => $entregaVinculadaId,
        'direcao' => $direcao,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}
