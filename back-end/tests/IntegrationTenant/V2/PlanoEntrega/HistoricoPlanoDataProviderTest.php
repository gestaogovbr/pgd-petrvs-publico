<?php

namespace Tests\IntegrationTenant\V2\PlanoEntrega;

use App\Models\Audit;
use App\Models\Avaliacao;
use App\Models\PlanoEntrega;
use App\Models\PlanoEntregaEntrega;
use App\Models\Programa;
use App\Models\TipoAvaliacao;
use App\Models\TipoAvaliacaoNota;
use App\Models\Unidade;
use App\Models\Usuario;
use App\V2\PlanoEntrega\Historico\HistoricoPlanoDataProvider;
use Illuminate\Support\Str;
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
            'descricao_entrega' => 'Entrega Alfa',
        ]);

        // Auditoria criada automaticamente pelos factories é limpa para o teste ser determinístico.
        Audit::query()->delete();
    }

    private function audit(string $type, string $id, string $event, array $old, array $new, ?string $tags = null): Audit
    {
        return Audit::create([
            'user_id' => $this->usuario->id,
            'event' => $event,
            'auditable_type' => $type,
            'auditable_id' => $id,
            'old_values' => $old,
            'new_values' => $new,
            'tags' => $tags,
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
        $this->assertSame(
            ['Incluir', 'Editar Informações Gerais', 'Homologação', 'Editar Dados da Entrega (' . $this->entrega->id . ')'],
            $acoes
        );

        // RN68: diff na Especificação da edição de Informações Gerais
        $this->assertSame('Nome: Plano X → Plano Y', $historico[1]['especificacao']);
        // RN68: diff na Especificação da edição de Dados da Entrega
        $this->assertSame('Nome da Entrega: A → B', $historico[3]['especificacao']);
        // RN69: sem diff aplicável
        $this->assertSame('Não se aplica', $historico[0]['especificacao']);
        $this->assertSame('Chefe Teste', $historico[0]['responsavel']);
    }

    public function test_criacao_de_entrega_vira_acao_incluir_entrega(): void
    {
        // #2461 Ajuste 3: a inclusão da Entrega (event=created) passa a ser registrada
        // como "Incluir Entrega" no histórico, para dar visibilidade/ciência à chefia superior.
        $this->audit(
            PlanoEntregaEntrega::class,
            $this->entrega->id,
            'created',
            [],
            ['descricao' => 'teste', 'descricao_entrega' => 'x', 'meta' => ['quantitativo' => 1]]
        );

        $historico = $this->provider->historico($this->plano);

        $this->assertCount(1, $historico);
        $this->assertSame('Incluir Entrega (' . $this->entrega->id . ')', $historico[0]['acao']);
        $this->assertStringContainsString('Nome da Entrega: (vazio) → teste', $historico[0]['especificacao']);
        $this->assertStringContainsString('Meta: (vazio) → 1', $historico[0]['especificacao']);
    }

    public function test_transicoes_de_ciclo_de_vida_da_entrega_viram_acoes_especificas(): void
    {
        $id = $this->entrega->id;
        // iniciada: INCLUIDO -> EM_ANDAMENTO
        $this->audit(PlanoEntregaEntrega::class, $id, 'updated', ['situacao' => 'INCLUIDO'], ['situacao' => 'EM_ANDAMENTO']);
        // pausada
        $this->audit(PlanoEntregaEntrega::class, $id, 'updated', ['situacao' => 'EM_ANDAMENTO'], ['situacao' => 'PAUSADA']);
        // continuada: PAUSADA -> EM_ANDAMENTO
        $this->audit(PlanoEntregaEntrega::class, $id, 'updated', ['situacao' => 'PAUSADA'], ['situacao' => 'EM_ANDAMENTO']);
        // finalizada
        $this->audit(PlanoEntregaEntrega::class, $id, 'updated', ['situacao' => 'EM_ANDAMENTO'], ['situacao' => 'FINALIZADA']);
        // finalizacao cancelada: FINALIZADA -> EM_ANDAMENTO
        $this->audit(PlanoEntregaEntrega::class, $id, 'updated', ['situacao' => 'FINALIZADA'], ['situacao' => 'EM_ANDAMENTO']);

        $historico = $this->provider->historico($this->plano);

        $acoes = array_column($historico, 'acao');
        $this->assertSame([
            "Entrega iniciada ($id)",
            "Entrega pausada ($id)",
            "Entrega continuada ($id)",
            "Entrega finalizada ($id)",
            "Finalização da Entrega cancelada ($id)",
        ], $acoes);
        // transições não têm diff aplicável (RN69)
        $this->assertSame('Não se aplica', $historico[0]['especificacao']);
    }

    public function test_formata_meta_como_quantitativo_e_booleanos_como_sim_nao(): void
    {
        $this->audit(
            PlanoEntregaEntrega::class,
            $this->entrega->id,
            'updated',
            ['meta' => '{"quantitativo":0.4}', 'repeticao_ativa' => 0, 'iniciar_automaticamente' => 0],
            ['meta' => ['quantitativo' => 3], 'repeticao_ativa' => true, 'iniciar_automaticamente' => 0]
        );

        $historico = $this->provider->historico($this->plano);

        $this->assertCount(1, $historico);
        $espec = $historico[0]['especificacao'];

        // meta exibe o quantitativo, nao o JSON cru
        $this->assertStringContainsString('Meta: 0.4 → 3', $espec);
        // booleano que mudou: Nao → Sim
        $this->assertStringContainsString('Repetição da Meta: Não → Sim', $espec);
        // booleano inalterado (0 vs 0) NAO aparece
        $this->assertStringNotContainsString('Iniciar Automaticamente', $espec);
        // separador por quebra de linha
        $this->assertStringContainsString("\n", $espec);
    }

    public function test_ignora_transicoes_fora_da_rn67(): void
    {
        $this->audit(PlanoEntrega::class, $this->plano->id, 'updated', ['status' => 'INCLUIDO'], ['status' => 'HOMOLOGANDO']);
        $this->audit(PlanoEntrega::class, $this->plano->id, 'updated', ['status' => 'HOMOLOGANDO'], ['status' => 'INCLUIDO']);
        $this->audit(PlanoEntrega::class, $this->plano->id, 'updated', ['status' => 'ATIVO'], ['status' => 'CONCLUIDO']);

        $historico = $this->provider->historico($this->plano);

        $this->assertSame([], $historico);
    }

    public function test_status_avaliado_isolado_nao_gera_linha_duplicada(): void
    {
        // A linha "Avaliação" vem do vínculo avaliacao_id; a transição de status não duplica.
        $this->audit(PlanoEntrega::class, $this->plano->id, 'updated', ['status' => 'CONCLUIDO'], ['status' => 'AVALIADO']);
        $this->audit(PlanoEntrega::class, $this->plano->id, 'updated', ['status' => 'AVALIADO'], ['status' => 'CONCLUIDO']);

        $this->assertSame([], $this->provider->historico($this->plano));
    }

    public function test_avaliacao_exibe_nota_e_justificativa(): void
    {
        // Nota com dupla codificação JSON, como gravada pelo fluxo V2.
        $avaliacao = $this->criarAvaliacao(['nota' => '"Adequado"', 'justificativa' => "Entregas\nconcluídas."]);
        $this->audit(PlanoEntrega::class, $this->plano->id, 'updated', ['avaliacao_id' => null], ['avaliacao_id' => $avaliacao->id]);
        $this->audit(PlanoEntrega::class, $this->plano->id, 'updated', ['status' => 'CONCLUIDO'], ['status' => 'AVALIADO']);

        $historico = $this->provider->historico($this->plano);

        $this->assertCount(1, $historico);
        $this->assertSame('Avaliação', $historico[0]['acao']);
        $this->assertSame('Chefe Teste', $historico[0]['responsavel']);
        $this->assertSame("Nota: Adequado\nJustificativa: Entregas concluídas.", $historico[0]['especificacao']);
    }

    public function test_cancelamento_exibe_avaliacao_cancelada_e_motivo(): void
    {
        $avaliador = Usuario::factory()->create(['nome' => 'Chefe Superior']);
        $avaliacao = $this->criarAvaliacao([
            'avaliador_id' => $avaliador->id,
            'data_avaliacao' => '2026-10-28 10:15:00',
            'justificativa' => 'Bom trabalho.',
            'cancelada_em' => '2026-10-29 17:00:00',
            'cancelada_por_id' => $this->usuario->id,
            'justificativa_cancelamento' => 'xpto',
        ]);
        $this->audit(PlanoEntrega::class, $this->plano->id, 'updated', ['avaliacao_id' => null], ['avaliacao_id' => $avaliacao->id]);
        $this->audit(PlanoEntrega::class, $this->plano->id, 'updated', ['avaliacao_id' => $avaliacao->id], ['avaliacao_id' => null]);
        $this->audit(PlanoEntrega::class, $this->plano->id, 'updated', ['status' => 'AVALIADO'], ['status' => 'CONCLUIDO']);

        $historico = $this->provider->historico($this->plano);

        $this->assertSame(['Avaliação', 'Cancelamento da Avaliação'], array_column($historico, 'acao'));
        $this->assertSame('Chefe Teste', $historico[1]['responsavel']);
        $this->assertSame(implode("\n", [
            'Nota cancelada: Adequado',
            'Avaliador: Chefe Superior',
            'Data da avaliação: 28/10/2026 10:15',
            'Justificativa da avaliação: Bom trabalho.',
            'Motivo do cancelamento: xpto',
        ]), $historico[1]['especificacao']);
    }

    public function test_avaliacao_nao_encontrada_exibe_nao_se_aplica(): void
    {
        $this->audit(PlanoEntrega::class, $this->plano->id, 'updated', ['avaliacao_id' => 'inexistente'], ['avaliacao_id' => null]);

        $historico = $this->provider->historico($this->plano);

        $this->assertSame('Cancelamento da Avaliação', $historico[0]['acao']);
        $this->assertSame('Não se aplica', $historico[0]['especificacao']);
    }

    /**
     * @param array<string, mixed> $attrs
     */
    private function criarAvaliacao(array $attrs = []): Avaliacao
    {
        $tipoAvaliacao = TipoAvaliacao::factory()->create();
        $nota = new TipoAvaliacaoNota();
        $nota->id = Str::uuid()->toString();
        $nota->forceFill([
            'tipo_avaliacao_id' => $tipoAvaliacao->id,
            'sequencia' => 1,
            'nota' => 'Adequado',
            'descricao' => 'Adequado',
            'pergunta' => '',
            'aprova' => 1,
            'justifica' => 0,
            'icone' => 'fa-smile',
            'cor' => '#1351b4',
        ]);
        $nota->saveQuietly();

        $avaliacao = new Avaliacao();
        $avaliacao->id = Str::uuid()->toString();
        $avaliacao->forceFill(array_merge([
            'nota' => 'Adequado',
            'data_avaliacao' => '2026-10-28 10:00:00',
            'justificativas' => [],
            'avaliador_id' => $this->usuario->id,
            'plano_entrega_id' => $this->plano->id,
            'tipo_avaliacao_id' => $tipoAvaliacao->id,
            'tipo_avaliacao_nota_id' => $nota->id,
        ], $attrs));
        $avaliacao->saveQuietly();

        return $avaliacao;
    }

    public function test_ciencia_confirmada_vem_no_campo_ciencia_da_edicao(): void
    {
        $chefe = \App\Models\Usuario::factory()->create(['nome' => 'Chefe Superior']);

        $auditEdicao = $this->audit(
            PlanoEntrega::class,
            $this->plano->id,
            'updated',
            ['nome' => 'Plano X'],
            ['nome' => 'Plano Y'],
        );

        \App\Models\PlanoEntregaCiencia::factory()->create([
            'plano_entrega_id' => $this->plano->id,
            'audit_id' => $auditEdicao->id,
            'unidade_id' => $this->plano->unidade_id,
            'usuario_ciente_id' => $chefe->id,
            'confirmado_at' => '2026-05-10 14:30:00',
        ]);

        $historico = $this->provider->historico($this->plano);

        $this->assertCount(1, $historico);
        $this->assertSame('Editar Informações Gerais', $historico[0]['acao']);
        $this->assertSame('Ciência dada por Chefe Superior em 10/05/2026 14:30', $historico[0]['ciencia']);
    }

    public function test_ciencia_pendente_vem_no_campo_ciencia_da_edicao(): void
    {
        $auditEdicao = $this->audit(
            PlanoEntrega::class,
            $this->plano->id,
            'updated',
            ['nome' => 'Plano X'],
            ['nome' => 'Plano Y'],
        );

        \App\Models\PlanoEntregaCiencia::factory()->create([
            'plano_entrega_id' => $this->plano->id,
            'audit_id' => $auditEdicao->id,
            'unidade_id' => $this->plano->unidade_id,
            'confirmado_at' => null,
        ]);

        $historico = $this->provider->historico($this->plano);

        $this->assertCount(1, $historico);
        $this->assertSame('Ciência pendente', $historico[0]['ciencia']);
    }

    public function test_acoes_sem_ciencia_tem_campo_ciencia_nulo(): void
    {
        $this->audit(PlanoEntrega::class, $this->plano->id, 'created', [], ['nome' => 'Plano X']);

        $historico = $this->provider->historico($this->plano);

        $this->assertCount(1, $historico);
        $this->assertNull($historico[0]['ciencia']);
    }
}
