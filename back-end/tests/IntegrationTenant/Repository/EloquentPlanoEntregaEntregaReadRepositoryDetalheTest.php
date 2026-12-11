<?php

namespace Tests\IntegrationTenant\Repository;

use App\Models\PlanoEntrega;
use App\Models\PlanoEntregaEntrega;
use App\Models\PlanoTrabalho;
use App\Models\PlanoTrabalhoEntrega;
use App\Models\Usuario;
use App\Repository\PlanoEntregaEntregaRepository;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Tests\DatabaseTenantTestCase;

class EloquentPlanoEntregaEntregaReadRepositoryDetalheTest extends DatabaseTenantTestCase
{
    protected PlanoEntregaEntregaRepository $repository;

    protected function setUp(): void
    {
        parent::setUp();
        Bus::fake();
        $this->repository = app(PlanoEntregaEntregaRepository::class);
    }

    private function vincularPT(PlanoEntregaEntrega $entrega, array $ptAttrs, float $forcaTrabalho, float $esforcoExecutado): PlanoTrabalho
    {
        $pt = PlanoTrabalho::factory()->create(array_merge([
            'unidade_id' => $entrega->unidade_id,
        ], $ptAttrs));

        PlanoTrabalhoEntrega::factory()->create([
            'plano_trabalho_id' => $pt->id,
            'plano_entrega_entrega_id' => $entrega->id,
            'forca_trabalho' => $forcaTrabalho,
            'esforco_executado' => $esforcoExecutado,
        ]);

        return $pt;
    }

    public function testFindByIdComRelacoesRetornaEntregaComUnidadeEPlano(): void
    {
        $entrega = PlanoEntregaEntrega::factory()->create();

        $found = $this->repository->findByIdComRelacoes($entrega->id, $entrega->plano_entrega_id);

        $this->assertNotNull($found);
        $this->assertSame((string) $entrega->id, $found->id);
        $this->assertTrue($found->relationLoaded('unidade'));
        $this->assertTrue($found->relationLoaded('planoEntrega'));
    }

    public function testFindByIdComRelacoesRetornaNullQuandoPlanoNaoBate(): void
    {
        $entrega = PlanoEntregaEntrega::factory()->create();
        $outroPlano = PlanoEntrega::factory()->create();

        $this->assertNull($this->repository->findByIdComRelacoes($entrega->id, $outroPlano->id));
    }

    public function testEsforcoDaEntregaSomaPonderadoDosPTsVinculados(): void
    {
        $entrega = PlanoEntregaEntrega::factory()->create();

        // Período determinístico: seg 01/06 a sex 05/06 de 2026 = 5 dias úteis.
        // PT com CHD 8h, forca 50% → planejado = 8 × 5 × 0,5 = 20.
        $pt1 = $this->vincularPT($entrega, [
            'carga_horaria' => 8.00,
            'data_inicio' => '2026-06-01',
            'data_fim' => '2026-06-05',
        ], forcaTrabalho: 50, esforcoExecutado: 0);
        // PT com CHD 10h, forca 100% → planejado = 10 × 5 × 1,0 = 50.
        $pt2 = $this->vincularPT($entrega, [
            'carga_horaria' => 10.00,
            'data_inicio' => '2026-06-01',
            'data_fim' => '2026-06-05',
        ], forcaTrabalho: 100, esforcoExecutado: 0);

        // Execução registrada só no PT2: PA CONCLUIDO com 40% → realizado = 10 × (0,4 × 5) = 20.
        $pte2 = PlanoTrabalhoEntrega::where('plano_trabalho_id', $pt2->id)->first();
        $consolidacao = \App\Models\PlanoTrabalhoConsolidacao::create([
            'plano_trabalho_id' => $pt2->id,
            'data_inicio' => '2026-06-01',
            'data_fim' => '2026-06-05',
            'status' => 'CONCLUIDO',
        ]);
        \App\Models\PlanoTrabalhoConsolidacaoContribuicao::create([
            'plano_trabalho_consolidacao_id' => $consolidacao->id,
            'plano_trabalho_entrega_id' => $pte2->id,
            'plano_entrega_entrega_id' => $entrega->id,
            'esforco_executado' => 40,
            'registrado_at' => '2026-06-06 10:00:00',
        ]);

        $resumo = $this->repository->resumoEscalarEntrega($entrega->id);

        $this->assertEqualsWithDelta(70.0, $resumo->esforcoPlanejado, 0.001);
        $this->assertEqualsWithDelta(20.0, $resumo->esforcoRealizado, 0.001);
    }

