<?php

namespace Tests\IntegrationTenant\Repository;

use App\Models\PlanoEntrega;
use App\Models\PlanoEntregaEntrega;
use App\Models\PlanoTrabalho;
use App\Models\PlanoTrabalhoConsolidacao;
use App\Models\PlanoTrabalhoConsolidacaoContribuicao;
use App\Models\PlanoTrabalhoEntrega;
use App\Repository\PlanoEntregaEntregaRepository;
use App\Repository\PlanoEntregaRepository;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Tests\DatabaseTenantTestCase;

/**
 * #2461 RN43: `esforcosPorPlano` deve coincidir com `resumoEscalarEntrega` (tela de Entrega).
 */
class EloquentPlanoEntregaReadRepositoryEsforcosTest extends DatabaseTenantTestCase
{
    protected PlanoEntregaRepository $planoEntregaRepository;
    protected PlanoEntregaEntregaRepository $entregaRepository;

    protected function setUp(): void
    {
        parent::setUp();
        Bus::fake();
        $this->planoEntregaRepository = app(PlanoEntregaRepository::class);
        $this->entregaRepository = app(PlanoEntregaEntregaRepository::class);
    }

    /**
     * Vincula um PT à entrega num período determinístico de semana útil
     * (seg 01/06 a sex 05/06 de 2026 = 5 dias úteis), com PA CONCLUIDO
     * registrado opcional para o esforço realizado.
     *
     * @param array{esforco_executado: float, registrado_at: string}|null $contribuicao
     */
    private function vincularPT(PlanoEntregaEntrega $entrega, float $cargaHoraria, float $forcaTrabalho, ?array $contribuicao = null): PlanoTrabalhoEntrega
    {
        $pt = PlanoTrabalho::factory()->create([
            'unidade_id' => $entrega->unidade_id,
            'carga_horaria' => $cargaHoraria,
            'data_inicio' => '2026-06-01',
            'data_fim' => '2026-06-05',
        ]);

        $pte = PlanoTrabalhoEntrega::factory()->create([
            'plano_trabalho_id' => $pt->id,
            'plano_entrega_entrega_id' => $entrega->id,
            'forca_trabalho' => $forcaTrabalho,
            'esforco_executado' => 0,
        ]);

        if ($contribuicao !== null) {
            $consolidacao = PlanoTrabalhoConsolidacao::create([
                'plano_trabalho_id' => $pt->id,
                'data_inicio' => '2026-06-01',
                'data_fim' => '2026-06-05',
                'status' => 'CONCLUIDO',
            ]);
            PlanoTrabalhoConsolidacaoContribuicao::create([
                'plano_trabalho_consolidacao_id' => $consolidacao->id,
                'plano_trabalho_entrega_id' => $pte->id,
                'plano_entrega_entrega_id' => $entrega->id,
                'esforco_executado' => $contribuicao['esforco_executado'],
                'registrado_at' => $contribuicao['registrado_at'],
            ]);
        }

        return $pte;
    }

