<?php

namespace Tests\IntegrationTenant\V2\PlanoEntrega;

use App\Enums\PlanoEntregaStatus;
use App\Models\Audit;
use App\Models\PlanoEntrega;
use App\Models\PlanoEntregaCiencia;
use App\Models\PlanoEntregaEntrega;
use App\Models\Programa;
use App\Models\Unidade;
use App\Models\UnidadeIntegranteAtribuicao;
use App\Models\Usuario;
use App\Repository\PlanoEntregaCienciaRepository;
use App\V2\PlanoEntrega\Ciencia\PlanoEntregaCienciaService;
use App\V2\PlanoEntrega\DTOs\PlanoEntregaUpdateDTO;
use App\V2\PlanoEntrega\PlanoEntregaLifecycleService;
use Illuminate\Support\Facades\Auth;
use Tests\DatabaseTenantTestCase;

/**
 * #2461 RN28-RN31: fluxo ponta-a-ponta da Pendência de Ciência com BD real.
 *
 * NOTA: o pacote de auditoria (owen-it) não materializa audits no harness de teste
 * (auditoria em console desabilitada). Em produção a edição do PE gera o audit
 * automaticamente; aqui semeamos o registro `updated` em `audits` para exercer o
 * vínculo real (FK), a criação da ciência pelo hook e os fluxos de confirmar/reverter.
 */
class PlanoEntregaCienciaFluxoTest extends DatabaseTenantTestCase
{
    private PlanoEntregaLifecycleService $lifecycle;
    private PlanoEntregaCienciaService $cienciaService;
    private PlanoEntregaCienciaRepository $cienciaRepository;

    private Unidade $unidadeSuperior;
    private Unidade $unidadeExecutora;
    private Programa $programa;
    private Usuario $gestorExecutora;
    private Usuario $chefeSuperior;
    private PlanoEntrega $plano;
    private ?string $usuarioLogadoId = null;

    protected function setUp(): void
    {
        parent::setUp();

        \Illuminate\Support\Facades\Bus::fake();
        Auth::shouldReceive('id')->andReturnUsing(fn () => $this->usuarioLogadoId);

        $this->lifecycle = app(PlanoEntregaLifecycleService::class);
        $this->cienciaService = app(PlanoEntregaCienciaService::class);
        $this->cienciaRepository = app(PlanoEntregaCienciaRepository::class);

        $this->unidadeSuperior = Unidade::factory()->create(['executora' => true]);
        $this->unidadeExecutora = Unidade::factory()->create([
            'executora' => true,
            'unidade_pai_id' => $this->unidadeSuperior->id,
        ]);

        $this->programa = Programa::factory()->create([
            'unidade_id' => $this->unidadeExecutora->id,
            'data_inicio' => '2026-01-01',
            'data_fim' => '2026-12-31',
        ]);

        $this->gestorExecutora = Usuario::factory()->create();
        $this->chefeSuperior = Usuario::factory()->create();

        UnidadeIntegranteAtribuicao::factory()
            ->paraUsuarioUnidade($this->gestorExecutora->id, $this->unidadeExecutora->id)
            ->gestor()->create();
        UnidadeIntegranteAtribuicao::factory()
            ->paraUsuarioUnidade($this->chefeSuperior->id, $this->unidadeSuperior->id)
            ->gestor()->create();

        $this->plano = PlanoEntrega::factory()->create([
            'unidade_id' => $this->unidadeExecutora->id,
            'programa_id' => $this->programa->id,
            'criacao_usuario_id' => $this->gestorExecutora->id,
            'nome' => 'Nome Original',
            'data_inicio' => '2026-02-01 00:00:00',
            'data_fim' => '2026-06-30 00:00:00',
            'status' => PlanoEntregaStatus::ATIVO->value,
        ]);

        PlanoEntregaEntrega::factory()->create([
            'plano_entrega_id' => $this->plano->id,
            'unidade_id' => $this->unidadeExecutora->id,
            'data_inicio' => '2026-02-01 00:00:00',
            'data_fim' => '2026-06-30 00:00:00',
        ]);
    }

    /**
     * Semeia o audit `updated` que o owen-it geraria em produção ao editar o PE,
     * capturando o valor anterior de `nome`.
     */
    private function semearAuditDaEdicao(string $nomeAnterior, string $nomeNovo): Audit
    {
        return Audit::create([
            'user_id' => $this->gestorExecutora->id,
            'event' => 'updated',
            'auditable_type' => PlanoEntrega::class,
            'auditable_id' => $this->plano->id,
            'old_values' => ['nome' => $nomeAnterior],
            'new_values' => ['nome' => $nomeNovo],
        ]);
    }

    private function editarComoGestor(string $novoNome): void
    {
        $this->semearAuditDaEdicao($this->plano->nome, $novoNome);

        $this->usuarioLogadoId = $this->gestorExecutora->id;

        $dto = PlanoEntregaUpdateDTO::fromArray([
            'nome' => $novoNome,
            'unidade_id' => $this->unidadeExecutora->id,
            'programa_id' => $this->programa->id,
            'data_inicio' => '2026-02-01',
            'data_fim' => '2026-06-30',
        ], $this->plano->id);

        $this->lifecycle->editar($dto);
    }

