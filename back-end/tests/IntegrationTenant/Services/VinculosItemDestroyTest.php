<?php

declare(strict_types=1);

use App\Models\CadeiaValor;
use App\Models\CadeiaValorProcesso;
use App\Models\Entidade;
use App\Models\EixoTematico;
use App\Models\PlanoEntrega;
use App\Models\PlanoEntregaEntrega;
use App\Models\PlanoEntregaEntregaObjetivo;
use App\Models\PlanoEntregaEntregaProcesso;
use App\Models\Planejamento;
use App\Models\PlanejamentoObjetivo;
use App\Models\Programa;
use App\Models\Unidade;
use App\Services\CadeiaValorProcessoService;
use App\Services\PlanejamentoObjetivoService;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Str;

/**
 * #2495 RN57/RN58: na exclusão de um Item do Planejamento Institucional ou da
 * Cadeia de Valor, os vínculos dele (e de seus descendentes) com entregas são
 * removidos automaticamente — as entregas em si permanecem cadastradas.
 */

function vinculosItemCriarEixo(): EixoTematico
{
    return EixoTematico::create([
        'id' => Str::uuid()->toString(),
        'nome' => 'Eixo Teste',
        'icone' => 'bi bi-star',
        'cor' => '#000000',
    ]);
}

/** @return array{0: Planejamento, 1: Unidade} */
function vinculosItemCriarEstruturaPlanejamento(): array
{
    $entidade = Entidade::factory()->create();
    $unidade = Unidade::factory()->create(['entidade_id' => $entidade->id]);
    $planejamento = Planejamento::create([
        'id' => Str::uuid()->toString(),
        'nome' => 'Planejamento Vínculos',
        'missao' => 'Missão teste',
        'visao' => 'Visão teste',
        'data_inicio' => now(),
        'data_fim' => now()->addYear(),
        'valores' => '[]',
        'entidade_id' => $entidade->id,
        'unidade_id' => $unidade->id,
    ]);

    return [$planejamento, $unidade];
}

function vinculosItemCriarEntregaDeExemplo(Unidade $unidade): PlanoEntregaEntrega
{
    $programa = Programa::factory()->create(['unidade_id' => $unidade->id]);
    $plano = PlanoEntrega::factory()->create([
        'unidade_id' => $unidade->id,
        'programa_id' => $programa->id,
    ]);

    return PlanoEntregaEntrega::factory()->forPlanoEntrega($plano)->create();
}

beforeEach(function () {
    Bus::fake();
    $this->objetivoService = app(PlanejamentoObjetivoService::class);
    $this->processoService = app(CadeiaValorProcessoService::class);
});

describe('RN58 — exclusão de Item do Planejamento Institucional', function () {
    it('remove os vínculos do objetivo e dos descendentes com entregas; a entrega permanece', function () {
        [$planejamento, $unidade] = vinculosItemCriarEstruturaPlanejamento();
        $eixo = vinculosItemCriarEixo();

        $pai = PlanejamentoObjetivo::create([
            'id' => Str::uuid()->toString(),
            'nome' => 'Objetivo Pai',
            'fundamentacao' => 'f',
            'sequencia' => 0,
            'planejamento_id' => $planejamento->id,
            'eixo_tematico_id' => $eixo->id,
            'integra_okr' => 0,
        ]);
        $filho = PlanejamentoObjetivo::create([
            'id' => Str::uuid()->toString(),
            'nome' => 'Objetivo Filho',
            'fundamentacao' => 'f',
            'sequencia' => 1,
            'planejamento_id' => $planejamento->id,
            'eixo_tematico_id' => $eixo->id,
            'objetivo_superior_id' => $pai->id,
            'integra_okr' => 0,
        ]);

        $entrega = vinculosItemCriarEntregaDeExemplo($unidade);

        // Vínculos da entrega com o pai e com o filho.
        PlanoEntregaEntregaObjetivo::create([
            'id' => Str::uuid()->toString(),
            'entrega_id' => $entrega->id,
            'planejamento_objetivo_id' => $pai->id,
        ]);
        PlanoEntregaEntregaObjetivo::create([
            'id' => Str::uuid()->toString(),
            'entrega_id' => $entrega->id,
            'planejamento_objetivo_id' => $filho->id,
        ]);

        // Vínculo de OUTRA entrega com o mesmo pai: também é removido — RN58 vale
        // para o item, que deixou de existir.
        $outraEntrega = vinculosItemCriarEntregaDeExemplo($unidade);
        PlanoEntregaEntregaObjetivo::create([
            'id' => Str::uuid()->toString(),
            'entrega_id' => $outraEntrega->id,
            'planejamento_objetivo_id' => $pai->id,
        ]);

        $this->objetivoService->destroy($pai->id);

        // Os vínculos do item (e descendentes) foram soft-deleted...
        expect(PlanoEntregaEntregaObjetivo::where('planejamento_objetivo_id', $pai->id)->count())->toBe(0)
            ->and(PlanoEntregaEntregaObjetivo::where('planejamento_objetivo_id', $filho->id)->count())->toBe(0)
            ->and(PlanoEntregaEntregaObjetivo::withTrashed()->where('planejamento_objetivo_id', $pai->id)->count())->toBe(2)
            // ...e a entrega permanece cadastrada:
            ->and($entrega->fresh()->trashed())->toBeFalse();
    });
});

describe('RN57 — exclusão de Item da Cadeia de Valor', function () {
    it('remove os vínculos do processo e dos filhos com entregas; a entrega permanece', function () {
        $entidade = Entidade::factory()->create();
        $unidade = Unidade::factory()->create(['entidade_id' => $entidade->id]);
        $cadeia = CadeiaValor::create([
            'id' => Str::uuid()->toString(),
            'nome' => 'Cadeia Vínculos',
            'data_inicio' => now(),
            'data_fim' => now()->addYear(),
            'entidade_id' => $entidade->id,
        ]);

        $raiz = CadeiaValorProcesso::create([
            'id' => Str::uuid()->toString(),
            'nome' => 'Processo Raiz',
            'sequencia' => 0,
            'cadeia_valor_id' => $cadeia->id,
        ]);
        $filho = CadeiaValorProcesso::create([
            'id' => Str::uuid()->toString(),
            'nome' => 'Processo Filho',
            'sequencia' => 1,
            'cadeia_valor_id' => $cadeia->id,
            'processo_pai_id' => $raiz->id,
        ]);

        $entrega = vinculosItemCriarEntregaDeExemplo($unidade);

        PlanoEntregaEntregaProcesso::create([
            'id' => Str::uuid()->toString(),
            'entrega_id' => $entrega->id,
            'cadeia_processo_id' => $raiz->id,
        ]);
        PlanoEntregaEntregaProcesso::create([
            'id' => Str::uuid()->toString(),
            'entrega_id' => $entrega->id,
            'cadeia_processo_id' => $filho->id,
        ]);

        $this->processoService->destroy($raiz->id);

        expect(PlanoEntregaEntregaProcesso::where('cadeia_processo_id', $raiz->id)->count())->toBe(0)
            ->and(PlanoEntregaEntregaProcesso::where('cadeia_processo_id', $filho->id)->count())->toBe(0)
            ->and(PlanoEntregaEntregaProcesso::withTrashed()->where('cadeia_processo_id', $raiz->id)->count())->toBe(1)
            ->and($entrega->fresh()->trashed())->toBeFalse();
    });
});
