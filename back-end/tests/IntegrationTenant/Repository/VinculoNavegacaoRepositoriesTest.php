<?php

declare(strict_types=1);

use App\Models\CadeiaValor;
use App\Models\CadeiaValorProcesso;
use App\Models\Entidade;
use App\Models\EixoTematico;
use App\Models\Planejamento;
use App\Models\PlanejamentoObjetivo;
use App\Repository\CadeiaValor\Contracts\CadeiaValorReadRepositoryContract;
use App\Repository\Planejamento\Contracts\PlanejamentoReadRepositoryContract;
use App\Repository\PlanejamentoObjetivo\Contracts\PlanejamentoObjetivoReadRepositoryContract;
use App\V2\PlanoEntrega\Entrega\Vinculo\DTOs\PeriodoEntregaQueryDTO;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Str;

/**
 * #2495 RN24/RN26/RN30: queries de navegação de vínculos sobre dados tenant.
 *
 * - RN24: apenas Planejamentos com pelo menos 1 dia em comum com o período informado.
 * - RN26: a navegação por níveis segue a árvore do próprio planejamento
 *   (objetivo_pai_id), não o vínculo entre planejamentos (objetivo_superior_id).
 * - RN30: apenas Cadeias de Valor com pelo menos 1 dia em comum com o período.
 */

function vinculoNavCriarEixo(): EixoTematico
{
    return EixoTematico::create([
        'id' => Str::uuid()->toString(),
        'nome' => 'Eixo Teste',
        'icone' => 'bi bi-star',
        'cor' => '#000000',
    ]);
}

function vinculoNavCriarPlanejamento(string $nome, string $dataInicio, string $dataFim): Planejamento
{
    $entidade = Entidade::factory()->create();
    $unidade = \App\Models\Unidade::factory()->create(['entidade_id' => $entidade->id]);

    return Planejamento::create([
        'id' => Str::uuid()->toString(),
        'nome' => $nome,
        'missao' => 'Missão teste',
        'visao' => 'Visão teste',
        'data_inicio' => $dataInicio,
        'data_fim' => $dataFim,
        'valores' => '[]',
        'entidade_id' => $entidade->id,
        'unidade_id' => $unidade->id,
    ]);
}

function vinculoNavCriarObjetivo(string $planejamentoId, string $eixoId, string $nome, ?string $paiId = null): PlanejamentoObjetivo
{
    return PlanejamentoObjetivo::create([
        'id' => Str::uuid()->toString(),
        'nome' => $nome,
        'fundamentacao' => 'Fundamentação teste',
        'sequencia' => 0,
        'planejamento_id' => $planejamentoId,
        'eixo_tematico_id' => $eixoId,
        'objetivo_pai_id' => $paiId,
        'integra_okr' => 1,
    ]);
}

function vinculoNavCriarCadeiaValor(string $nome, string $dataInicio, string $dataFim): CadeiaValor
{
    return CadeiaValor::create([
        'id' => Str::uuid()->toString(),
        'nome' => $nome,
        'data_inicio' => $dataInicio,
        'data_fim' => $dataFim,
        'entidade_id' => Entidade::factory()->create()->id,
    ]);
}

beforeEach(function () {
    Bus::fake();
});

