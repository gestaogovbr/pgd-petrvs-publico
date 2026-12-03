<?php

namespace Tests\IntegrationTenant\V2\PlanoEntrega;

use App\Enums\StatusEnum;
use App\Models\PlanoEntregaEntrega;
use App\Models\PlanoTrabalho;
use App\Models\PlanoTrabalhoEntrega;
use App\Repository\PlanoEntregaEntregaRepository;
use App\V2\PlanoEntrega\Entrega\DTOs\PlanoTrabalhoValidacaoDatasDTO;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\DatabaseTenantTestCase;

/**
 * RN23-RN27: consulta de PTs com contribuição vinculada à Entrega, usada na
 * validação de alteração de datas (PlanoEntregaEntregaUpdateValidator).
 */
class PlanoEntregaEntregaPtsValidacaoDatasTest extends DatabaseTenantTestCase
{
    private PlanoEntregaEntregaRepository $repository;

    protected function setUp(): void
    {
        parent::setUp();

        $this->repository = app(PlanoEntregaEntregaRepository::class);
    }

    private function novaEntrega(): PlanoEntregaEntrega
    {
        return PlanoEntregaEntrega::factory()->create();
    }

    private function vincularPt(PlanoEntregaEntrega $entrega, PlanoTrabalho $pt, bool $softDelete = false): PlanoTrabalhoEntrega
    {
        $pte = PlanoTrabalhoEntrega::factory()->create([
            'plano_entrega_entrega_id' => $entrega->id,
            'plano_trabalho_id' => $pt->id,
        ]);

        if ($softDelete) {
            $pte->delete();
        }

        return $pte;
    }

    private function criarConsolidacaoEnviada(PlanoTrabalho $pt, string $entregaId, string $pteId): void
    {
        $consId = (string) Str::uuid();
        DB::table('planos_trabalhos_consolidacoes')->insert([
            'id' => $consId,
            'plano_trabalho_id' => $pt->id,
            'status' => StatusEnum::CONCLUIDO->value,
            'data_inicio' => '2026-01-01',
            'data_fim' => '2026-01-31',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('planos_trabalhos_consolidacoes_contribuicoes')->insert([
            'id' => (string) Str::uuid(),
            'plano_trabalho_consolidacao_id' => $consId,
            'plano_trabalho_entrega_id' => $pteId,
            'plano_entrega_entrega_id' => $entregaId,
            'descricao' => 'Contribuição',
            'esforco_executado' => 50.00,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_entrega_sem_vinculos_retorna_lista_vazia(): void
    {
        $entrega = $this->novaEntrega();

        $pts = $this->repository->ptsComContribuicaoParaValidacaoDatas($entrega->id);

        $this->assertSame([], $pts);
    }

    public function test_pt_cancelado_e_excluido_sao_ignorados(): void
    {
        $entrega = $this->novaEntrega();

        $ptCancelado = PlanoTrabalho::factory()->create(['status' => StatusEnum::CANCELADO->value]);
        $this->vincularPt($entrega, $ptCancelado);

        $ptExcluido = PlanoTrabalho::factory()->create(['status' => StatusEnum::ATIVO->value]);
        $this->vincularPt($entrega, $ptExcluido, softDelete: true);

        $pts = $this->repository->ptsComContribuicaoParaValidacaoDatas($entrega->id);

        $this->assertSame([], $pts);
    }

    public function test_pt_com_contribuicao_e_retornado_com_status_e_vigencia(): void
    {
        $entrega = $this->novaEntrega();
        $pt = PlanoTrabalho::factory()->create([
            'status' => StatusEnum::ATIVO->value,
            'data_inicio' => '2026-01-01',
            'data_fim' => '2026-06-30',
        ]);
        $this->vincularPt($entrega, $pt);

        $pts = $this->repository->ptsComContribuicaoParaValidacaoDatas($entrega->id);

        $this->assertCount(1, $pts);
        $this->assertInstanceOf(PlanoTrabalhoValidacaoDatasDTO::class, $pts[0]);
        $this->assertSame($pt->id, $pts[0]->id);
        $this->assertSame(StatusEnum::ATIVO->value, $pts[0]->status);
        $this->assertSame('2026-01-01', $pts[0]->dataInicio);
        $this->assertSame('2026-06-30', $pts[0]->dataFim);
        $this->assertFalse($pts[0]->possuiPeriodoAvaliativoEnviado);
    }

    public function test_flag_de_periodo_avaliativo_enviado_verdadeira_quando_consolidacao_concluida(): void
    {
        $entrega = $this->novaEntrega();
        $pt = PlanoTrabalho::factory()->create(['status' => StatusEnum::ATIVO->value]);
        $pte = $this->vincularPt($entrega, $pt);
        $this->criarConsolidacaoEnviada($pt, $entrega->id, $pte->id);

        $pts = $this->repository->ptsComContribuicaoParaValidacaoDatas($entrega->id);

        $this->assertCount(1, $pts);
        $this->assertTrue($pts[0]->possuiPeriodoAvaliativoEnviado);
    }

    public function test_flag_de_periodo_avaliativo_enviado_verdadeira_quando_consolidacao_avaliada(): void
    {
        $entrega = $this->novaEntrega();
        $pt = PlanoTrabalho::factory()->create(['status' => StatusEnum::ATIVO->value]);
        $pte = $this->vincularPt($entrega, $pt);

        $consId = (string) Str::uuid();
        DB::table('planos_trabalhos_consolidacoes')->insert([
            'id' => $consId,
            'plano_trabalho_id' => $pt->id,
            'status' => StatusEnum::AVALIADO->value,
            'data_inicio' => '2026-01-01',
            'data_fim' => '2026-01-31',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('planos_trabalhos_consolidacoes_contribuicoes')->insert([
            'id' => (string) Str::uuid(),
            'plano_trabalho_consolidacao_id' => $consId,
            'plano_trabalho_entrega_id' => $pte->id,
            'plano_entrega_entrega_id' => $entrega->id,
            'descricao' => 'Contribuição',
            'esforco_executado' => 50.00,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $pts = $this->repository->ptsComContribuicaoParaValidacaoDatas($entrega->id);

        $this->assertCount(1, $pts);
        $this->assertTrue($pts[0]->possuiPeriodoAvaliativoEnviado);
    }
}
