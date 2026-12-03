<?php

namespace Tests\IntegrationTenant\V2\PlanoEntrega\Avaliacao;

use App\Exceptions\ForbiddenException;
use App\Exceptions\ValidateException;
use App\Models\Avaliacao;
use App\Models\PlanoEntrega;
use App\Models\Programa;
use App\Models\TipoAvaliacao;
use App\Models\TipoAvaliacaoNota;
use App\Models\Unidade;
use App\Models\Usuario;
use App\V2\PlanoEntrega\Avaliacao\DTOs\PlanoEntregaAvaliacaoCancelamentoDTO;
use App\V2\PlanoEntrega\Avaliacao\PlanoEntregaAvaliacaoService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Tests\DatabaseTenantTestCase;

/**
 * #2498 RN63-68: fluxo de cancelamento da avaliação do Plano de Entregas.
 */
class PlanoEntregaAvaliacaoCancelamentoFluxoTest extends DatabaseTenantTestCase
{
    private PlanoEntregaAvaliacaoService $service;
    private PlanoEntrega $plano;
    private Avaliacao $avaliacao;
    private Usuario $master;

    protected function setUp(): void
    {
        parent::setUp();

        \Illuminate\Support\Facades\Bus::fake();

        $this->service = app(PlanoEntregaAvaliacaoService::class);

        $tipoAvaliacao = TipoAvaliacao::factory()->create();
        $nota = $this->criarNota($tipoAvaliacao->id);

        $unidade = Unidade::factory()->create();
        $programa = Programa::factory()->create(['unidade_id' => $unidade->id]);
        $programa->tipo_avaliacao_plano_entrega_id = $tipoAvaliacao->id;
        $programa->save();

        $this->plano = PlanoEntrega::withoutEvents(fn () => PlanoEntrega::factory()->create([
            'unidade_id' => $unidade->id,
            'programa_id' => $programa->id,
            'status' => 'AVALIADO',
        ]));

        $this->avaliacao = new Avaliacao();
        $this->avaliacao->id = Str::uuid();
        $this->avaliacao->forceFill([
            'nota' => $nota->nota,
            'data_avaliacao' => now(),
            'justificativas' => [],
            'avaliador_id' => Usuario::factory()->create()->id,
            'plano_entrega_id' => $this->plano->id,
            'tipo_avaliacao_id' => $tipoAvaliacao->id,
            'tipo_avaliacao_nota_id' => $nota->id,
        ]);
        $this->avaliacao->save();

        $this->plano->avaliacao_id = $this->avaliacao->id;
        $this->plano->saveQuietly();

        $this->master = Usuario::factory()->create();
    }

    private function criarNota(string $tipoAvaliacaoId): TipoAvaliacaoNota
    {
        $model = new TipoAvaliacaoNota();
        $model->id = Str::uuid();
        $model->forceFill([
            'tipo_avaliacao_id' => $tipoAvaliacaoId,
            'sequencia' => 3,
            'nota' => 'Adequado',
            'descricao' => 'Adequado',
            'pergunta' => '',
            'aprova' => 1,
            'justifica' => 0,
            'icone' => 'fa-smile',
            'cor' => '#1351b4',
        ]);
        $model->save();

        return $model;
    }

    private function dto(): PlanoEntregaAvaliacaoCancelamentoDTO
    {
        return new PlanoEntregaAvaliacaoCancelamentoDTO(
            planoEntregaId: $this->plano->id,
            usuarioId: $this->master->id,
            justificativa: 'Avaliação realizada por engano.',
        );
    }

    public function test_master_cancela_avaliacao_preserva_historico_e_volta_para_aguardando_avaliacao(): void
    {
        $this->mockUsuarioComCapacidade(true);

        $this->service->cancelarAvaliacao($this->dto());

        // RN68.I: status volta para Aguardando Avaliação (CONCLUIDO) e desvincula a avaliação.
        $this->assertDatabaseHas('planos_entregas', [
            'id' => $this->plano->id,
            'status' => 'CONCLUIDO',
            'avaliacao_id' => null,
        ]);

        // RN68.II-IV: avaliação preservada, marcada como cancelada com justificativa/usuário.
        $avaliacao = Avaliacao::find($this->avaliacao->id);
        $this->assertNotNull($avaliacao);
        $this->assertNotNull($avaliacao->cancelada_em);
        $this->assertSame((string) $this->master->id, (string) $avaliacao->cancelada_por_id);
        $this->assertSame('Avaliação realizada por engano.', $avaliacao->justificativa_cancelamento);
        $this->assertTrue($avaliacao->isCancelada());

        // A avaliação cancelada NÃO deve mais ser retornada como avaliação vigente do plano.
        $vigente = app(\App\Repository\PlanoEntregaRepository::class)->buscarAvaliacao($this->plano->id);
        $this->assertNull($vigente);
    }

    public function test_nega_cancelamento_quando_usuario_nao_e_master(): void
    {
        $this->mockUsuarioComCapacidade(false);

        $this->expectException(ForbiddenException::class);
        $this->service->cancelarAvaliacao($this->dto());
    }

    public function test_rejeita_cancelamento_quando_plano_nao_esta_avaliado(): void
    {
        $this->plano->status = 'CONCLUIDO';
        $this->plano->saveQuietly();
        $this->mockUsuarioComCapacidade(true);

        $this->expectException(ValidateException::class);
        $this->service->cancelarAvaliacao($this->dto());
    }

    private function mockUsuarioComCapacidade(bool $tem): void
    {
        $usuario = \Mockery::mock(Usuario::class)->makePartial();
        $usuario->shouldReceive('hasPermissionTo')->with('MOD_PENT_CANC_AVAL')->andReturn($tem);
        Auth::shouldReceive('user')->andReturn($usuario);
        Auth::shouldReceive('id')->andReturn($this->master->id);
    }
}
