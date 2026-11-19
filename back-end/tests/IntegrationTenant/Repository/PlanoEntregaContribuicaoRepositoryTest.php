<?php

namespace Tests\IntegrationTenant\Repository;

use App\Enums\StatusEnum;
use App\Enums\UsuarioSituacaoSiape;
use App\Models\PlanoEntrega;
use App\Models\PlanoEntregaEntrega;
use App\Models\Usuario;
use App\Models\UnidadeIntegrante;
use App\Models\UnidadeIntegranteAtribuicao;
use App\Repository\PlanoEntregaContribuicaoRepository;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Str;
use Tests\DatabaseTenantTestCase;

class PlanoEntregaContribuicaoRepositoryTest extends DatabaseTenantTestCase
{
    protected PlanoEntregaContribuicaoRepository $repository;

    protected function setUp(): void
    {
        parent::setUp();
        Bus::fake();
        $this->repository = app(PlanoEntregaContribuicaoRepository::class);
    }

    private function participante(string $unidadeId, string $atribuicao = 'LOTADO', string $participaPgd = 'sim'): Usuario
    {
        $usuario = Usuario::factory()->create();
        $usuario->forceFill(['participa_pgd' => $participaPgd])->save();

        $integrante = UnidadeIntegrante::firstOrCreate(['usuario_id' => $usuario->id, 'unidade_id' => $unidadeId]);
        UnidadeIntegranteAtribuicao::factory()->create([
            'unidade_integrante_id' => $integrante->id,
            'atribuicao' => $atribuicao,
        ]);

        return $usuario;
    }

    public function testSubstituirDoPlanoCriaMatriz(): void
    {
        $plano = PlanoEntrega::factory()->create();
        $entrega = PlanoEntregaEntrega::factory()->forPlanoEntrega($plano)->create();
        $usuario = $this->participante($plano->unidade_id);

        $this->repository->substituirDoPlano($plano->id, [
            ['plano_entrega_entrega_id' => $entrega->id, 'usuario_id' => $usuario->id, 'percentual' => 42.5],
        ]);

        $this->assertDatabaseHas('planos_entregas_contribuicoes', [
            'plano_entrega_id' => $plano->id,
            'plano_entrega_entrega_id' => $entrega->id,
            'usuario_id' => $usuario->id,
            'percentual' => 42.5,
        ]);

        $matriz = $this->repository->matrizPorPlano($plano->id);
        $this->assertSame(42.5, $matriz[$entrega->id][$usuario->id]);
    }

    public function testSubstituirDoPlanoRemoveAnterioresRN11(): void
    {
        $plano = PlanoEntrega::factory()->create();
        $entrega = PlanoEntregaEntrega::factory()->forPlanoEntrega($plano)->create();
        $usuario = $this->participante($plano->unidade_id);

        $this->repository->substituirDoPlano($plano->id, [
            ['plano_entrega_entrega_id' => $entrega->id, 'usuario_id' => $usuario->id, 'percentual' => 10],
        ]);

        // Novo salvamento substitui integralmente (sem a definição anterior).
        $this->repository->substituirDoPlano($plano->id, [
            ['plano_entrega_entrega_id' => $entrega->id, 'usuario_id' => $usuario->id, 'percentual' => 80],
        ]);

        $matriz = $this->repository->matrizPorPlano($plano->id);
        $this->assertSame(80.0, $matriz[$entrega->id][$usuario->id]);
        $this->assertDatabaseCount('planos_entregas_contribuicoes', 1);
    }

    public function testSubstituirDoPlanoVazioLimpaTudo(): void
    {
        $plano = PlanoEntrega::factory()->create();
        $entrega = PlanoEntregaEntrega::factory()->forPlanoEntrega($plano)->create();
        $usuario = $this->participante($plano->unidade_id);

        $this->repository->substituirDoPlano($plano->id, [
            ['plano_entrega_entrega_id' => $entrega->id, 'usuario_id' => $usuario->id, 'percentual' => 10],
        ]);
        $this->repository->substituirDoPlano($plano->id, []);

        $this->assertDatabaseCount('planos_entregas_contribuicoes', 0);
        $this->assertSame([], $this->repository->matrizPorPlano($plano->id));
    }

