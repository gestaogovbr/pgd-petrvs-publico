<?php

namespace Tests\IntegrationTenant\Repository;

use App\Models\PlanoEntrega;
use App\Models\PlanoEntregaEntrega;
use App\Models\PlanoTrabalho;
use App\Models\PlanoTrabalhoEntrega;
use App\Models\Unidade;
use App\Models\UnidadeIntegranteAtribuicao;
use App\Models\Usuario;
use App\Repository\PlanoEntregaRepository;
use Tests\DatabaseTenantTestCase;

/**
 * #2288 RN27-RN29: contagem de participantes por PE, separando os da própria
 * Unidade Executora dos de outras unidades. Exercita a query real (a cobertura
 * unitária usa mocks e não valida a SQL).
 */
class PlanoEntregaParticipantesRepositoryTest extends DatabaseTenantTestCase
{
    private PlanoEntregaRepository $repository;

    private Unidade $unidadeExecutora;

    private PlanoEntrega $plano;

    private PlanoEntregaEntrega $entrega;

    protected function setUp(): void
    {
        parent::setUp();
        $this->repository = app(PlanoEntregaRepository::class);

        $this->unidadeExecutora = Unidade::factory()->create();
        $this->plano = PlanoEntrega::factory()->create([
            'unidade_id' => $this->unidadeExecutora->id,
        ]);
        $this->entrega = PlanoEntregaEntrega::factory()->create([
            'plano_entrega_id' => $this->plano->id,
            'unidade_id' => $this->unidadeExecutora->id,
        ]);
    }

    /**
     * Cria um PT para o usuário/unidade informados e o vincula à entrega do plano.
     */
    private function contribuir(Usuario $usuario, Unidade $unidadeDoPt, ?PlanoEntregaEntrega $entrega = null): void
    {
        $planoTrabalho = PlanoTrabalho::factory()->create([
            'usuario_id' => $usuario->id,
            'unidade_id' => $unidadeDoPt->id,
        ]);

        PlanoTrabalhoEntrega::factory()->create([
            'plano_trabalho_id' => $planoTrabalho->id,
            'plano_entrega_entrega_id' => ($entrega ?? $this->entrega)->id,
        ]);
    }

    private function lotar(Usuario $usuario, Unidade $unidade): void
    {
        UnidadeIntegranteAtribuicao::factory()
            ->paraUsuarioUnidade($usuario->id, $unidade->id)
            ->lotado()
            ->create();
    }

    /**
     * Normaliza o retorno do repositório para o contrato consumido pelo Service
     * (que aplica `?? 0` para PEs sem nenhuma contribuição).
     */
    private function contar(): array
    {
        $resultado = $this->repository->participantesPorPlanosEntrega([$this->plano->id])[$this->plano->id] ?? [];

        return [
            'da_unidade' => $resultado['da_unidade'] ?? 0,
            'de_outras_unidades' => $resultado['de_outras_unidades'] ?? 0,
        ];
    }

    public function testSemContribuicoesRetornaZeros(): void
    {
        $this->assertSame(
            ['da_unidade' => 0, 'de_outras_unidades' => 0],
            $this->contar(),
        );
    }

    public function testSeparaParticipantesDaPropriaUnidadeEDeOutras(): void
    {
        $outraUnidade = Unidade::factory()->create();

        $lotado = Usuario::factory()->create();
        $this->lotar($lotado, $this->unidadeExecutora);
        $this->contribuir($lotado, $this->unidadeExecutora);

        $externo = Usuario::factory()->create();
        $this->lotar($externo, $outraUnidade);
        $this->contribuir($externo, $outraUnidade);

        $this->assertSame(
            ['da_unidade' => 1, 'de_outras_unidades' => 1],
            $this->contar(),
        );
    }

    /**
     * RN28: o mesmo participante contribuindo em várias Entregas e com vários PTs
     * é contado uma única vez em cada grupo.
     */
    public function testParticipanteComMultiplosPtsEEntregasContaUmaVez(): void
    {
        $segundaEntrega = PlanoEntregaEntrega::factory()->create([
            'plano_entrega_id' => $this->plano->id,
            'unidade_id' => $this->unidadeExecutora->id,
        ]);

        $participante = Usuario::factory()->create();
        $this->lotar($participante, $this->unidadeExecutora);

        $this->contribuir($participante, $this->unidadeExecutora, $this->entrega);
        $this->contribuir($participante, $this->unidadeExecutora, $segundaEntrega);
        $this->contribuir($participante, $this->unidadeExecutora, $segundaEntrega);

        $this->assertSame(
            ['da_unidade' => 1, 'de_outras_unidades' => 0],
            $this->contar(),
        );
    }