    public function testEsforcoDaEntregaIgnoraPTSoftDeletado(): void
    {
        $entrega = PlanoEntregaEntrega::factory()->create();
        // PT vivo: CHD 8h, forca 100%, 5 dias úteis → planejado = 8 × 5 = 40.
        $this->vincularPT($entrega, [
            'carga_horaria' => 8.00,
            'data_inicio' => '2026-06-01',
            'data_fim' => '2026-06-05',
        ], forcaTrabalho: 100, esforcoExecutado: 0);
        $ptExcluido = $this->vincularPT($entrega, [
            'carga_horaria' => 8.00,
            'data_inicio' => '2026-06-01',
            'data_fim' => '2026-06-05',
        ], forcaTrabalho: 100, esforcoExecutado: 0);
        $ptExcluido->delete();

        $resumo = $this->repository->resumoEscalarEntrega($entrega->id);

        // Apenas o PT vivo entra: planejado 40; sem execução registrada, realizado 0.
        $this->assertEqualsWithDelta(40.0, $resumo->esforcoPlanejado, 0.001);
        $this->assertEqualsWithDelta(0.0, $resumo->esforcoRealizado, 0.001);
    }

    public function testEsforcoDaEntregaRetornaZeroSemVinculos(): void
    {
        $entrega = PlanoEntregaEntrega::factory()->create();

        $resumo = $this->repository->resumoEscalarEntrega($entrega->id);

        $this->assertSame(0.0, $resumo->esforcoPlanejado);
        $this->assertSame(0.0, $resumo->esforcoRealizado);
    }

    public function testParticipantesDaEntregaRetornaUsuariosDistintos(): void
    {
        $entrega = PlanoEntregaEntrega::factory()->create();
        $usuario = Usuario::factory()->create(['nome' => 'Ana Silva']);

        // Dois PTs do mesmo usuário devem gerar um único participante distinto
        $this->vincularPT($entrega, ['usuario_id' => $usuario->id], forcaTrabalho: 50, esforcoExecutado: 10);
        $this->vincularPT($entrega, ['usuario_id' => $usuario->id], forcaTrabalho: 50, esforcoExecutado: 10);

        $participantes = $this->repository->participantesDaEntrega($entrega->id);

        $this->assertCount(1, $participantes);
        $this->assertSame($usuario->id, $participantes[0]['usuario_id']);
        $this->assertSame('Ana Silva', $participantes[0]['nome']);
    }

    public function testParticipantesDaEntregaIgnoraPTCancelado(): void
    {
        $entrega = PlanoEntregaEntrega::factory()->create();
        $usuario = Usuario::factory()->create(['nome' => 'Eduarda Ramos']);

        // PT não cancelado (mais antigo) — o avatar deve apontar para ele.
        $ptAtivo = $this->vincularPT($entrega, [
            'usuario_id' => $usuario->id,
            'data_inicio' => '2026-02-02',
            'data_fim' => '2026-02-06',
            'status' => 'ATIVO',
        ], forcaTrabalho: 100, esforcoExecutado: 0);

        // PT mais recente, porém CANCELADO — RN28/RN30: não deve ser contabilizado.
        $this->vincularPT($entrega, [
            'usuario_id' => $usuario->id,
            'data_inicio' => '2026-06-01',
            'data_fim' => '2026-06-05',
            'status' => 'CANCELADO',
        ], forcaTrabalho: 100, esforcoExecutado: 0);

        $participantes = $this->repository->participantesDaEntrega($entrega->id);

        $this->assertCount(1, $participantes);
        $this->assertSame($ptAtivo->id, $participantes[0]['plano_trabalho_id']);
    }

    public function testParticipantesDaEntregaOmiteParticipanteQuandoTodosPTsCancelados(): void
    {
        $entrega = PlanoEntregaEntrega::factory()->create();
        $usuario = Usuario::factory()->create(['nome' => 'Felipe Souza']);

        $this->vincularPT($entrega, [
            'usuario_id' => $usuario->id,
            'status' => 'CANCELADO',
        ], forcaTrabalho: 100, esforcoExecutado: 0);

        $this->assertCount(0, $this->repository->participantesDaEntrega($entrega->id));
    }

