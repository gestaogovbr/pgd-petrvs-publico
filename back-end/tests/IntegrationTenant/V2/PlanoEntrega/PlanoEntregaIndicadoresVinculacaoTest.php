<?php

namespace Tests\IntegrationTenant\V2\PlanoEntrega;

use App\Models\PlanoEntrega;
use App\Models\PlanoEntregaEntrega;
use App\Models\Unidade;
use App\Repository\PlanoEntregaRepository;
use App\V2\PlanoEntrega\DTOs\PlanoEntregaIndicadoresDTO;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\DatabaseTenantTestCase;

/**
 * Indicadores de vinculação das Entregas do Plano de Entregas:
 * entregas_vinculadas_outras (vínculo com Entrega superior/subordinada) e
 * entregas_sem_vinculacao (sem nenhum dos quatro vínculos).
 */
class PlanoEntregaIndicadoresVinculacaoTest extends DatabaseTenantTestCase
{
    private PlanoEntregaRepository $repository;
    private PlanoEntrega $plano;

    protected function setUp(): void
    {
        parent::setUp();

        $this->repository = app(PlanoEntregaRepository::class);
        $this->plano = PlanoEntrega::factory()->create();
    }

    private function entidadeId(): string
    {
        return (string) Unidade::query()->findOrFail($this->plano->unidade_id)->entidade_id;
    }

    private function novaEntrega(array $attributes = []): PlanoEntregaEntrega
    {
        return PlanoEntregaEntrega::factory()
            ->forPlanoEntrega($this->plano)
            ->create($attributes);
    }

    /**
     * Cria o vínculo de hierarquia na tabela planos_entregas_entregas_vinculos:
     * entrega_id = filha, entrega_vinculada_id = entrega superior (pai).
     */
    private function vincularEntregaSuperior(PlanoEntregaEntrega $filha, PlanoEntregaEntrega $superior): void
    {
        DB::table('planos_entregas_entregas_vinculos')->insert([
            'id' => (string) Str::uuid(),
            'entrega_id' => $filha->id,
            'entrega_vinculada_id' => $superior->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
    private function vincularObjetivo(string $entregaId): void
    {
        $planejamentoId = (string) Str::uuid();
        DB::table('planejamentos')->insert([
            'id' => $planejamentoId,
            'nome' => 'Planejamento Indicadores',
            'missao' => 'M', 'visao' => 'V',
            'data_inicio' => now(), 'data_fim' => now()->addYear(),
            'valores' => '[]',
            'entidade_id' => $this->entidadeId(), 'unidade_id' => $this->plano->unidade_id,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $eixoId = (string) Str::uuid();
        DB::table('eixos_tematicos')->insert([
            'id' => $eixoId, 'nome' => 'Eixo', 'icone' => 'fa', 'cor' => '#fff',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $objetivoId = (string) Str::uuid();
        DB::table('planejamentos_objetivos')->insert([
            'id' => $objetivoId, 'sequencia' => 0, 'fundamentacao' => 'F', 'nome' => 'Objetivo',
            'planejamento_id' => $planejamentoId, 'eixo_tematico_id' => $eixoId,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::table('planos_entregas_entregas_objetivos')->insert([
            'id' => (string) Str::uuid(),
            'planejamento_objetivo_id' => $objetivoId,
            'entrega_id' => $entregaId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function vincularProcesso(string $entregaId): void
    {
        $cadeiaId = (string) Str::uuid();
        DB::table('cadeias_valores')->insert([
            'id' => $cadeiaId, 'data_inicio' => now(), 'nome' => 'Cadeia',
            'entidade_id' => $this->entidadeId(),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $processoId = (string) Str::uuid();
        DB::table('cadeias_valores_processos')->insert([
            'id' => $processoId, 'sequencia' => 0, 'nome' => 'Processo', 'cadeia_valor_id' => $cadeiaId,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::table('planos_entregas_entregas_processos')->insert([
            'id' => (string) Str::uuid(),
            'cadeia_processo_id' => $processoId,
            'entrega_id' => $entregaId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function indicadores(): PlanoEntregaIndicadoresDTO
    {
        return $this->repository->buscarIndicadores($this->plano->id);
    }

    public function test_entrega_sem_nenhum_vinculo_conta_em_sem_vinculacao(): void
    {
        $this->novaEntrega();

        $dto = $this->indicadores();

        $this->assertSame(1, $dto->entregasSemVinculacao);
        $this->assertSame(0, $dto->entregasVinculadasOutras);
    }

    public function test_entregas_com_hierarquia_contam_em_outras(): void
    {
        $pai = $this->novaEntrega();
        $this->vincularEntregaSuperior($this->novaEntrega(), $pai);

        $dto = $this->indicadores();

        // A filha entra em "outras"; o pai, por ter subordinada, também.
        $this->assertSame(2, $dto->entregasVinculadasOutras);
        $this->assertSame(0, $dto->entregasSemVinculacao);
    }

    public function test_entrega_com_objetivo_conta_apenas_em_planejamento(): void
    {
        $entrega = $this->novaEntrega();
        $this->vincularObjetivo($entrega->id);

        $dto = $this->indicadores();

        $this->assertSame(1, $dto->entregasVinculadasPlanejamento);
        $this->assertSame(0, $dto->entregasVinculadasOutras);
        $this->assertSame(0, $dto->entregasSemVinculacao);
    }

    public function test_entrega_com_processo_conta_apenas_em_cadeia_de_valor(): void
    {
        $entrega = $this->novaEntrega();
        $this->vincularProcesso($entrega->id);

        $dto = $this->indicadores();

        $this->assertSame(1, $dto->entregasVinculadasCadeiaValor);
        $this->assertSame(0, $dto->entregasVinculadasOutras);
        $this->assertSame(0, $dto->entregasSemVinculacao);
    }

    /**
     * "Outras entregas" NÃO é mutuamente exclusivo: uma Entrega com hierarquia e
     * também vínculo de Planejamento Institucional conta nos dois indicadores.
     */
    public function test_entrega_com_hierarquia_e_objetivo_conta_em_ambos(): void
    {
        $pai = $this->novaEntrega();
        $this->vincularObjetivo($pai->id);
        $this->vincularEntregaSuperior($this->novaEntrega(), $pai);

        $dto = $this->indicadores();

        $this->assertSame(1, $dto->entregasVinculadasPlanejamento);
        // O pai (tem filha) e a filha contam em "outras", independentemente do objetivo.
        $this->assertSame(2, $dto->entregasVinculadasOutras);
        $this->assertSame(0, $dto->entregasSemVinculacao);
    }
}