describe('PlanejamentoReadRepository — navegação de vínculos (RN24/RN26)', function () {
    beforeEach(function () {
        $this->planejamentoRepository = app(PlanejamentoReadRepositoryContract::class);
        $this->objetivoRepository = app(PlanejamentoObjetivoReadRepositoryContract::class);
    });

    it('lista apenas planejamentos com pelo menos 1 dia em comum com o período informado (RN24)', function () {
        // Vigente em parte do período consultado (01/01/2026 a 31/03/2026).
        $emComum = vinculoNavCriarPlanejamento('Planejamento Em Comum', '2025-12-01', '2026-02-28');
        // Termina antes do início do período consultado.
        vinculoNavCriarPlanejamento('Planejamento Anterior', '2023-01-01', '2025-12-31');
        // Começa depois do fim do período consultado.
        vinculoNavCriarPlanejamento('Planejamento Futuro', '2026-04-01', '2027-12-31');

        $itens = $this->planejamentoRepository->listarTodos(
            new PeriodoEntregaQueryDTO('2026-01-01 00:00:00', '2026-03-31 23:59:59'),
        );

        expect(array_column($itens, 'id'))->toBe([$emComum->id]);

        // Sem período, todos os planejamentos são listados (ordem alfabética).
        $todos = $this->planejamentoRepository->listarTodos(new PeriodoEntregaQueryDTO());
        expect($todos)->toHaveCount(3);
        expect(array_column($todos, 'nome'))->toBe([
            'Planejamento Anterior',
            'Planejamento Em Comum',
            'Planejamento Futuro',
        ]);
    });

    it('segue a árvore do planejamento por objetivo_pai_id, nível a nível (RN26)', function () {
        $eixo = vinculoNavCriarEixo();
        $planejamento = vinculoNavCriarPlanejamento('Planejamento Níveis', '2023-01-01', '2027-12-31');

        // RN26: 1º nível = objetivos raiz (objetivo_pai_id null).
        $oe1 = vinculoNavCriarObjetivo($planejamento->id, $eixo->id, 'OE 02 - Objetivo B');
        $oe2 = vinculoNavCriarObjetivo($planejamento->id, $eixo->id, 'OE 01 - Objetivo A');
        // 2º nível = iniciativas (objetivo_pai_id = OE).
        vinculoNavCriarObjetivo($planejamento->id, $eixo->id, 'Iniciativa B1', $oe1->id);
        vinculoNavCriarObjetivo($planejamento->id, $eixo->id, 'Iniciativa A1', $oe2->id);

        $raiz = $this->objetivoRepository->listarPorNivel($planejamento->id, null);

        expect(array_column($raiz, 'nome'))->toBe(['OE 01 - Objetivo A', 'OE 02 - Objetivo B']);
        expect(array_column($raiz, 'tem_filhos'))->toBe([true, true]);

        // RN26: 2º nível traz exclusivamente os filhos do item selecionado.
        $nivel2 = $this->objetivoRepository->listarPorNivel($planejamento->id, $oe1->id);

        expect(array_column($nivel2, 'nome'))->toBe(['Iniciativa B1']);
        expect(array_column($nivel2, 'tem_filhos'))->toBe([false]);
    });
});

describe('CadeiaValorReadRepository — navegação de vínculos (RN30/RN32)', function () {
    beforeEach(function () {
        $this->cadeiaValorRepository = app(CadeiaValorReadRepositoryContract::class);
    });

    it('lista apenas cadeias de valor com pelo menos 1 dia em comum com o período informado (RN30)', function () {
        // Vigente em parte do período consultado (01/01/2026 a 31/03/2026).
        $emComum = vinculoNavCriarCadeiaValor('Cadeia Em Comum', '2025-11-01', '2026-06-30');
        // Termina antes do início do período consultado.
        vinculoNavCriarCadeiaValor('Cadeia Anterior', '2024-01-01', '2025-10-31');

        $itens = $this->cadeiaValorRepository->listarCadeias(
            new PeriodoEntregaQueryDTO('2026-01-01 00:00:00', '2026-03-31 23:59:59'),
        );

        expect(array_column($itens, 'id'))->toBe([$emComum->id]);
        expect($this->cadeiaValorRepository->listarCadeias(new PeriodoEntregaQueryDTO()))->toHaveCount(2);
    });

    it('segue a árvore de processos por processo_pai_id, nível a nível (RN32)', function () {
        $cadeia = vinculoNavCriarCadeiaValor('Cadeia Níveis', '2024-01-01', '2027-12-31');

        $raiz = CadeiaValorProcesso::create([
            'id' => Str::uuid()->toString(),
            'nome' => 'Processo Raiz',
            'sequencia' => 0,
            'cadeia_valor_id' => $cadeia->id,
        ]);
        CadeiaValorProcesso::create([
            'id' => Str::uuid()->toString(),
            'nome' => 'Processo Filho',
            'sequencia' => 0,
            'cadeia_valor_id' => $cadeia->id,
            'processo_pai_id' => $raiz->id,
        ]);

        $nivel1 = $this->cadeiaValorRepository->listarProcessosPorNivel($cadeia->id, null);
        expect(array_column($nivel1, 'nome'))->toBe(['Processo Raiz']);
        expect(array_column($nivel1, 'tem_filhos'))->toBe([true]);

        $nivel2 = $this->cadeiaValorRepository->listarProcessosPorNivel($cadeia->id, $raiz->id);
        expect(array_column($nivel2, 'nome'))->toBe(['Processo Filho']);
    });
});