    /**
     * RN29: a lotação prevalece sobre a vinculação. Um participante lotado na
     * unidade do PE que contribui também por PT de outra unidade conta apenas
     * como da própria unidade.
     */
    public function testLotacaoPrevaleceSobreVinculacaoEmOutraUnidade(): void
    {
        $outraUnidade = Unidade::factory()->create();

        $participante = Usuario::factory()->create();
        $this->lotar($participante, $this->unidadeExecutora);

        $this->contribuir($participante, $this->unidadeExecutora);
        $this->contribuir($participante, $outraUnidade);

        $this->assertSame(
            ['da_unidade' => 1, 'de_outras_unidades' => 0],
            $this->contar(),
        );
    }

    /**
     * Usuário com contribuição mas sem lotação na unidade do PE entra em outras
     * unidades, mesmo que o PT seja da própria unidade executora.
     */
    public function testParticipanteSemLotacaoNaUnidadeDoPEContaComoOutrasUnidades(): void
    {
        $outraUnidade = Unidade::factory()->create();

        $participante = Usuario::factory()->create();
        $this->lotar($participante, $outraUnidade);
        $this->contribuir($participante, $this->unidadeExecutora);

        $this->assertSame(
            ['da_unidade' => 0, 'de_outras_unidades' => 1],
            $this->contar(),
        );
    }

    public function testIgnoraContribuicoesDeletadas(): void
    {
        $participante = Usuario::factory()->create();
        $this->lotar($participante, $this->unidadeExecutora);

        $planoTrabalho = PlanoTrabalho::factory()->create([
            'usuario_id' => $participante->id,
            'unidade_id' => $this->unidadeExecutora->id,
        ]);
        $vinculo = PlanoTrabalhoEntrega::factory()->create([
            'plano_trabalho_id' => $planoTrabalho->id,
            'plano_entrega_entrega_id' => $this->entrega->id,
        ]);
        $vinculo->delete();

        $this->assertSame(
            ['da_unidade' => 0, 'de_outras_unidades' => 0],
            $this->contar(),
        );
    }

    public function testContabilizaSeparadamentePorPlano(): void
    {
        $outroPlano = PlanoEntrega::factory()->create([
            'unidade_id' => $this->unidadeExecutora->id,
        ]);
        $outraEntrega = PlanoEntregaEntrega::factory()->create([
            'plano_entrega_id' => $outroPlano->id,
            'unidade_id' => $this->unidadeExecutora->id,
        ]);

        $participante = Usuario::factory()->create();
        $this->lotar($participante, $this->unidadeExecutora);
        $this->contribuir($participante, $this->unidadeExecutora);

        $resultado = $this->repository->participantesPorPlanosEntrega([$this->plano->id, $outroPlano->id]);

        $this->assertSame(['da_unidade' => 1, 'de_outras_unidades' => 0], $resultado[$this->plano->id]);
        // PE sem contribuições não aparece no mapa (o Service trata com `?? 0`).
        $this->assertArrayNotHasKey($outroPlano->id, $resultado);
    }

    /**
     * O enriquecimento do contrato de listagem expõe os campos consumidos pela
     * coluna Participantes da Tela Geral, inclusive zerando PEs sem contribuição.
     */
    public function testEnriquecimentoExpoeCamposDeParticipantesNoItemDaListagem(): void
    {
        $outraUnidade = Unidade::factory()->create();

        $lotado = Usuario::factory()->create();
        $this->lotar($lotado, $this->unidadeExecutora);
        $this->contribuir($lotado, $this->unidadeExecutora);

        $externo = Usuario::factory()->create();
        $this->lotar($externo, $outraUnidade);
        $this->contribuir($externo, $outraUnidade);

        $semContribuicao = PlanoEntrega::factory()->create([
            'unidade_id' => $this->unidadeExecutora->id,
        ]);

        $filtro = new \App\V2\PlanoEntrega\DTOs\PlanoEntregaIndexDTO(
            dataInicio: null,
            dataFim: null,
            vigentes: false,
            arquivados: false,
            unidadesId: [$this->unidadeExecutora->id],
            subordinadas: false,
            numero: null,
            nome: null,
            status: null,
            page: 1,
            perPage: 15,
        );

        $paginador = $this->repository->buscarPlanosEntregaListagem($filtro);

        $service = app(\App\V2\PlanoEntrega\PlanoEntregaService::class);
        $service->enriquecerComDadosGerenciais($paginador);

        $porId = collect($paginador->items())->keyBy('id');

        $this->assertSame(1, $porId[$this->plano->id]->participantes_da_unidade);
        $this->assertSame(1, $porId[$this->plano->id]->participantes_de_outras_unidades);
        $this->assertSame(0, $porId[$semContribuicao->id]->participantes_da_unidade);
        $this->assertSame(0, $porId[$semContribuicao->id]->participantes_de_outras_unidades);
    }
}
