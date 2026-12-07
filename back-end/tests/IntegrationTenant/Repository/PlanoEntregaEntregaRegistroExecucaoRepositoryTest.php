<?php

namespace Tests\IntegrationTenant\Repository;

use App\Models\PlanoEntrega;
use App\Models\PlanoEntregaEntrega;
use App\Models\PlanoEntregaEntregaRegistroExecucao;
use App\Repository\PlanoEntregaEntregaRegistroExecucaoRepository;
use Illuminate\Support\Facades\Bus;
use Tests\DatabaseTenantTestCase;

class PlanoEntregaEntregaRegistroExecucaoRepositoryTest extends DatabaseTenantTestCase
{
    protected PlanoEntregaEntregaRegistroExecucaoRepository $repository;

    protected function setUp(): void
    {
        parent::setUp();
        Bus::fake();
        $this->repository = app(PlanoEntregaEntregaRegistroExecucaoRepository::class);
    }

    private function criarEntrega(): PlanoEntregaEntrega
    {
        $plano = PlanoEntrega::factory()->create();

        return PlanoEntregaEntrega::factory()->forPlanoEntrega($plano)->create();
    }

    private function criarRegistro(PlanoEntregaEntrega $entrega, string $periodoFim, float $realizado = 10, float $acumulado = 10): PlanoEntregaEntregaRegistroExecucao
    {
        return $this->repository->create([
            'plano_entrega_entrega_id' => $entrega->id,
            'usuario_id' => \App\Models\Usuario::factory()->create()->id,
            'periodo_inicio' => '2026-11-01',
            'periodo_fim' => $periodoFim,
            'realizado_periodo' => $realizado,
            'acumulado' => $acumulado,
            'detalhamento' => 'Detalhamento do período',
        ]);
    }

    public function testFindByEntregaIdOrdenaPorPeriodoFimECarregaUsuario(): void
    {
        $entrega = $this->criarEntrega();

        $segundo = $this->criarRegistro($entrega, '2026-11-30');
        $primeiro = $this->criarRegistro($entrega, '2026-11-15');

        $registros = $this->repository->findByEntregaId($entrega->id);

        $this->assertSame([$primeiro->id, $segundo->id], $registros->pluck('id')->all());
        $this->assertTrue($registros->first()->relationLoaded('usuario'));
        $this->assertNotNull($registros->first()->usuario);
    }

    public function testFindByIdAndEntregaSóRetornaRegistroDaEntrega(): void
    {
        $entrega = $this->criarEntrega();
        $outraEntrega = $this->criarEntrega();

        $registro = $this->criarRegistro($entrega, '2026-11-15');

        $this->assertNotNull($this->repository->findByIdAndEntrega($registro->id, $entrega->id));
        $this->assertNull($this->repository->findByIdAndEntrega($registro->id, $outraEntrega->id));
    }

    public function testDeleteFazSoftDelete(): void
    {
        $entrega = $this->criarEntrega();
        $registro = $this->criarRegistro($entrega, '2026-11-15');

        $this->assertTrue($this->repository->delete($registro->id));

        $this->assertSoftDeleted('planos_entregas_entregas_registros_execucao', ['id' => $registro->id]);
        $this->assertNull($this->repository->findByIdAndEntrega($registro->id, $entrega->id));
        $this->assertNull(PlanoEntregaEntregaRegistroExecucao::find($registro->id));
        $this->assertNotNull(PlanoEntregaEntregaRegistroExecucao::withTrashed()->find($registro->id));
    }

    public function testUpdateAcumuladosEmLoteAtualizaVáriosRegistros(): void
    {
        $entrega = $this->criarEntrega();
        $r1 = $this->criarRegistro($entrega, '2026-11-15');
        $r2 = $this->criarRegistro($entrega, '2026-11-30');

        $this->repository->updateAcumuladosEmLote([
            $r1->id => '100.00',
            $r2->id => '-20.00',
        ]);

        $this->assertSame('100.00', (string) $r1->fresh()->acumulado);
        $this->assertSame('-20.00', (string) $r2->fresh()->acumulado);
    }

    public function testUpdateAlteraCamposDoRegistro(): void
    {
        $entrega = $this->criarEntrega();
        $registro = $this->criarRegistro($entrega, '2026-11-15');

        $atualizado = $this->repository->update($registro->id, [
            'realizado_periodo' => -5,
            'acumulado' => 5,
            'detalhamento' => 'Corrigido',
        ]);

        $this->assertNotNull($atualizado);
        $this->assertSame(-5.0, (float) $atualizado->fresh()->realizado_periodo);
        $this->assertSame('Corrigido', $atualizado->fresh()->detalhamento);
    }
}