    public function test_editar_plano_em_execucao_cria_ciencia_pendente_apontando_para_o_audit(): void
    {
        $this->editarComoGestor('Nome Editado');

        $ciencia = PlanoEntregaCiencia::where('plano_entrega_id', $this->plano->id)->first();

        $this->assertNotNull($ciencia, 'A edição de PE Em Execução deve criar uma pendência de ciência.');
        $this->assertSame($this->unidadeSuperior->id, $ciencia->unidade_id, 'A ciência deve ser dirigida à unidade imediatamente superior.');
        $this->assertNull($ciencia->confirmado_at, 'A ciência recém-criada deve estar pendente.');
        $this->assertNotNull($ciencia->audit, 'A ciência deve apontar para o registro de auditoria da edição.');
        $this->assertSame('updated', $ciencia->audit->event);
        $this->assertSame('Nome Original', $ciencia->audit->old_values['nome'] ?? null);
    }

    public function test_confirmar_encerra_a_pendencia_sem_alterar_o_plano(): void
    {
        $this->editarComoGestor('Nome Editado');
        $this->plano->update(['nome' => 'Nome Editado']);
        $ciencia = PlanoEntregaCiencia::where('plano_entrega_id', $this->plano->id)->firstOrFail();

        $this->usuarioLogadoId = $this->chefeSuperior->id;
        $this->cienciaService->confirmar($ciencia->id);

        $ciencia->refresh();
        $this->assertNotNull($ciencia->confirmado_at, 'A ciência deve ficar registrada (confirmado_at preenchido).');
        $this->assertSame($this->chefeSuperior->id, $ciencia->usuario_ciente_id);

        $this->assertSame('Nome Editado', $this->plano->fresh()->nome, 'Confirmar não deve reverter a alteração.');
        $this->assertSame(0, $this->cienciaRepository->countPendentesPorUnidades([$this->unidadeSuperior->id]));
    }

    public function test_ciencia_pendente_e_contabilizada_para_a_unidade_superior(): void
    {
        $this->editarComoGestor('Nome Editado');

        $this->assertSame(1, $this->cienciaRepository->countPendentesPorUnidades([$this->unidadeSuperior->id]));
        $this->assertSame(0, $this->cienciaRepository->countPendentesPorUnidades([$this->unidadeExecutora->id]));
    }

    /**
     * #2461 RN28-31: inclusão de nova Entrega em plano Em Execução gera ciência para a
     * unidade superior, apontando para o audit `created` da Entrega.
     */
    public function test_incluir_entrega_em_plano_em_execucao_cria_ciencia_pendente(): void
    {
        $this->usuarioLogadoId = $this->gestorExecutora->id;

        $registrar = app(\App\V2\PlanoEntrega\Ciencia\PlanoEntregaCienciaRegistrar::class);

        $entrega = PlanoEntregaEntrega::factory()->create([
            'plano_entrega_id' => $this->plano->id,
            'unidade_id' => $this->unidadeExecutora->id,
            'data_inicio' => '2026-02-01 00:00:00',
            'data_fim' => '2026-06-30 00:00:00',
        ]);

        // Semeia o audit `created` que o owen-it geraria ao incluir a Entrega.
        Audit::create([
            'user_id' => $this->gestorExecutora->id,
            'event' => 'created',
            'auditable_type' => PlanoEntregaEntrega::class,
            'auditable_id' => $entrega->id,
            'old_values' => [],
            'new_values' => ['descricao_entrega' => 'Nova Entrega'],
        ]);

        $registrar->registrarInclusaoEntrega($this->plano, $entrega);

        $ciencia = PlanoEntregaCiencia::where('plano_entrega_id', $this->plano->id)->first();

        $this->assertNotNull($ciencia, 'Incluir Entrega em PE Em Execução deve criar ciência.');
        $this->assertSame($this->unidadeSuperior->id, $ciencia->unidade_id);
        $this->assertNull($ciencia->confirmado_at);
        $this->assertSame('created', $ciencia->audit->event);
    }

    /**
     * #2461 RN28-31: alteração de campos de meta de uma Entrega em plano Em Execução
     * gera ciência para a unidade superior, apontando para o audit `updated` da Entrega.
     */
    public function test_alterar_meta_de_entrega_em_plano_em_execucao_cria_ciencia_pendente(): void
    {
        $this->usuarioLogadoId = $this->gestorExecutora->id;

        $registrar = app(\App\V2\PlanoEntrega\Ciencia\PlanoEntregaCienciaRegistrar::class);

        $entrega = PlanoEntregaEntrega::factory()->create([
            'plano_entrega_id' => $this->plano->id,
            'unidade_id' => $this->unidadeExecutora->id,
            'data_inicio' => '2026-02-01 00:00:00',
            'data_fim' => '2026-06-30 00:00:00',
        ]);

        Audit::create([
            'user_id' => $this->gestorExecutora->id,
            'event' => 'updated',
            'auditable_type' => PlanoEntregaEntrega::class,
            'auditable_id' => $entrega->id,
            'old_values' => ['meta' => ['quantitativo' => 10]],
            'new_values' => ['meta' => ['quantitativo' => 20]],
        ]);

        $registrar->registrarAlteracaoMetaEntrega($this->plano, $entrega);

        $ciencia = PlanoEntregaCiencia::where('plano_entrega_id', $this->plano->id)->first();

        $this->assertNotNull($ciencia, 'Alterar meta de Entrega em PE Em Execução deve criar ciência.');
        $this->assertSame($this->unidadeSuperior->id, $ciencia->unidade_id);
        $this->assertSame('updated', $ciencia->audit->event);
    }
}