    public function testContribuicoesIndividuaisRetornaTodosOsPTsPactuadosDoParticipante(): void
    {
        $entrega = PlanoEntregaEntrega::factory()->create();
        $usuario = Usuario::factory()->create(['nome' => 'Bruno Costa']);

        // PT antigo — RN75: não é mais ocultado pelo "último PT por participante".
        $ptAntigo = $this->vincularPT($entrega, [
            'usuario_id' => $usuario->id,
            'carga_horaria' => 8.00,
            'data_inicio' => '2026-01-05',
            'data_fim' => '2026-03-31',
            'status' => 'CONCLUIDO',
        ], forcaTrabalho: 50, esforcoExecutado: 25);

        // PT mais recente. Vigência de uma semana útil (seg 01/06 a sex 05/06 de 2026
        // = 5 dias úteis) para cálculo determinístico.
        $ptRecente = $this->vincularPT($entrega, [
            'usuario_id' => $usuario->id,
            'carga_horaria' => 10.00,
            'data_inicio' => '2026-06-01',
            'data_fim' => '2026-06-05',
            'status' => 'ATIVO',
        ], forcaTrabalho: 100, esforcoExecutado: 30);

        // Período avaliativo CONCLUIDO com execução registrada (ptcc) na mesma semana,
        // para que o esforço realizado canônico seja contabilizado.
        $pteRecente = PlanoTrabalhoEntrega::where('plano_trabalho_id', $ptRecente->id)->first();
        $consolidacao = \App\Models\PlanoTrabalhoConsolidacao::create([
            'plano_trabalho_id' => $ptRecente->id,
            'data_inicio' => '2026-06-01',
            'data_fim' => '2026-06-05',
            'status' => 'CONCLUIDO',
        ]);
        \App\Models\PlanoTrabalhoConsolidacaoContribuicao::create([
            'plano_trabalho_consolidacao_id' => $consolidacao->id,
            'plano_trabalho_entrega_id' => $pteRecente->id,
            'plano_entrega_entrega_id' => $entrega->id,
            'esforco_executado' => 40,
            'registrado_at' => '2026-06-06 10:00:00',
        ]);

        $contribuicoes = $this->repository->contribuicoesIndividuais($entrega->id);

        // RN75: ambos os PTs do participante aparecem; RN75-A: data inicial crescente.
        $this->assertCount(2, $contribuicoes);
        $this->assertSame($ptAntigo->id, $contribuicoes[0]['plano_trabalho_id']);
        $this->assertSame('2026-01-05', substr((string) $contribuicoes[0]['data_inicio'], 0, 10));
        $this->assertSame('CONCLUIDO', $contribuicoes[0]['status']);

        $this->assertSame($ptRecente->id, $contribuicoes[1]['plano_trabalho_id']);
        $this->assertSame('2026-06-01', substr((string) $contribuicoes[1]['data_inicio'], 0, 10));
        $this->assertSame('ATIVO', $contribuicoes[1]['status']);
        // Canônico: 5 dias úteis, CHD 10.
        // Planejado = 10 × 5 × (100/100) = 50.
        $this->assertEqualsWithDelta(50.0, $contribuicoes[1]['esforco_planejado'], 0.001);
        // Realizado = 10 × (40/100 × 5) = 20 (PA CONCLUIDO registrado).
        $this->assertEqualsWithDelta(20.0, $contribuicoes[1]['esforco_realizado'], 0.001);
    }