    public function testEsforcosPorPlanoIgualAoResumoEscalarDeCadaEntrega(): void
    {
        $plano = PlanoEntrega::factory()->create();
        $entregaA = PlanoEntregaEntrega::factory()->forPlanoEntrega($plano)->create();
        $entregaB = PlanoEntregaEntrega::factory()->forPlanoEntrega($plano)->create();

        // Entrega A: PT1 CHD 8h, força 50% → planejado = 8 × 5 × 0,5 = 20.
        // PT2 CHD 10h, força 100% + PA CONCLUIDO 40% registrado → realizado = 10 × (0,4 × 5) = 20.
        // Planejado da entrega = 20 + 50 (PT2: 10 × 5 × 1,0) = 70.
        $this->vincularPT($entregaA, 8.00, 50);
        $this->vincularPT($entregaA, 10.00, 100, ['esforco_executado' => 40, 'registrado_at' => '2026-06-06 10:00:00']);
        // Entrega B: sem PT vinculado — não aparece no mapa (conta 0).

        $esforcos = $this->planoEntregaRepository->esforcosPorPlano($plano->id);

        $this->assertArrayHasKey($entregaA->id, $esforcos);
        $this->assertArrayNotHasKey($entregaB->id, $esforcos);

        // Mesma fórmula do resumo escalar da Tela de Entrega, por entrega.
        $resumoA = $this->entregaRepository->resumoEscalarEntrega($entregaA->id);
        $this->assertEqualsWithDelta($resumoA->esforcoPlanejado, $esforcos[$entregaA->id]->planejado, 0.001);
        $this->assertEqualsWithDelta($resumoA->esforcoRealizado, $esforcos[$entregaA->id]->realizado, 0.001);

        // Fórmula canônica com dias úteis (não a simplificada carga × % / 100).
        $this->assertEqualsWithDelta(70.0, $esforcos[$entregaA->id]->planejado, 0.001);
        $this->assertEqualsWithDelta(20.0, $esforcos[$entregaA->id]->realizado, 0.001);
    }

    public function testResumoEntregasPorPlanoPreencheEsforcosComFormulaCanonica(): void
    {
        $plano = PlanoEntrega::factory()->create();
        $entregaA = PlanoEntregaEntrega::factory()->forPlanoEntrega($plano)->create();
        $entregaB = PlanoEntregaEntrega::factory()->forPlanoEntrega($plano)->create();

        // Entrega A: CHD 8h, força 50% → planejado = 20.
        $this->vincularPT($entregaA, 8.00, 50);
        // Entrega B: CHD 10h, força 100% → planejado = 50.
        $this->vincularPT($entregaB, 10.00, 100);

        $linhas = $this->planoEntregaRepository->resumoEntregasPorPlano($plano->id);
        $porId = array_column($linhas, null, 'id');

        $this->assertArrayHasKey($entregaA->id, $porId);
        $this->assertArrayHasKey($entregaB->id, $porId);

        $this->assertEqualsWithDelta(20.0, $porId[$entregaA->id]['esforco_planejado'], 0.001);
        $this->assertEqualsWithDelta(0.0, $porId[$entregaA->id]['esforco_realizado'], 0.001);
        $this->assertEqualsWithDelta(50.0, $porId[$entregaB->id]['esforco_planejado'], 0.001);

        // Igualdade com o resumo escalar da Tela de Entrega.
        $resumoB = $this->entregaRepository->resumoEscalarEntrega($entregaB->id);
        $this->assertEqualsWithDelta($resumoB->esforcoPlanejado, $porId[$entregaB->id]['esforco_planejado'], 0.001);
        $this->assertEqualsWithDelta($resumoB->esforcoRealizado, $porId[$entregaB->id]['esforco_realizado'], 0.001);

        // Coluna de etiquetas (Tela Específica v2) presente na linha.
        $this->assertArrayHasKey('etiquetas', $porId[$entregaA->id]);

        foreach (['progresso_inicio', 'repeticao_ativa', 'repeticao_valor', 'repeticao_unidade'] as $coluna) {
            $this->assertArrayNotHasKey($coluna, $porId[$entregaA->id]);
        }
    }

    public function testEsforcosPorPlanoIgnoraContribuicaoSoftDeletada(): void
    {
        $plano = PlanoEntrega::factory()->create();
        $entrega = PlanoEntregaEntrega::factory()->forPlanoEntrega($plano)->create();

        $this->vincularPT($entrega, 8.00, 100);
        $pteExcluida = $this->vincularPT($entrega, 8.00, 100);
        $pteExcluida->delete();

        $esforcos = $this->planoEntregaRepository->esforcosPorPlano($plano->id);

        $this->assertEqualsWithDelta(40.0, $esforcos[$entrega->id]->planejado, 0.001);
        $this->assertEqualsWithDelta(
            $this->entregaRepository->resumoEscalarEntrega($entrega->id)->esforcoPlanejado,
            $esforcos[$entrega->id]->planejado,
            0.001,
        );
    }

