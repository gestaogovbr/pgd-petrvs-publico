<?php

namespace Tests\IntegrationTenant\V2\PlanoEntrega;

use App\Models\Audit;
use App\Models\PlanoEntrega;
use App\Models\PlanoEntregaEntrega;
use App\Models\Programa;
use App\Models\Unidade;
use App\Models\Usuario;
use App\V2\PlanoEntrega\Historico\HistoricoPlanoDataProvider;
use Tests\DatabaseTenantTestCase;

class HistoricoPlanoDataProviderTest extends DatabaseTenantTestCase
{
    private HistoricoPlanoDataProvider $provider;
    private PlanoEntrega $plano;
    private PlanoEntregaEntrega $entrega;
    private Usuario $usuario;

    protected function setUp(): void
    {
        parent::setUp();

        $this->provider = app(HistoricoPlanoDataProvider::class);
        $this->usuario = Usuario::factory()->create(['nome' => 'Chefe Teste']);
        $unidade = Unidade::factory()->create();
        $programa = Programa::factory()->create();

        $this->plano = PlanoEntrega::factory()->create([
            'unidade_id' => $unidade->id,
            'programa_id' => $programa->id,
            'criacao_usuario_id' => $this->usuario->id,
            'nome' => 'Plano X',
        ]);

        $this->entrega = PlanoEntregaEntrega::factory()->create([
            'plano_entrega_id' => $this->plano->id,
            'unidade_id' => $unidade->id,
        ]);

        // Auditoria criada automaticamente pelos factories é limpa para o teste ser determinístico.
        Audit::query()->delete();
    }

    private function audit(string $type, string $id, string $event, array $old, array $new): void
    {
        Audit::create([
            'user_id' => $this->usuario->id,
            'event' => $event,
            'auditable_type' => $type,
            'auditable_id' => $id,
            'old_values' => $old,
            'new_values' => $new,
        ]);
    }

    public function test_mapeia_incluir_editar_informacoes_gerais_e_editar_dados_da_entrega(): void
    {
        $this->audit(PlanoEntrega::class, $this->plano->id, 'created', [], ['nome' => 'Plano X']);
        $this->audit(PlanoEntrega::class, $this->plano->id, 'updated', ['nome' => 'Plano X'], ['nome' => 'Plano Y']);
        $this->audit(PlanoEntrega::class, $this->plano->id, 'updated', ['status' => 'HOMOLOGANDO'], ['status' => 'ATIVO']);
        $this->audit(PlanoEntregaEntrega::class, $this->entrega->id, 'updated', ['descricao' => 'A'], ['descricao' => 'B']);

        $historico = $this->provider->historico($this->plano);

        $acoes = array_column($historico, 'acao');
        $this->assertSame(['Incluir', 'Editar Informações Gerais', 'Homologação', 'Editar Dados da Entrega'], $acoes);

        // RN68: diff na Especificação da edição de Informações Gerais
        $this->assertSame('Nome: Plano X → Plano Y', $historico[1]['especificacao']);
        // RN68: diff na Especificação da edição de Dados da Entrega
        $this->assertSame('Descrição: A → B', $historico[3]['especificacao']);
        // RN69: sem diff aplicável
        $this->assertSame('Não se aplica', $historico[0]['especificacao']);
        $this->assertSame('Chefe Teste', $historico[0]['responsavel']);
    }

    public function test_ignora_transicoes_fora_da_rn67(): void
    {
        $this->audit(PlanoEntrega::class, $this->plano->id, 'updated', ['status' => 'INCLUIDO'], ['status' => 'HOMOLOGANDO']);
        $this->audit(PlanoEntrega::class, $this->plano->id, 'updated', ['status' => 'HOMOLOGANDO'], ['status' => 'INCLUIDO']);
        $this->audit(PlanoEntrega::class, $this->plano->id, 'updated', ['status' => 'ATIVO'], ['status' => 'CONCLUIDO']);

        $historico = $this->provider->historico($this->plano);

        $this->assertSame([], $historico);
    }

    public function test_avaliado_vira_avaliacao(): void
    {
        $this->audit(PlanoEntrega::class, $this->plano->id, 'updated', ['status' => 'CONCLUIDO'], ['status' => 'AVALIADO']);

        $historico = $this->provider->historico($this->plano);

        $this->assertCount(1, $historico);
        $this->assertSame('Avaliação', $historico[0]['acao']);
    }
}