    public function testParticipantesDaUnidadeFiltraPorPgdEVinculo(): void
    {
        $plano = PlanoEntrega::factory()->create();
        $unidadeId = $plano->unidade_id;

        $lotado = $this->participante($unidadeId, 'LOTADO', 'sim');
        $vinculado = $this->participante($unidadeId, 'COLABORADOR', 'sim');
        $naoParticipante = $this->participante($unidadeId, 'LOTADO', 'não');

        $ids = array_column($this->repository->participantesDaUnidade($unidadeId), 'id');

        $this->assertContains($lotado->id, $ids);
        $this->assertContains($vinculado->id, $ids);
        $this->assertNotContains($naoParticipante->id, $ids);
    }

    public function testParticipantesDaUnidadeExcluiSituacaoSiapeInativa(): void
    {
        $plano = PlanoEntrega::factory()->create();
        $unidadeId = $plano->unidade_id;

        $ativo = $this->participante($unidadeId);
        $ativo->forceFill(['situacao_siape' => UsuarioSituacaoSiape::ATIVO->value])->save();
        $ativoTemporario = $this->participante($unidadeId);
        $ativoTemporario->forceFill(['situacao_siape' => UsuarioSituacaoSiape::ATIVO_TEMPORARIO->value])->save();
        $inativo = $this->participante($unidadeId);
        $inativo->forceFill(['situacao_siape' => UsuarioSituacaoSiape::INATIVO->value])->save();

        $ids = array_column($this->repository->participantesDaUnidade($unidadeId), 'id');

        $this->assertContains($ativo->id, $ids);
        $this->assertContains($ativoTemporario->id, $ids);
        $this->assertNotContains($inativo->id, $ids);
    }

    public function testParticipantesDaUnidadeUsaNomeSocialQuandoDisponivel(): void
    {
        $plano = PlanoEntrega::factory()->create();
        $usuario = $this->participante($plano->unidade_id);
        $usuario->forceFill(['nome' => 'Maria Souza', 'nome_social' => 'Mel Souza'])->save();

        $participantes = $this->repository->participantesDaUnidade($plano->unidade_id);
        $alvo = collect($participantes)->firstWhere('id', $usuario->id);

        $this->assertNotNull($alvo);
        $this->assertSame('Mel Souza', $alvo['nome']);
    }

    public function testDisponiveisParaParticipanteRetornaContribuicoesDaChefia(): void
    {
        $plano = PlanoEntrega::factory()->create(['status' => StatusEnum::ATIVO->value]);
        $entrega = PlanoEntregaEntrega::factory()->forPlanoEntrega($plano)->create([
            'data_inicio' => '2024-01-01',
            'data_fim' => '2024-12-31',
        ]);
        $usuario = $this->participante($plano->unidade_id);

        $this->repository->substituirDoPlano($plano->id, [
            ['plano_entrega_entrega_id' => $entrega->id, 'usuario_id' => $usuario->id, 'percentual' => 55],
        ]);

        $disponiveis = $this->repository->disponiveisParaParticipante(
            $usuario->id,
            $plano->unidade_id,
            '2024-06-01',
            '2024-06-30',
        );

        $this->assertCount(1, $disponiveis);
        $this->assertSame($entrega->id, $disponiveis[0]['plano_entrega_entrega_id']);
        $this->assertSame(55.0, $disponiveis[0]['percentual']);
    }

    public function testDisponiveisParaParticipanteIncluiEntregaComDataFimNula(): void
    {
        $plano = PlanoEntrega::factory()->create(['status' => StatusEnum::ATIVO->value]);
        $entrega = PlanoEntregaEntrega::factory()->forPlanoEntrega($plano)->create([
            'data_inicio' => '2024-01-01',
            'data_fim' => null,
        ]);
        $usuario = $this->participante($plano->unidade_id);

        $this->repository->substituirDoPlano($plano->id, [
            ['plano_entrega_entrega_id' => $entrega->id, 'usuario_id' => $usuario->id, 'percentual' => 20],
        ]);

        $disponiveis = $this->repository->disponiveisParaParticipante(
            $usuario->id,
            $plano->unidade_id,
            '2025-01-01',
            '2025-12-31',
        );

        $this->assertCount(1, $disponiveis, 'Entrega sem data_fim é vigente e deve ter interseção.');
    }