    public function testEsforcosPorPlanoIgnoraPTSoftDeletadoEEntregaSoftDeletada(): void
    {
        $plano = PlanoEntrega::factory()->create();
        $entregaA = PlanoEntregaEntrega::factory()->forPlanoEntrega($plano)->create();
        $entregaExcluida = PlanoEntregaEntrega::factory()->forPlanoEntrega($plano)->create();

        // PT vivo: CHD 8h, força 100% → planejado = 40.
        $this->vincularPT($entregaA, 8.00, 100);
        // PT soft-deletado: deve ser ignorado.
        $pteExcluido = $this->vincularPT($entregaA, 8.00, 100);
        PlanoTrabalho::find($pteExcluido->plano_trabalho_id)->delete();
        // Entrega soft-deletada (update direto para não disparar os observers
        // de exclusão do model): deve ser ignorada.
        DB::table('planos_entregas_entregas')
            ->where('id', $entregaExcluida->id)
            ->update(['deleted_at' => now()]);

        $esforcos = $this->planoEntregaRepository->esforcosPorPlano($plano->id);

        $this->assertArrayNotHasKey($entregaExcluida->id, $esforcos);
        $this->assertArrayHasKey($entregaA->id, $esforcos);
        $this->assertEqualsWithDelta(40.0, $esforcos[$entregaA->id]->planejado, 0.001);
        $this->assertEqualsWithDelta(0.0, $esforcos[$entregaA->id]->realizado, 0.001);
    }

    public function testBuscarIndicadoresEsforcoIgualSomaDosResumosPorEntrega(): void
    {
        $plano = PlanoEntrega::factory()->create();
        $entregaA = PlanoEntregaEntrega::factory()->forPlanoEntrega($plano)->create();
        $entregaB = PlanoEntregaEntrega::factory()->forPlanoEntrega($plano)->create();

        // Entrega A: planejado 20, realizado 20 (PA CONCLUIDO 40% registrado).
        $this->vincularPT($entregaA, 8.00, 50);
        $this->vincularPT($entregaA, 10.00, 100, ['esforco_executado' => 40, 'registrado_at' => '2026-06-06 10:00:00']);
        // Entrega B: planejado 50.
        $this->vincularPT($entregaB, 10.00, 100);

        $indicadores = $this->planoEntregaRepository->buscarIndicadores($plano->id);

        // Total do resumo = soma dos esforços por entrega (fórmula canônica).
        $somaPlanejado = $this->entregaRepository->resumoEscalarEntrega($entregaA->id)->esforcoPlanejado
            + $this->entregaRepository->resumoEscalarEntrega($entregaB->id)->esforcoPlanejado;
        $somaRealizado = $this->entregaRepository->resumoEscalarEntrega($entregaA->id)->esforcoRealizado
            + $this->entregaRepository->resumoEscalarEntrega($entregaB->id)->esforcoRealizado;

        $this->assertEqualsWithDelta($somaPlanejado, $indicadores->esforcoPlanejado, 0.001);
        $this->assertEqualsWithDelta($somaRealizado, $indicadores->esforcoRealizado, 0.001);
        $this->assertEqualsWithDelta(120.0, $indicadores->esforcoPlanejado, 0.001);
        $this->assertEqualsWithDelta(20.0, $indicadores->esforcoRealizado, 0.001);
    }

