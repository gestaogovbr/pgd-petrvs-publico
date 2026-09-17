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

        // PT com carga 8h: planejado = 8 * 50/100 = 4; realizado = 8 * 25/100 = 2
        $this->vincularPT($entrega, ['carga_horaria' => 8.00], forcaTrabalho: 50, esforcoExecutado: 25);
        // PT com carga 10h: planejado = 10 * 100/100 = 10; realizado = 10 * 40/100 = 4
        $this->vincularPT($entrega, ['carga_horaria' => 10.00], forcaTrabalho: 100, esforcoExecutado: 40);

        $esforco = $this->repository->esforcoDaEntrega($entrega->id);

        $this->assertEqualsWithDelta(14.0, $esforco['planejado'], 0.001);
        $this->assertEqualsWithDelta(6.0, $esforco['realizado'], 0.001);
    }

    public function testEsforcoDaEntregaIgnoraPTSoftDeletado(): void
    {
        $entrega = PlanoEntregaEntrega::factory()->create();
        $pt = $this->vincularPT($entrega, ['carga_horaria' => 8.00], forcaTrabalho: 100, esforcoExecutado: 50);
        $ptExcluido = $this->vincularPT($entrega, ['carga_horaria' => 8.00], forcaTrabalho: 100, esforcoExecutado: 50);
        $ptExcluido->delete();

        $esforco = $this->repository->esforcoDaEntrega($entrega->id);

        // Apenas o PT vivo entra: planejado 8, realizado 4
        $this->assertEqualsWithDelta(8.0, $esforco['planejado'], 0.001);
        $this->assertEqualsWithDelta(4.0, $esforco['realizado'], 0.001);
    }

    public function testEsforcoDaEntregaRetornaZeroSemVinculos(): void
    {
        $entrega = PlanoEntregaEntrega::factory()->create();

        $esforco = $this->repository->esforcoDaEntrega($entrega->id);

        $this->assertSame(0.0, $esforco['planejado']);
        $this->assertSame(0.0, $esforco['realizado']);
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

    public function testContribuicoesIndividuaisRetornaUltimoPTPorParticipante(): void
    {
        $entrega = PlanoEntregaEntrega::factory()->create();
        $usuario = Usuario::factory()->create(['nome' => 'Bruno Costa']);

        // PT antigo
        $this->vincularPT($entrega, [
            'usuario_id' => $usuario->id,
            'carga_horaria' => 8.00,
            'data_inicio' => '2026-01-01',
            'data_fim' => '2026-03-31',
        ], forcaTrabalho: 50, esforcoExecutado: 25);

        // PT mais recente — deve ser o retornado
        $this->vincularPT($entrega, [
            'usuario_id' => $usuario->id,
            'carga_horaria' => 10.00,
            'data_inicio' => '2026-06-01',
            'data_fim' => '2026-08-31',
            'status' => 'ATIVO',
        ], forcaTrabalho: 100, esforcoExecutado: 30);

        $contribuicoes = $this->repository->contribuicoesIndividuais($entrega->id);

        $this->assertCount(1, $contribuicoes);
        $this->assertSame('ATIVO', $contribuicoes[0]['status']);
        $this->assertSame('2026-06-01', substr((string) $contribuicoes[0]['data_inicio'], 0, 10));
        // O PT mais recente tem carga 10: planejado = 10 * 100/100 = 10; realizado = 10 * 30/100 = 3
        $this->assertEqualsWithDelta(10.0, $contribuicoes[0]['esforco_planejado'], 0.001);
        $this->assertEqualsWithDelta(3.0, $contribuicoes[0]['esforco_realizado'], 0.001);
    }

    public function testPossuiVinculoPlanejamentoECadeiaValor(): void
    {
        $entrega = PlanoEntregaEntrega::factory()->create();

        $this->assertFalse($this->repository->possuiVinculoPlanejamento($entrega->id));
        $this->assertFalse($this->repository->possuiVinculoCadeiaValor($entrega->id));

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

        $this->assertTrue($this->repository->possuiVinculoPlanejamento($entrega->id));
        $this->assertTrue($this->repository->possuiVinculoCadeiaValor($entrega->id));
    }
}