    public function testDisponiveisParaParticipanteDescartaEntregaSemIntersecaoDePeriodo(): void
    {
        $plano = PlanoEntrega::factory()->create(['status' => StatusEnum::ATIVO->value]);
        $usuario = $this->participante($plano->unidade_id);

        // Entrega totalmente antes da vigência do PT.
        $antes = PlanoEntregaEntrega::factory()->forPlanoEntrega($plano)->create([
            'data_inicio' => '2023-01-01',
            'data_fim' => '2023-12-31',
        ]);
        // Entrega totalmente depois da vigência do PT.
        $depois = PlanoEntregaEntrega::factory()->forPlanoEntrega($plano)->create([
            'data_inicio' => '2025-01-01',
            'data_fim' => '2025-12-31',
        ]);
        // Entrega com interseção.
        $dentro = PlanoEntregaEntrega::factory()->forPlanoEntrega($plano)->create([
            'data_inicio' => '2024-06-01',
            'data_fim' => '2024-07-31',
        ]);

        $this->repository->substituirDoPlano($plano->id, [
            ['plano_entrega_entrega_id' => $antes->id, 'usuario_id' => $usuario->id, 'percentual' => 10],
            ['plano_entrega_entrega_id' => $depois->id, 'usuario_id' => $usuario->id, 'percentual' => 20],
            ['plano_entrega_entrega_id' => $dentro->id, 'usuario_id' => $usuario->id, 'percentual' => 30],
        ]);

        $disponiveis = $this->repository->disponiveisParaParticipante(
            $usuario->id,
            $plano->unidade_id,
            '2024-01-01',
            '2024-12-31',
        );

        $ids = array_column($disponiveis, 'plano_entrega_entrega_id');
        $this->assertSame([$dentro->id], $ids, 'Apenas a entrega com interseção de período deve aparecer.');
    }

    public function testContribuicaoOrfaNaoApareceAposEntregaExcluida(): void
    {
        $plano = PlanoEntrega::factory()->create(['status' => StatusEnum::ATIVO->value]);
        $entrega = PlanoEntregaEntrega::factory()->forPlanoEntrega($plano)->create([
            'data_inicio' => '2024-01-01',
            'data_fim' => '2024-12-31',
        ]);
        $usuario = $this->participante($plano->unidade_id);

        $this->repository->substituirDoPlano($plano->id, [
            ['plano_entrega_entrega_id' => $entrega->id, 'usuario_id' => $usuario->id, 'percentual' => 30],
        ]);

        // Entrega é excluída (soft delete): a contribuição vira órfã.
        // Soft-delete direto no banco para não acionar observers que dependem de
        // tabelas ausentes no schema estático de teste (ex.: acompanhamento especial).
        \Illuminate\Support\Facades\DB::table('planos_entregas_entregas')
            ->where('id', $entrega->id)
            ->update(['deleted_at' => now()]);

        $disponiveis = $this->repository->disponiveisParaParticipante(
            $usuario->id,
            $plano->unidade_id,
            '2024-06-01',
            '2024-06-30',
        );

        $this->assertSame([], $disponiveis, 'Contribuição vinculada a entrega excluída não deve aparecer.');
    }