    public function testContribuicoesIndividuaisOrdenaPorNomeDoAgenteEPorDataInicialDoPT(): void
    {
        $entrega = PlanoEntregaEntrega::factory()->create();

        $ana = Usuario::factory()->create(['nome' => 'Ana Silva']);
        $bruno = Usuario::factory()->create(['nome' => 'Bruno Costa']);

        // Inseridos fora da ordem esperada, para provar a ordenação da query.
        $this->vincularPT($entrega, [
            'usuario_id' => $bruno->id,
            'data_inicio' => '2026-02-01',
            'data_fim' => '2026-02-28',
        ], forcaTrabalho: 100, esforcoExecutado: 0);

        $this->vincularPT($entrega, [
            'usuario_id' => $ana->id,
            'data_inicio' => '2026-02-01',
            'data_fim' => '2026-02-28',
        ], forcaTrabalho: 100, esforcoExecutado: 0);

        $this->vincularPT($entrega, [
            'usuario_id' => $ana->id,
            'data_inicio' => '2026-01-01',
            'data_fim' => '2026-01-31',
        ], forcaTrabalho: 100, esforcoExecutado: 0);

        $contribuicoes = $this->repository->contribuicoesIndividuais($entrega->id);

        $this->assertCount(3, $contribuicoes);
        // RN75-A: alfabética por nome; dentro do mesmo nome, data inicial crescente.
        $this->assertSame(
            ['Ana Silva', 'Ana Silva', 'Bruno Costa'],
            array_column($contribuicoes, 'participante'),
        );
        $this->assertSame('2026-01-01', substr((string) $contribuicoes[0]['data_inicio'], 0, 10));
        $this->assertSame('2026-02-01', substr((string) $contribuicoes[1]['data_inicio'], 0, 10));
        $this->assertSame('2026-02-01', substr((string) $contribuicoes[2]['data_inicio'], 0, 10));
    }

    public function testContribuicoesIndividuaisIgnoraPTCancelado(): void
    {
        $entrega = PlanoEntregaEntrega::factory()->create();
        $usuario = Usuario::factory()->create(['nome' => 'Carla Dias']);

        // PT não cancelado (mais antigo) — deve ser retornado.
        $this->vincularPT($entrega, [
            'usuario_id' => $usuario->id,
            'carga_horaria' => 8.00,
            'data_inicio' => '2026-02-02',
            'data_fim' => '2026-02-06',
            'status' => 'ATIVO',
        ], forcaTrabalho: 100, esforcoExecutado: 0);

        // PT mais recente, porém CANCELADO — deve ser ignorado pelo filtro.
        $this->vincularPT($entrega, [
            'usuario_id' => $usuario->id,
            'carga_horaria' => 10.00,
            'data_inicio' => '2026-06-01',
            'data_fim' => '2026-06-05',
            'status' => 'CANCELADO',
        ], forcaTrabalho: 100, esforcoExecutado: 50);

        $contribuicoes = $this->repository->contribuicoesIndividuais($entrega->id);

        $this->assertCount(1, $contribuicoes);
        $this->assertSame('ATIVO', $contribuicoes[0]['status']);
        $this->assertSame('2026-02-02', substr((string) $contribuicoes[0]['data_inicio'], 0, 10));
    }

    public function testContribuicoesIndividuaisOmiteParticipanteQuandoTodosPTsCancelados(): void
    {
        $entrega = PlanoEntregaEntrega::factory()->create();
        $usuario = Usuario::factory()->create(['nome' => 'Diego Lima']);

        $this->vincularPT($entrega, [
            'usuario_id' => $usuario->id,
            'carga_horaria' => 8.00,
            'status' => 'CANCELADO',
        ], forcaTrabalho: 100, esforcoExecutado: 0);

        $this->assertCount(0, $this->repository->contribuicoesIndividuais($entrega->id));
    }

    public function testResumoEscalarEntregaDetectaVinculos(): void
    {
        $entrega = PlanoEntregaEntrega::factory()->create();

        $antes = $this->repository->resumoEscalarEntrega($entrega->id);
        $this->assertFalse($antes->vinculoPlanejamento);
        $this->assertFalse($antes->vinculoCadeiaValor);

        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        DB::table('planos_entregas_entregas_objetivos')->insert([
            'id' => \Illuminate\Support\Str::uuid()->toString(),
            'entrega_id' => $entrega->id,
            'planejamento_objetivo_id' => \Illuminate\Support\Str::uuid()->toString(),
        ]);
        DB::table('planos_entregas_entregas_processos')->insert([
            'id' => \Illuminate\Support\Str::uuid()->toString(),
            'entrega_id' => $entrega->id,
            'cadeia_processo_id' => \Illuminate\Support\Str::uuid()->toString(),
        ]);
        DB::statement('SET FOREIGN_KEY_CHECKS=1');

        $depois = $this->repository->resumoEscalarEntrega($entrega->id);
        $this->assertTrue($depois->vinculoPlanejamento);
        $this->assertTrue($depois->vinculoCadeiaValor);
    }
}