    /**
     * Paridade listagem x Tela Específica: a consulta em lote da listagem
     * (`esforcosPorPlanosEntrega`) deve coincidir com a soma de `esforcosPorPlano`
     * (mesma fonte da tela específica) e com o `buscarIndicadores` do mesmo plano.
     */
    public function testEsforcosPorPlanosEntregaIgualEsforcosPorPlanoEBuscarIndicadores(): void
    {
        $plano1 = PlanoEntrega::factory()->create();
        $entrega1A = PlanoEntregaEntrega::factory()->forPlanoEntrega($plano1)->create();
        $entrega1B = PlanoEntregaEntrega::factory()->forPlanoEntrega($plano1)->create();
        $plano2 = PlanoEntrega::factory()->create();
        $entrega2A = PlanoEntregaEntrega::factory()->forPlanoEntrega($plano2)->create();

        // Plano 1: planejado 70 + 50 = 120, realizado 20 (PA CONCLUIDO 40% registrado).
        $this->vincularPT($entrega1A, 8.00, 50);
        $this->vincularPT($entrega1A, 10.00, 100, ['esforco_executado' => 40, 'registrado_at' => '2026-06-06 10:00:00']);
        $this->vincularPT($entrega1B, 10.00, 100);
        // Plano 2: planejado 50, sem execução registrada.
        $this->vincularPT($entrega2A, 10.00, 100);

        $lote = $this->planoEntregaRepository->esforcosPorPlanosEntrega([$plano1->id, $plano2->id]);

        $this->assertArrayHasKey($plano1->id, $lote);
        $this->assertArrayHasKey($plano2->id, $lote);

        // Igual à soma da consulta por plano (fonte da Tela Específica).
        foreach ([$plano1->id, $plano2->id] as $planoId) {
            $esforcosPorPlano = $this->planoEntregaRepository->esforcosPorPlano($planoId);
            $somaPlanejado = array_sum(array_map(fn ($e) => $e->planejado, $esforcosPorPlano));
            $somaRealizado = array_sum(array_map(fn ($e) => $e->realizado, $esforcosPorPlano));

            $this->assertEqualsWithDelta($somaPlanejado, $lote[$planoId]->planejado, 0.001, "planejado divergente no plano {$planoId}");
            $this->assertEqualsWithDelta($somaRealizado, $lote[$planoId]->realizado, 0.001, "realizado divergente no plano {$planoId}");
        }

        // Igual aos indicadores do show (arredondados em 1 casa, como no consumidor).
        $indicadores1 = $this->planoEntregaRepository->buscarIndicadores($plano1->id);
        $indicadores2 = $this->planoEntregaRepository->buscarIndicadores($plano2->id);
        $this->assertEqualsWithDelta($indicadores1->esforcoPlanejado, round($lote[$plano1->id]->planejado, 1), 0.001);
        $this->assertEqualsWithDelta($indicadores1->esforcoRealizado, round($lote[$plano1->id]->realizado, 1), 0.001);
        $this->assertEqualsWithDelta($indicadores2->esforcoPlanejado, round($lote[$plano2->id]->planejado, 1), 0.001);

        // Fórmula canônica com dias úteis (não a simplificada carga × % / 100).
        $this->assertEqualsWithDelta(120.0, $lote[$plano1->id]->planejado, 0.001);
        $this->assertEqualsWithDelta(20.0, $lote[$plano1->id]->realizado, 0.001);
        $this->assertEqualsWithDelta(50.0, $lote[$plano2->id]->planejado, 0.001);
        $this->assertEqualsWithDelta(0.0, $lote[$plano2->id]->realizado, 0.001);
    }

    public function testEsforcosPorPlanosEntregaIgnoraPlanoSemPTeRetornaVazioParaListaVazia(): void
    {
        $planoComPT = PlanoEntrega::factory()->create();
        $entrega = PlanoEntregaEntrega::factory()->forPlanoEntrega($planoComPT)->create();
        $this->vincularPT($entrega, 8.00, 50);
        $planoSemPT = PlanoEntrega::factory()->create();

        $lote = $this->planoEntregaRepository->esforcosPorPlanosEntrega([$planoComPT->id, $planoSemPT->id]);

        // Plano sem PT vinculado não aparece no mapa (conta 0 no consumidor).
        $this->assertArrayHasKey($planoComPT->id, $lote);
        $this->assertArrayNotHasKey($planoSemPT->id, $lote);
        $this->assertEqualsWithDelta(20.0, $lote[$planoComPT->id]->planejado, 0.001);

        $this->assertSame([], $this->planoEntregaRepository->esforcosPorPlanosEntrega([]));
    }
}