    /**
     * RN25: apenas contribuições de PE Em execução (ATIVO) ficam disponíveis
     * ao PT; os demais status não expõem valores.
     */
    public function testDisponiveisParaParticipanteRetornaSomentePeAtivoRN25(): void
    {
        $statuses = [
            'INCLUIDO',
            'HOMOLOGANDO',
            'ATIVO',
            'CONCLUIDO',
            'AVALIADO',
            'SUSPENSO',
        ];

        // Um PE (e seu participante) por status — a consulta filtra por unidade,
        // então cada PE precisa de unidade própria para não interferir nos demais.
        $entregaAtivo = null;
        $unidades = [];
        foreach ($statuses as $status) {
            $plano = PlanoEntrega::factory()->create(['status' => $status]);
            $usuario = $this->participante($plano->unidade_id);
            $entrega = PlanoEntregaEntrega::factory()->forPlanoEntrega($plano)->create([
                'data_inicio' => '2024-01-01',
                'data_fim' => '2024-12-31',
            ]);

            \Illuminate\Support\Facades\DB::table('planos_entregas_contribuicoes')->insert([
                'id' => Str::uuid(),
                'plano_entrega_id' => $plano->id,
                'plano_entrega_entrega_id' => $entrega->id,
                'usuario_id' => $usuario->id,
                'percentual' => 50,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $unidades[] = ['unidade_id' => $plano->unidade_id, 'usuario_id' => $usuario->id, 'entrega_id' => $entrega->id];
            if ($status === 'ATIVO') {
                $entregaAtivo = $entrega;
                $usuarioAtivoId = $usuario->id;
            }
        }

        // A consulta de cada unidade só retorna o PE ATIVO daquela unidade.
        foreach ($unidades as $item) {
            $disponiveis = $this->repository->disponiveisParaParticipante(
                $item['usuario_id'],
                $item['unidade_id'],
                '2024-06-01',
                '2024-06-30',
            );

            $ids = array_column($disponiveis, 'plano_entrega_entrega_id');
            if ($item['entrega_id'] === $entregaAtivo->id) {
                $this->assertSame([$entregaAtivo->id], $ids, 'PE em ATIVO deve expor contribuições.');
            } else {
                $this->assertSame([], $ids, "PE fora de ATIVO não deve expor contribuições.");
            }
        }
    }

    /** RN25: substitui apenas as células do usuário, preservando as dos demais. */
    public function testSubstituirDoPlanoParaUsuarioPreservaCelulasDosOutros(): void
    {
        $plano = PlanoEntrega::factory()->create(['status' => StatusEnum::ATIVO->value]);
        $entrega = PlanoEntregaEntrega::factory()->forPlanoEntrega($plano)->create();
        $usuario = $this->participante($plano->unidade_id);
        $outro = $this->participante($plano->unidade_id);

        $this->repository->substituirDoPlano($plano->id, [
            ['plano_entrega_entrega_id' => $entrega->id, 'usuario_id' => $usuario->id, 'percentual' => 10],
            ['plano_entrega_entrega_id' => $entrega->id, 'usuario_id' => $outro->id, 'percentual' => 30],
        ]);

        $this->repository->substituirDoPlanoParaUsuario($plano->id, $usuario->id, [
            ['plano_entrega_entrega_id' => $entrega->id, 'usuario_id' => $usuario->id, 'percentual' => 70],
        ]);

        $matriz = $this->repository->matrizPorPlano($plano->id);
        $this->assertSame(70.0, $matriz[$entrega->id][$usuario->id], 'Célula do participante é substituída.');
        $this->assertSame(30.0, $matriz[$entrega->id][$outro->id], 'Célula dos demais é preservada.');
    }

    /** RN25: substituição vazia do usuário remove só as células dele. */
    public function testSubstituirDoPlanoParaUsuarioVazioRemoveSomenteDoUsuario(): void
    {
        $plano = PlanoEntrega::factory()->create(['status' => StatusEnum::ATIVO->value]);
        $entrega = PlanoEntregaEntrega::factory()->forPlanoEntrega($plano)->create();
        $usuario = $this->participante($plano->unidade_id);
        $outro = $this->participante($plano->unidade_id);

        $this->repository->substituirDoPlano($plano->id, [
            ['plano_entrega_entrega_id' => $entrega->id, 'usuario_id' => $usuario->id, 'percentual' => 10],
            ['plano_entrega_entrega_id' => $entrega->id, 'usuario_id' => $outro->id, 'percentual' => 30],
        ]);

        $this->repository->substituirDoPlanoParaUsuario($plano->id, $usuario->id, []);

        $matriz = $this->repository->matrizPorPlano($plano->id);
        $this->assertArrayNotHasKey($usuario->id, $matriz[$entrega->id] ?? []);
        $this->assertSame(30.0, $matriz[$entrega->id][$outro->id]);
    }
}
