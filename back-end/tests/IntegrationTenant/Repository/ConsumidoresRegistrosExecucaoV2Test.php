<?php

namespace Tests\IntegrationTenant\Repository;

use App\Models\AcompanhamentoEspecialEntrega;
use App\Models\Entrega;
use App\Models\PlanoEntrega;
use App\Models\PlanoEntregaEntrega;
use App\Models\PlanoEntregaEntregaRegistroExecucao;
use App\Models\Unidade;
use App\Models\Usuario;
use App\Repository\AcompanhamentoEspecial\Contracts\AcompanhamentoEspecialReadRepositoryContract;
use App\Repository\PlanoEntrega\Eloquent\EloquentPlanoEntregaReadRepository;
use App\V2\ArvoreInstitucional\ArvoreInstitucionalPainelDataProvider;
use App\V2\Planejamento\Objetivo\PlanejamentoObjetivoNoConfig;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\DatabaseTenantTestCase;

/**
 * Consumidores do último Registro de Execução: usam o acumulado da tabela nova e,
 * sem registro nela, os progressos legados.
 */
class ConsumidoresRegistrosExecucaoV2Test extends DatabaseTenantTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Bus::fake();

        // A tabela de Acompanhamento Especial não está no schema estático dos testes
        if (! Schema::connection('tenant')->hasTable('acompanhamento_especial_entregas')) {
            $this->artisan('migrate', [
                '--path' => 'database/migrations/tenant/2026_09_09_000000_create_acompanhamento_especial_tables.php',
                '--database' => 'tenant',
                '--force' => true,
            ]);
        }
    }

    private function criarEstrutura(bool $peCobravel = false): array
    {
        $usuario = Usuario::factory()->create();
        $unidade = Unidade::factory()->create();
        $plano = PlanoEntrega::factory()->create([
            'unidade_id' => $unidade->id,
            'criacao_usuario_id' => $usuario->id,
            // RE cobrável: PE CONCLUIDO com data_fim vencida há mais de 31 dias
            'status' => $peCobravel ? 'CONCLUIDO' : 'INCLUIDO',
            'data_fim' => $peCobravel ? now()->subDays(60) : null,
        ]);
        $catalogo = Entrega::factory()->create(['unidade_id' => $unidade->id]);
        $entrega = PlanoEntregaEntrega::factory()->create([
            'plano_entrega_id' => $plano->id,
            'entrega_id' => $catalogo->id,
            'unidade_id' => $unidade->id,
        ]);

        return compact('usuario', 'unidade', 'plano', 'entrega');
    }

    private function criarRegistroNovo(PlanoEntregaEntrega $entrega, Usuario $usuario, string $periodoFim, float $acumulado, ?string $createdAt = null): PlanoEntregaEntregaRegistroExecucao
    {
        return PlanoEntregaEntregaRegistroExecucao::create([
            'id' => Str::uuid()->toString(),
            'plano_entrega_entrega_id' => $entrega->id,
            'usuario_id' => $usuario->id,
            'periodo_inicio' => '2026-01-01',
            'periodo_fim' => $periodoFim,
            'realizado_periodo' => $acumulado,
            'acumulado' => $acumulado,
            'detalhamento' => 'Registro ' . $periodoFim,
            'created_at' => $createdAt ?? now(),
            'updated_at' => $createdAt ?? now(),
        ]);
    }

    private function criarProgressoAntigo(PlanoEntregaEntrega $entrega, Usuario $usuario, string $realizado, string $dataProgresso): void
    {
        DB::table('planos_entregas_entregas_progressos')->insert([
            'id' => Str::uuid()->toString(),
            'plano_entrega_entrega_id' => $entrega->id,
            'usuario_id' => $usuario->id,
            'data_progresso' => $dataProgresso,
            'data_inicio' => $entrega->data_inicio,
            'data_fim' => $entrega->data_fim,
            'realizado' => $realizado,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function testAcompanhamentoEspecialUsaAcumuladoDaTabelaNovaComoUltimoRegistro(): void
    {
        $ctx = $this->criarEstrutura();

        AcompanhamentoEspecialEntrega::create([
            'id' => Str::uuid()->toString(),
            'usuario_id' => $ctx['usuario']->id,
            'plano_entrega_entrega_id' => $ctx['entrega']->id,
            'marcado' => true,
        ]);

        $this->criarProgressoAntigo($ctx['entrega'], $ctx['usuario'], '10', '2026-02-10');
        $this->criarRegistroNovo($ctx['entrega'], $ctx['usuario'], '2026-01-15', 30.0);
        $this->criarRegistroNovo($ctx['entrega'], $ctx['usuario'], '2026-01-31', 42.0);

        /** @var AcompanhamentoEspecialReadRepositoryContract $repository */
        $repository = app(AcompanhamentoEspecialReadRepositoryContract::class);
        $rows = $repository->queryEntregasMarcadas($ctx['usuario']->id, null, null, null);

        $this->assertCount(1, $rows);
        $row = $rows[0];
        $this->assertEquals('42.00', (string) $row->progresso_realizado);
        $this->assertEquals(2, $row->qtd_registros_execucao);
    }

    public function testAcompanhamentoEspecialMantemFallbackDaTabelaAntigaSemRegistroNovo(): void
    {
        $ctx = $this->criarEstrutura();

        AcompanhamentoEspecialEntrega::create([
            'id' => Str::uuid()->toString(),
            'usuario_id' => $ctx['usuario']->id,
            'plano_entrega_entrega_id' => $ctx['entrega']->id,
            'marcado' => true,
        ]);

        $this->criarProgressoAntigo($ctx['entrega'], $ctx['usuario'], '10', '2026-02-10');

        /** @var AcompanhamentoEspecialReadRepositoryContract $repository */
        $repository = app(AcompanhamentoEspecialReadRepositoryContract::class);
        $rows = $repository->queryEntregasMarcadas($ctx['usuario']->id, null, null, null);

        $this->assertCount(1, $rows);
        $this->assertEquals('10', (string) $rows[0]->progresso_realizado);
        $this->assertEquals(1, $rows[0]->qtd_registros_execucao);
    }

    private function criarObjetivoVinculado(array $ctx): \App\Models\PlanejamentoObjetivo
    {
        $entidade = \App\Models\Entidade::factory()->create();
        $eixo = \App\Models\EixoTematico::create([
            'id' => Str::uuid()->toString(),
            'nome' => 'Eixo Teste',
            'icone' => 'bi bi-star',
            'cor' => '#000000',
        ]);
        $planejamento = \App\Models\Planejamento::create([
            'id' => Str::uuid()->toString(),
            'nome' => 'Planejamento Teste',
            'missao' => 'Missão',
            'visao' => 'Visão',
            'data_inicio' => '2024-01-01',
            'data_fim' => '2025-12-31',
            'valores' => '[]',
            'entidade_id' => $entidade->id,
            'unidade_id' => $ctx['unidade']->id,
        ]);
        $objetivo = \App\Models\PlanejamentoObjetivo::create([
            'id' => Str::uuid()->toString(),
            'nome' => 'Objetivo Teste',
            'fundamentacao' => 'Fundamentação teste',
            'sequencia' => 0,
            'planejamento_id' => $planejamento->id,
            'eixo_tematico_id' => $eixo->id,
            'integra_okr' => 1,
        ]);
        \App\Models\PlanoEntregaEntregaObjetivo::create([
            'id' => Str::uuid()->toString(),
            'planejamento_objetivo_id' => $objetivo->id,
            'entrega_id' => $ctx['entrega']->id,
        ]);

        return $objetivo;
    }

    public function testArvoreInstitucionalUsaAcumuladoDaTabelaNovaEPeeLegadoDaAntiga(): void
    {
        $ctx = $this->criarEstrutura();

        $ctx['entrega']->update([
            'progresso_esperado' => 100,
            'progresso_realizado' => 5,
            'homologado' => false,
        ]);

        $this->criarProgressoAntigo($ctx['entrega'], $ctx['usuario'], '10', '2026-02-10');

        $this->criarRegistroNovo($ctx['entrega'], $ctx['usuario'], '2026-01-15', 30.0);
        $this->criarRegistroNovo($ctx['entrega'], $ctx['usuario'], '2026-01-31', 77.0);

        $this->criarObjetivoVinculado($ctx);
        $objetivoId = \App\Models\PlanejamentoObjetivo::query()->where('nome', 'Objetivo Teste')->value('id');
        $config = PlanejamentoObjetivoNoConfig::get();

        $provider = app(ArvoreInstitucionalPainelDataProvider::class);
        $linhas = $provider->listarDetalhamentoEntregas($config, [$objetivoId]);

        $this->assertCount(1, $linhas);
        $linha = $linhas[0];
        $this->assertEquals(77, (float) $linha->realizado);
        $this->assertEquals(77, (float) $linha->progresso_realizado);

        $porNo = $provider->listarEntregasPorNo($config, [$objetivoId]);
        $this->assertCount(1, $porNo);
        $this->assertEquals(77, (float) $porNo[0]->progresso_realizado);
    }

    public function testEntregasSemProgressoIgnoraEntregaComRegistroSomenteNaTabelaNova(): void
    {
        $ctx = $this->criarEstrutura();

        $this->criarRegistroNovo($ctx['entrega'], $ctx['usuario'], '2026-01-31', 42.0);

        $repository = app(EloquentPlanoEntregaReadRepository::class);
        $pendencias = $repository->getEntregasPlanoEntregaExecucao([$ctx['unidade']->id]);

        $this->assertCount(0, $pendencias);
    }

    public function testEntregasSemProgressoIgnoraEntregaComRegistroSomenteNaTabelaAntiga(): void
    {
        $ctx = $this->criarEstrutura();

        $this->criarProgressoAntigo($ctx['entrega'], $ctx['usuario'], '10', '2026-02-10');

        $repository = app(EloquentPlanoEntregaReadRepository::class);
        $pendencias = $repository->getEntregasPlanoEntregaExecucao([$ctx['unidade']->id]);

        $this->assertCount(0, $pendencias);
    }

    public function testEntregasSemProgressoConsideraEntregaSemRegistroEmAmbasAsTabelas(): void
    {
        $ctx = $this->criarEstrutura(peCobravel: true);

        $repository = app(EloquentPlanoEntregaReadRepository::class);
        $pendencias = $repository->getEntregasPlanoEntregaExecucao([$ctx['unidade']->id]);

        $this->assertCount(1, $pendencias);
    }

    public function testHasProgressoConsideraTabelaNovaNoProxyQuery(): void
    {
        $ctx = $this->criarEstrutura();

        $this->criarRegistroNovo($ctx['entrega'], $ctx['usuario'], '2026-01-31', 42.0);

        $hasProgresso = DB::table('planos_entregas')
            ->selectRaw(
                "(
                    select 1
                    from planos_entregas_entregas
                        join planos_entregas_entregas_registros_execucao
                            on planos_entregas_entregas.id = planos_entregas_entregas_registros_execucao.plano_entrega_entrega_id
                    where planos_entregas_entregas.plano_entrega_id = planos_entregas.id and
                        planos_entregas_entregas_registros_execucao.deleted_at is null
                    limit 1
                ) is not null as has_progresso"
            )
            ->where('id', $ctx['plano']->id)
            ->value('has_progresso');

        $this->assertEquals(1, $hasProgresso);
    }
}
