<?php

use App\V2\PlanoEntrega\PlanoEntregaService;
use App\V2\PlanoEntrega\DTOs\PlanoEntregaBuscaDTO;
use App\V2\PlanoEntrega\DTOs\PlanoEntregaIndexDTO;
use App\V2\PlanoEntrega\Validators\PlanoEntregaIndexValidator;
use App\V2\PlanoEntrega\Validators\PlanoEntregaStoreValidator;
use App\V2\PlanoEntrega\Validators\PlanoEntregaAuthorizationValidator;
use App\Repository\PlanoEntregaRepository;
use App\Repository\UnidadeRepository;
use App\Models\PlanoEntrega;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function () {
    $this->planoEntregaRepository = Mockery::mock(PlanoEntregaRepository::class);
    $this->unidadeRepository = Mockery::mock(UnidadeRepository::class);
    $this->indexValidator = Mockery::mock(PlanoEntregaIndexValidator::class);
    $this->storeValidator = Mockery::mock(PlanoEntregaStoreValidator::class);
    $this->clonarValidator = Mockery::mock(\App\V2\PlanoEntrega\Validators\PlanoEntregaClonarValidator::class);
    $this->authorizationValidator = Mockery::mock(PlanoEntregaAuthorizationValidator::class);
    $this->statusService = Mockery::mock(\App\V2\StatusService::class);
    app()->instance(\App\V2\StatusService::class, $this->statusService);
    $this->historicoProvider = Mockery::mock(\App\V2\PlanoEntrega\Historico\HistoricoPlanoDataProvider::class);
    $this->entregaRepository = Mockery::mock(\App\Repository\PlanoEntregaEntregaRepository::class);
    $this->contribuicaoRepository = Mockery::mock(\App\Repository\PlanoEntregaContribuicaoRepository::class);
    $this->contribuicaoRepository->shouldReceive('participantesDaUnidade')->andReturn([])->byDefault();

    $this->service = new PlanoEntregaService(
        $this->planoEntregaRepository,
        $this->unidadeRepository,
        $this->indexValidator,
        $this->storeValidator,
        $this->clonarValidator,
        $this->authorizationValidator,
        new \App\V2\PlanoEntrega\Entrega\PlanoEntregaEntregaSituacaoPolicy(),
        $this->historicoProvider,
        $this->entregaRepository,
        new \App\V2\PlanoEntrega\PlanoEntregaHomologacaoPolicy($this->unidadeRepository),
        $this->contribuicaoRepository,
    );

    \Illuminate\Support\Facades\DB::shouldReceive('transaction')->andReturnUsing(fn (callable $cb) => $cb())->byDefault();
});

afterEach(function () {
    Mockery::close();
});

describe('PlanoEntregaService::store', function () {

    test('orquestra autorização, validação e criação', function () {
        Auth::shouldReceive('id')->andReturn('criador-1');

        $data = [
            'nome' => 'Plano A',
            'unidade_id' => 'unidade-1',
            'programa_id' => 'programa-1',
            'data_inicio' => '2026-01-01',
            'data_fim' => '2026-06-30',
        ];

        $this->storeValidator->shouldReceive('validarAutorizacao')->once();
        $this->storeValidator->shouldReceive('validar')->once();

        $planoCriado = Mockery::mock(PlanoEntrega::class)->makePartial();

        $this->planoEntregaRepository
            ->shouldReceive('create')
            ->once()
            ->with(Mockery::on(fn ($attrs) => $attrs['nome'] === 'Plano A'
                && $attrs['criacao_usuario_id'] === 'criador-1'
                && $attrs['versao_tela'] === 2))
            ->andReturn($planoCriado);

        $this->statusService->shouldReceive('atualizaStatus')
            ->once()->with($planoCriado, 'INCLUIDO', 'O Plano de Entregas foi criado nesta data.');

        $result = $this->service->store($data);

        expect($result)->toBe($planoCriado);
    });

    test('não cria quando autorização falha', function () {
        Auth::shouldReceive('id')->andReturn('criador-1');

        $data = [
            'nome' => 'Plano A',
            'unidade_id' => 'unidade-1',
            'programa_id' => 'programa-1',
            'data_inicio' => '2026-01-01',
            'data_fim' => '2026-06-30',
        ];

        $this->storeValidator->shouldReceive('validarAutorizacao')
            ->once()
            ->andThrow(new \App\Exceptions\ForbiddenException('sem permissão'));

        $this->planoEntregaRepository->shouldNotReceive('create');

        expect(fn () => $this->service->store($data))
            ->toThrow(\App\Exceptions\ForbiddenException::class);
    });

    test('clona: valida origem, cria o novo PE e replica entregas preservando hierarquia', function () {
        Auth::shouldReceive('id')->andReturn('criador-1');

        $data = [
            'nome' => 'Plano Clone',
            'unidade_id' => 'unidade-1',
            'programa_id' => 'programa-1',
            'data_inicio' => '2027-01-01',
            'data_fim' => '2027-06-30',
            'clone_de' => 'pe-origem',
        ];

        $this->storeValidator->shouldReceive('validarAutorizacao')->once();
        $this->storeValidator->shouldReceive('validar')->once();

        $origem = Mockery::mock(PlanoEntrega::class)->makePartial();
        $origem->id = 'pe-origem';

        $this->clonarValidator->shouldReceive('validar')->once()
            ->with('pe-origem', 'criador-1')->andReturn($origem);

        $clone = Mockery::mock(PlanoEntrega::class)->makePartial();
        $clone->id = 'pe-clone';

        $this->planoEntregaRepository->shouldReceive('create')->once()
            ->with(Mockery::on(fn ($attrs) => !array_key_exists('clone_de', $attrs)
                && $attrs['nome'] === 'Plano Clone'
                && $attrs['versao_tela'] === 2))
            ->andReturn($clone);

        $this->statusService->shouldReceive('atualizaStatus')
            ->once()->with($clone, 'INCLUIDO', 'O Plano de Entregas foi criado nesta data.');

        $pai = Mockery::mock(\App\Models\PlanoEntregaEntrega::class)->makePartial();
        $pai->id = 'ent-pai';
        $pai->entrega_pai_id = null;
        $pai->unidade_id = 'unidade-1';
        $pai->descricao = 'Pai';
        $pai->setRelation('objetivos', new Collection());
        $pai->setRelation('processos', new Collection());

        $filho = Mockery::mock(\App\Models\PlanoEntregaEntrega::class)->makePartial();
        $filho->id = 'ent-filho';
        $filho->entrega_pai_id = 'ent-pai';
        $filho->unidade_id = 'unidade-1';
        $filho->descricao = 'Filho';
        $filho->setRelation('objetivos', new Collection());
        $filho->setRelation('processos', new Collection());

        $this->entregaRepository->shouldReceive('findAllByPlanoComVinculos')->once()
            ->with('pe-origem')->andReturn(new Collection([$filho, $pai]));

        $novoPai = Mockery::mock(\App\Models\PlanoEntregaEntrega::class)->makePartial();
        $novoPai->id = 'novo-pai';
        $novoFilho = Mockery::mock(\App\Models\PlanoEntregaEntrega::class)->makePartial();
        $novoFilho->id = 'novo-filho';

        // Pai criado primeiro (entrega_pai_id null), depois filho remapeado para o novo id do pai.
        $this->entregaRepository->shouldReceive('createForPlano')->once()
            ->with('pe-clone', Mockery::on(fn ($a) => $a['descricao'] === 'Pai'
                && $a['entrega_pai_id'] === null
                && $a['data_inicio'] === '2027-01-01'
                && $a['data_fim'] === null
                && $a['situacao'] === 'INCLUIDO'))
            ->andReturn($novoPai);

        $this->entregaRepository->shouldReceive('createForPlano')->once()
            ->with('pe-clone', Mockery::on(fn ($a) => $a['descricao'] === 'Filho'
                && $a['entrega_pai_id'] === 'novo-pai'))
            ->andReturn($novoFilho);

        $this->entregaRepository->shouldReceive('createVinculos')->twice();

        $result = $this->service->store($data);

        expect($result)->toBe($clone);
    });
});

describe('PlanoEntregaService::legado', function () {

    test('devolve os dados legados do plano criado na v1', function () {
        Auth::shouldReceive('id')->andReturn('usuario-1');
        $plano = Mockery::mock(PlanoEntrega::class)->makePartial();
        $plano->id = 'pe-1';
        $plano->versao_tela = 1;

        $this->authorizationValidator->shouldReceive('autorizarLeitura')
            ->once()->with('pe-1', 'usuario-1')->andReturn($plano);
        $this->planoEntregaRepository->shouldReceive('buscarDadosLegado')->once()->with('pe-1')
            ->andReturn(new \App\V2\PlanoEntrega\DTOs\PlanoEntregaLegadoDTO('Planejamento 2024', 'Cadeia X', 12, 'PE superior', 'Ana'));

        expect($this->service->legado('pe-1'))->toBe([
            'planejamento_nome' => 'Planejamento 2024',
            'cadeia_valor_nome' => 'Cadeia X',
            'plano_superior_numero' => 12,
            'plano_superior_nome' => 'PE superior',
            'criador_nome' => 'Ana',
        ]);
    });

    test('lança NotFoundException quando o plano foi criado na v2', function () {
        Auth::shouldReceive('id')->andReturn('usuario-1');
        $plano = Mockery::mock(PlanoEntrega::class)->makePartial();
        $plano->id = 'pe-1';
        $plano->versao_tela = 2;

        $this->authorizationValidator->shouldReceive('autorizarLeitura')->once()->andReturn($plano);
        $this->planoEntregaRepository->shouldNotReceive('buscarDadosLegado');

        $this->service->legado('pe-1');
    })->throws(\App\Exceptions\NotFoundException::class, 'O Plano de Entregas não possui dados legados.');
});

describe('PlanoEntregaService::show', function () {

    test('show devolve o plano com versao_tela', function () {
        Auth::shouldReceive('id')->andReturn('usuario-1');
        $usuarioLogado = Mockery::mock(\App\Models\Usuario::class)->makePartial();
        $usuarioLogado->shouldReceive('hasPermissionTo')->with('MOD_PENT_CANC_AVAL')->andReturn(false);
        Auth::shouldReceive('user')->andReturn($usuarioLogado);

        $plano = Mockery::mock(PlanoEntrega::class)->makePartial();
        $plano->unidade_id = 'unidade-1';
        $plano->id = 'pe-1';
        $plano->versao_tela = 2;

        $indicadores = new \App\V2\PlanoEntrega\DTOs\PlanoEntregaIndicadoresDTO(
            quantidadeEntregas: 0,
            esforcoPlanejado: 0.0,
            esforcoRealizado: 0.0,
            quantidadePlanosTrabalhoVinculados: 0,
            quantidadeParticipantes: 0,
            entregasVinculadasPlanejamento: 0,
            entregasVinculadasCadeiaValor: 0,
            entregasVinculadasOutras: 0,
            entregasSemVinculacao: 0,
        );

        $this->authorizationValidator
            ->shouldReceive('autorizarLeitura')
            ->once()
            ->with('pe-1', 'usuario-1')
            ->andReturn($plano);

        $this->planoEntregaRepository->shouldReceive('buscarIndicadores')->once()->andReturn($indicadores);
        $this->planoEntregaRepository->shouldReceive('buscarAvaliacao')->once()->andReturnNull();
        $this->unidadeRepository->shouldReceive('isUsuarioGestorRecursivo')->andReturn(true);
        $this->unidadeRepository->shouldReceive('isUsuarioChefiaEmUnidadeSuperior')->andReturn(false);
        $this->unidadeRepository->shouldReceive('linhaAscendente')->andReturn([]);

        $result = $this->service->show('pe-1');

        expect($result['plano']->versao_tela)->toBe(2);
    });

    test('retorna plano com relações e indicadores', function () {
        Auth::shouldReceive('id')->andReturn('usuario-1');
        $usuarioLogado = Mockery::mock(\App\Models\Usuario::class)->makePartial();
        $usuarioLogado->shouldReceive('hasPermissionTo')->with('MOD_PENT_CANC_AVAL')->andReturn(false);
        Auth::shouldReceive('user')->andReturn($usuarioLogado);
        $plano = Mockery::mock(PlanoEntrega::class)->makePartial();
        $plano->unidade_id = 'unidade-1';
        $plano->id = 'pe-1';

        $indicadores = new \App\V2\PlanoEntrega\DTOs\PlanoEntregaIndicadoresDTO(
            quantidadeEntregas: 3,
            esforcoPlanejado: 40.0,
            esforcoRealizado: 25.5,
            quantidadePlanosTrabalhoVinculados: 4,
            quantidadeParticipantes: 7,
            entregasVinculadasPlanejamento: 2,
            entregasVinculadasCadeiaValor: 1,
            entregasVinculadasOutras: 1,
            entregasSemVinculacao: 0,
        );

        $this->authorizationValidator
            ->shouldReceive('autorizarLeitura')
            ->once()
            ->with('pe-1', 'usuario-1')
            ->andReturn($plano);

        $this->planoEntregaRepository
            ->shouldReceive('buscarIndicadores')
            ->once()
            ->with('pe-1')
            ->andReturn($indicadores);

        $this->planoEntregaRepository
            ->shouldReceive('buscarAvaliacao')
            ->once()
            ->with('pe-1')
            ->andReturn(new \App\V2\PlanoEntrega\DTOs\PlanoEntregaAvaliacaoDTO(
                nota: 'Adequado',
                notaDescricao: 'Plano executado dentro do esperado',
                justificativa: null,
                dataAvaliacao: '2026-05-01 10:00:00',
                avaliador: 'Chefe Sup',
            ));

        // #2461: histórico NÃO é montado no show (carregado sob demanda).
        $this->historicoProvider->shouldNotReceive('historico');

        $this->unidadeRepository->shouldReceive('isUsuarioGestorRecursivo')
            ->once()->with('unidade-1', 'usuario-1', true)->andReturn(true);
        $this->unidadeRepository->shouldReceive('isUsuarioGestorRecursivo')
            ->once()->with('unidade-1', 'usuario-1', false)->andReturn(true);
        $this->unidadeRepository->shouldReceive('isUsuarioChefiaEmUnidadeSuperior')
            ->once()->with('unidade-1', 'usuario-1')->andReturn(false);

        // #2498 RN34: 3 níveis na linha ascendente → NÃO dispensado de homologação.
        $this->unidadeRepository->shouldReceive('linhaAscendente')
            ->once()->with('unidade-1')->andReturn(['raiz', 'intermediaria', 'unidade-1']);

        $result = $this->service->show('pe-1');

        expect($result['plano'])->toBe($plano)
            ->and($result['indicadores'])->toBe($indicadores->toArray())
            ->and($result['indicadores']['quantidade_entregas'])->toBe(3)
            ->and($result['indicadores']['esforco_planejado'])->toBe(40.0)
            ->and($result['indicadores']['esforco_realizado'])->toBe(25.5)
            ->and($result['indicadores']['quantidade_planos_trabalho_vinculados'])->toBe(4)
            ->and($result['indicadores']['entregas_vinculadas_outras'])->toBe(1)
            ->and($result['indicadores']['entregas_sem_vinculacao'])->toBe(0)
            ->and($result['avaliacao']['nota'])->toBe('Adequado')
            ->and($result['avaliacao']['nota_descricao'])->toBe('Plano executado dentro do esperado')
            ->and($result['permissoes']['pode_gerir'])->toBeTrue()
            ->and($result['permissoes']['pode_tramitar'])->toBeTrue()
            ->and($result['permissoes']['pode_homologar_avaliar'])->toBeFalse()
            ->and($result['permissoes']['pode_cancelar_avaliacao'])->toBeFalse()
            ->and($result['dispensado_homologacao'])->toBeFalse()
            ->and($result)->not->toHaveKey('historico');
    });

    test('dispensado_homologacao é true quando unidade imediatamente subordinada à unidade máxima (RN34)', function () {
        Auth::shouldReceive('id')->andReturn('usuario-1');
        $usuarioLogado = Mockery::mock(\App\Models\Usuario::class)->makePartial();
        $usuarioLogado->shouldReceive('hasPermissionTo')->with('MOD_PENT_CANC_AVAL')->andReturn(false);
        Auth::shouldReceive('user')->andReturn($usuarioLogado);
        $plano = Mockery::mock(PlanoEntrega::class)->makePartial();
        $plano->unidade_id = 'unidade-1';
        $plano->id = 'pe-1';

        $indicadores = new \App\V2\PlanoEntrega\DTOs\PlanoEntregaIndicadoresDTO(
            quantidadeEntregas: 0,
            esforcoPlanejado: 0.0,
            esforcoRealizado: 0.0,
            quantidadePlanosTrabalhoVinculados: 0,
            quantidadeParticipantes: 0,
            entregasVinculadasPlanejamento: 0,
            entregasVinculadasCadeiaValor: 0,
        );

        $this->authorizationValidator->shouldReceive('autorizarLeitura')
            ->once()->with('pe-1', 'usuario-1')->andReturn($plano);
        $this->planoEntregaRepository->shouldReceive('buscarIndicadores')
            ->once()->with('pe-1')->andReturn($indicadores);
        $this->planoEntregaRepository->shouldReceive('buscarAvaliacao')
            ->once()->with('pe-1')->andReturn(null);

        $this->unidadeRepository->shouldReceive('isUsuarioGestorRecursivo')
            ->once()->with('unidade-1', 'usuario-1', true)->andReturn(true);
        $this->unidadeRepository->shouldReceive('isUsuarioGestorRecursivo')
            ->once()->with('unidade-1', 'usuario-1', false)->andReturn(true);
        $this->unidadeRepository->shouldReceive('isUsuarioChefiaEmUnidadeSuperior')
            ->once()->with('unidade-1', 'usuario-1')->andReturn(false);

        // 2 níveis (unidade máxima + executora) → dispensado de homologação.
        $this->unidadeRepository->shouldReceive('linhaAscendente')
            ->once()->with('unidade-1')->andReturn(['unidade-maxima', 'unidade-1']);

        $result = $this->service->show('pe-1');

        expect($result['dispensado_homologacao'])->toBeTrue();
    });

    test('delegado gere o plano mas não pode tramitar (RN37)', function () {
        Auth::shouldReceive('id')->andReturn('usuario-1');
        $usuarioLogado = Mockery::mock(\App\Models\Usuario::class)->makePartial();
        $usuarioLogado->shouldReceive('hasPermissionTo')->with('MOD_PENT_CANC_AVAL')->andReturn(false);
        Auth::shouldReceive('user')->andReturn($usuarioLogado);
        $plano = Mockery::mock(PlanoEntrega::class)->makePartial();
        $plano->unidade_id = 'unidade-1';
        $plano->id = 'pe-1';

        $this->authorizationValidator->shouldReceive('autorizarLeitura')->once()->andReturn($plano);
        $this->planoEntregaRepository->shouldReceive('buscarIndicadores')->once()
            ->andReturn(new \App\V2\PlanoEntrega\DTOs\PlanoEntregaIndicadoresDTO(0, 0.0, 0.0, 0, 0, 0, 0));
        $this->planoEntregaRepository->shouldReceive('buscarAvaliacao')->once()->andReturn(null);

        $this->unidadeRepository->shouldReceive('isUsuarioGestorRecursivo')
            ->once()->with('unidade-1', 'usuario-1', true)->andReturn(true);
        $this->unidadeRepository->shouldReceive('isUsuarioGestorRecursivo')
            ->once()->with('unidade-1', 'usuario-1', false)->andReturn(false);
        $this->unidadeRepository->shouldReceive('isUsuarioChefiaEmUnidadeSuperior')->once()->andReturn(false);
        $this->unidadeRepository->shouldReceive('linhaAscendente')->once()->andReturn(['raiz', 'intermediaria', 'unidade-1']);

        $result = $this->service->show('pe-1');

        expect($result['permissoes']['pode_gerir'])->toBeTrue()
            ->and($result['permissoes']['pode_tramitar'])->toBeFalse();
    });

    test('sem gestão não consulta a chefia sem delegado', function () {
        Auth::shouldReceive('id')->andReturn('usuario-1');
        $usuarioLogado = Mockery::mock(\App\Models\Usuario::class)->makePartial();
        $usuarioLogado->shouldReceive('hasPermissionTo')->with('MOD_PENT_CANC_AVAL')->andReturn(false);
        Auth::shouldReceive('user')->andReturn($usuarioLogado);
        $plano = Mockery::mock(PlanoEntrega::class)->makePartial();
        $plano->unidade_id = 'unidade-1';
        $plano->id = 'pe-1';

        $this->authorizationValidator->shouldReceive('autorizarLeitura')->once()->andReturn($plano);
        $this->planoEntregaRepository->shouldReceive('buscarIndicadores')->once()
            ->andReturn(new \App\V2\PlanoEntrega\DTOs\PlanoEntregaIndicadoresDTO(0, 0.0, 0.0, 0, 0, 0, 0));
        $this->planoEntregaRepository->shouldReceive('buscarAvaliacao')->once()->andReturn(null);

        $this->unidadeRepository->shouldReceive('isUsuarioGestorRecursivo')
            ->once()->with('unidade-1', 'usuario-1', true)->andReturn(false);
        $this->unidadeRepository->shouldNotReceive('isUsuarioGestorRecursivo')
            ->with('unidade-1', 'usuario-1', false);
        $this->unidadeRepository->shouldReceive('isUsuarioChefiaEmUnidadeSuperior')->once()->andReturn(false);
        $this->unidadeRepository->shouldReceive('linhaAscendente')->once()->andReturn(['raiz', 'intermediaria', 'unidade-1']);

        $result = $this->service->show('pe-1');

        expect($result['permissoes']['pode_gerir'])->toBeFalse()
            ->and($result['permissoes']['pode_tramitar'])->toBeFalse();
    });

    test('pode_definir_contribuicoes true para chefia recursiva (RN25)', function () {
        $result = montarShow();

        expect($result['permissoes']['pode_definir_contribuicoes'])->toBeTrue();
    });

    test('pode_definir_contribuicoes true para participante da unidade (RN25)', function () {
        $this->contribuicaoRepository->shouldReceive('participantesDaUnidade')->with('unidade-1')->andReturn([
            ['id' => 'usuario-1', 'nome' => 'Ana'],
        ]);

        $result = montarShow(podeGerir: false);

        expect($result['permissoes']['pode_definir_contribuicoes'])->toBeTrue();
    });

    test('pode_definir_contribuicoes false para usuário sem vínculo (RN25)', function () {
        $result = montarShow(podeGerir: false);

        expect($result['permissoes']['pode_definir_contribuicoes'])->toBeFalse();
    });

    test('historico é carregado sob demanda via provider', function () {
        Auth::shouldReceive('id')->andReturn('usuario-1');
        $plano = Mockery::mock(PlanoEntrega::class)->makePartial();
        $plano->unidade_id = 'unidade-1';
        $plano->id = 'pe-1';

        $this->authorizationValidator
            ->shouldReceive('autorizarLeitura')
            ->once()
            ->with('pe-1', 'usuario-1')
            ->andReturn($plano);

        $this->historicoProvider
            ->shouldReceive('historico')
            ->once()
            ->with($plano)
            ->andReturn([
                ['acao' => 'Incluir', 'data_hora' => '2026-01-10 08:00:00', 'responsavel' => 'Chefe X', 'especificacao' => 'Não se aplica'],
            ]);

        // não deve tocar indicadores/permissoes ao montar só o histórico
        $this->planoEntregaRepository->shouldNotReceive('buscarIndicadores');

        $historico = $this->service->historico('pe-1');

        expect($historico)->toHaveCount(1)
            ->and($historico[0]['acao'])->toBe('Incluir');
    });

    test('propaga exceção de autorização e não busca indicadores', function () {
        Auth::shouldReceive('id')->andReturn('usuario-x');

        $this->authorizationValidator
            ->shouldReceive('autorizarLeitura')
            ->once()
            ->with('pe-inexistente', 'usuario-x')
            ->andThrow(new \App\Exceptions\NotFoundException('Plano de Entregas não encontrado.'));

        $this->planoEntregaRepository->shouldNotReceive('buscarIndicadores');

        expect(fn () => $this->service->show('pe-inexistente'))
            ->toThrow(\App\Exceptions\NotFoundException::class);
    });
});

/**
 * Monta o show com os mocks padrão; podeGerir controla o retorno do
 * isUsuarioGestorRecursivo (com delegado).
 */
function montarShow(bool $podeGerir = true): array
{
    $test = test();
    Auth::shouldReceive('id')->andReturn('usuario-1');
    $usuarioLogado = Mockery::mock(\App\Models\Usuario::class)->makePartial();
    $usuarioLogado->shouldReceive('hasPermissionTo')->with('MOD_PENT_CANC_AVAL')->andReturn(false);
    Auth::shouldReceive('user')->andReturn($usuarioLogado);

    $plano = Mockery::mock(PlanoEntrega::class)->makePartial();
    $plano->unidade_id = 'unidade-1';
    $plano->id = 'pe-1';

    $test->authorizationValidator->shouldReceive('autorizarLeitura')->once()->andReturn($plano);
    $test->planoEntregaRepository->shouldReceive('buscarIndicadores')->once()
        ->andReturn(new \App\V2\PlanoEntrega\DTOs\PlanoEntregaIndicadoresDTO(0, 0.0, 0.0, 0, 0, 0, 0));
    $test->planoEntregaRepository->shouldReceive('buscarAvaliacao')->once()->andReturn(null);

    $test->unidadeRepository->shouldReceive('isUsuarioGestorRecursivo')
        ->once()->with('unidade-1', 'usuario-1', true)->andReturn($podeGerir);
    $test->unidadeRepository->shouldReceive('isUsuarioGestorRecursivo')
        ->andReturn(false);
    $test->unidadeRepository->shouldReceive('isUsuarioChefiaEmUnidadeSuperior')->andReturn(false);
    $test->unidadeRepository->shouldReceive('linhaAscendente')->andReturn([]);

    return $test->service->show('pe-1');
}

describe('PlanoEntregaService::index - dados gerenciais (RN27-34)', function () {

    test('enriquece itens paginados com dados gerenciais', function () {
        Auth::shouldReceive('id')->andReturn('user-1');

        $filtro = new PlanoEntregaIndexDTO(
            dataInicio: null,
            dataFim: null,
            vigentes: false,
            arquivados: false,
            unidadesId: ['unidade-1'],
            subordinadas: false,
            numero: null,
            nome: null,
            status: null,
            page: 1,
            perPage: 15,
            usuarioLogadoId: 'user-1',
        );

        $this->indexValidator->shouldReceive('validar')->once()->andReturn($filtro);

        $plano1 = (object) ['id' => 'pe-1', 'nome' => 'Plano A'];
        $plano2 = (object) ['id' => 'pe-2', 'nome' => 'Plano B'];

        $paginator = new LengthAwarePaginator([$plano1, $plano2], 2, 15, 1);

        $this->planoEntregaRepository
            ->shouldReceive('buscarPlanosEntregaListagem')
            ->once()
            ->andReturn($paginator);

        $this->planoEntregaRepository
            ->shouldReceive('planosTrabalhoCountPorPlanosEntrega')
            ->once()
            ->with(['pe-1', 'pe-2'])
            ->andReturn(['pe-1' => 12, 'pe-2' => 6]);

        $this->planoEntregaRepository
            ->shouldReceive('esforcosPorPlanosEntrega')
            ->once()
            ->with(['pe-1', 'pe-2'])
            ->andReturn([
                'pe-1' => new \App\V2\PlanoEntrega\Entrega\DTOs\EsforcosEntregaDTO(planejado: 120.55, realizado: 90.34),
                'pe-2' => new \App\V2\PlanoEntrega\Entrega\DTOs\EsforcosEntregaDTO(planejado: 80.0, realizado: 60.0),
            ]);

        $this->planoEntregaRepository
            ->shouldReceive('participantesPorPlanosEntrega')
            ->once()
            ->with(['pe-1', 'pe-2'])
            ->andReturn([
                'pe-1' => ['da_unidade' => 3, 'de_outras_unidades' => 1],
                'pe-2' => ['da_unidade' => 0, 'de_outras_unidades' => 0],
            ]);

        $result = $this->service->index([
            'filters' => ['unidade_id' => 'unidade-1'],
        ]);

        $items = $result->items();
        expect($items[0]->planos_trabalho_count)->toBe(12)
            ->and($items[0]->esforco_planejado)->toBe(120.6)
            ->and($items[0]->esforco_realizado)->toBe(90.3)
            ->and($items[0]->participantes_da_unidade)->toBe(3)
            ->and($items[0]->participantes_de_outras_unidades)->toBe(1)
            ->and($items[1]->planos_trabalho_count)->toBe(6)
            ->and($items[1]->esforco_planejado)->toBe(80.0)
            ->and($items[1]->esforco_realizado)->toBe(60.0);
    });

    test('atribui valores padrão para PEs sem dados gerenciais', function () {
        Auth::shouldReceive('id')->andReturn('user-1');

        $filtro = new PlanoEntregaIndexDTO(
            dataInicio: null,
            dataFim: null,
            vigentes: false,
            arquivados: false,
            unidadesId: ['unidade-1'],
            subordinadas: false,
            numero: null,
            nome: null,
            status: null,
            page: 1,
            perPage: 15,
            usuarioLogadoId: 'user-1',
        );

        $this->indexValidator->shouldReceive('validar')->once()->andReturn($filtro);

        $plano1 = (object) ['id' => 'pe-1', 'nome' => 'Plano A'];
        $paginator = new LengthAwarePaginator([$plano1], 1, 15, 1);

        $this->planoEntregaRepository
            ->shouldReceive('buscarPlanosEntregaListagem')
            ->once()
            ->andReturn($paginator);

        $this->planoEntregaRepository
            ->shouldReceive('planosTrabalhoCountPorPlanosEntrega')
            ->once()
            ->andReturn([]);

        $this->planoEntregaRepository
            ->shouldReceive('esforcosPorPlanosEntrega')
            ->once()
            ->andReturn([]);

        $this->planoEntregaRepository
            ->shouldReceive('participantesPorPlanosEntrega')
            ->once()
            ->andReturn([]);

        $result = $this->service->index([
            'filters' => ['unidade_id' => 'unidade-1'],
        ]);

        $item = $result->items()[0];
        expect($item->planos_trabalho_count)->toBe(0)
            ->and($item->esforco_planejado)->toBe(0.0)
            ->and($item->esforco_realizado)->toBe(0.0);
    });

    test('não chama métodos gerenciais quando paginação está vazia', function () {
        Auth::shouldReceive('id')->andReturn('user-1');

        $filtro = new PlanoEntregaIndexDTO(
            dataInicio: null,
            dataFim: null,
            vigentes: false,
            arquivados: false,
            unidadesId: ['unidade-1'],
            subordinadas: false,
            numero: null,
            nome: null,
            status: null,
            page: 1,
            perPage: 15,
            usuarioLogadoId: 'user-1',
        );

        $this->indexValidator->shouldReceive('validar')->once()->andReturn($filtro);

        $paginator = new LengthAwarePaginator([], 0, 15, 1);

        $this->planoEntregaRepository
            ->shouldReceive('buscarPlanosEntregaListagem')
            ->once()
            ->andReturn($paginator);

        $this->planoEntregaRepository->shouldNotReceive('planosTrabalhoCountPorPlanosEntrega');
        $this->planoEntregaRepository->shouldNotReceive('esforcosPorPlanosEntrega');
        $this->planoEntregaRepository->shouldNotReceive('participantesPorPlanosEntrega');

        $result = $this->service->index([
            'filters' => ['unidade_id' => 'unidade-1'],
        ]);

        expect($result->items())->toBeEmpty();
    });

    // #2288 RN-id: com #ID (numero) preenchido, a busca desconsidera os demais
    // filtros da tela, preservando apenas o escopo de permissões do usuário
    // (unidadesId restrito pelo indexValidator).
    test('busca somente pelo ID (numero) desprezando os demais filtros, com o escopo de permissões', function () {
        Auth::shouldReceive('id')->andReturn('user-1');

        // Escopo de permissões do usuário (restrito pelo indexValidator):
        // as unidades com atribuição do usuário logado.
        $filtroPermitido = new PlanoEntregaIndexDTO(
            dataInicio: '2025-01-01',
            dataFim: '2025-12-31',
            vigentes: true,
            arquivados: false,
            unidadesId: ['unidade-1'],
            subordinadas: true,
            numero: 42,
            nome: 'Plano X',
            status: 'ATIVO',
            page: 1,
            perPage: 15,
            usuarioLogadoId: 'user-1',
        );

        $this->indexValidator->shouldReceive('validar')->once()->andReturn($filtroPermitido);

        $this->unidadeRepository->shouldNotReceive('getSubordinadasRecursivas');

        $capturado = null;
        $this->planoEntregaRepository
            ->shouldReceive('buscarPlanosEntregaListagem')
            ->once()
            ->with(Mockery::on(function (PlanoEntregaIndexDTO $filtro) use (&$capturado): bool {
                $capturado = $filtro;

                return true;
            }))
            ->andReturn(new LengthAwarePaginator([], 0, 15, 1));

        $this->service->index([
            'filters' => [
                'unidade_id' => 'unidade-1',
                'data_inicio' => '2025-01-01',
                'data_fim' => '2025-12-31',
                'vigentes' => true,
                'subordinadas' => true,
                'numero' => 42,
                'nome' => 'Plano X',
                'status' => 'ATIVO',
            ],
        ]);

        expect($capturado)->not->toBeNull()
            ->and($capturado->numero)->toBe(42)
            // Escopo de permissões preservado:
            ->and($capturado->unidadesId)->toBe(['unidade-1'])
            // Demais filtros desprezados:
            ->and($capturado->dataInicio)->toBeNull()
            ->and($capturado->dataFim)->toBeNull()
            ->and($capturado->vigentes)->toBeFalse()
            ->and($capturado->arquivados)->toBeFalse()
            ->and($capturado->subordinadas)->toBeFalse()
            ->and($capturado->nome)->toBeNull()
            ->and($capturado->status)->toBeNull();
    });

    test('não altera a busca quando nenhum ID (numero) é informado', function () {
        Auth::shouldReceive('id')->andReturn('user-1');

        $filtro = new PlanoEntregaIndexDTO(
            dataInicio: '2025-01-01',
            dataFim: '2025-12-31',
            vigentes: false,
            arquivados: false,
            unidadesId: ['unidade-1'],
            subordinadas: true,
            numero: null,
            nome: 'Plano X',
            status: null,
            page: 1,
            perPage: 15,
            usuarioLogadoId: 'user-1',
        );

        $this->indexValidator->shouldReceive('validar')->once()->andReturn($filtro);

        // Sem numero, a mesclagem de subordinadas segue o fluxo normal.
        $this->unidadeRepository
            ->shouldReceive('getSubordinadasRecursivas')
            ->once()
            ->andReturn(new Collection([(object) ['id' => 'unidade-1-filho']]));

        $this->planoEntregaRepository
            ->shouldReceive('buscarPlanosEntregaListagem')
            ->once()
            ->andReturn(new LengthAwarePaginator([], 0, 15, 1));

        $this->service->index([
            'filters' => [
                'unidade_id' => 'unidade-1',
                'subordinadas' => true,
                'nome' => 'Plano X',
            ],
        ]);
    });
});

describe('PlanoEntregaService::buscarPorUnidade', function () {

    test('delega ao repository com DTO e retorna collection', function () {
        $dto = PlanoEntregaBuscaDTO::fromArray(['unidade_id' => 'unidade-1']);

        $collection = new Collection([
            (object) ['id' => 'pe-1', 'nome' => 'Plano A', 'numero' => 1, 'status' => 'ATIVO'],
        ]);

        $this->planoEntregaRepository
            ->shouldReceive('findAllByUnidadeId')
            ->once()
            ->with($dto->unidadeId, null, null)
            ->andReturn($collection);

        $result = $this->service->buscarPorUnidade($dto);

        expect($result)->toBe($collection)
            ->and($result)->toHaveCount(1);
    });

    test('retorna collection vazia quando unidade não tem planos', function () {
        $dto = PlanoEntregaBuscaDTO::fromArray(['unidade_id' => 'unidade-sem-plano']);

        $this->planoEntregaRepository
            ->shouldReceive('findAllByUnidadeId')
            ->once()
            ->with($dto->unidadeId, null, null)
            ->andReturn(new Collection());

        $result = $this->service->buscarPorUnidade($dto);

        expect($result)->toBeInstanceOf(Collection::class)
            ->and($result)->toHaveCount(0);
    });

    test('retorna múltiplos planos da unidade', function () {
        $dto = PlanoEntregaBuscaDTO::fromArray(['unidade_id' => 'unidade-1']);

        $collection = new Collection([
            (object) ['id' => 'pe-1', 'nome' => 'Plano A'],
            (object) ['id' => 'pe-2', 'nome' => 'Plano B'],
            (object) ['id' => 'pe-3', 'nome' => 'Plano C'],
        ]);

        $this->planoEntregaRepository
            ->shouldReceive('findAllByUnidadeId')
            ->once()
            ->with($dto->unidadeId, null, null)
            ->andReturn($collection);

        $result = $this->service->buscarPorUnidade($dto);

        expect($result)->toHaveCount(3);
    });

    test('passa datas de interseção ao repository (RN31/RN32)', function () {
        $dto = PlanoEntregaBuscaDTO::fromArray([
            'unidade_id' => 'unidade-1',
            'data_inicio' => '2024-03-01',
            'data_fim' => '2024-06-30',
        ]);

        $collection = new Collection([
            (object) ['id' => 'pe-1', 'nome' => 'Plano A'],
        ]);

        $this->planoEntregaRepository
            ->shouldReceive('findAllByUnidadeId')
            ->once()
            ->with('unidade-1', '2024-03-01', '2024-06-30')
            ->andReturn($collection);

        $result = $this->service->buscarPorUnidade($dto);

        expect($result)->toHaveCount(1);
    });
});

describe('PlanoEntregaService::buscarEntregasPorPlano (#2461 RN43)', function () {

    test('monta a linha do resumo com meta, esforço, situação e participantes', function () {
        $this->planoEntregaRepository->shouldReceive('resumoEntregasPorPlano')->once()->with('pe-1')->andReturn([
            [
                'id' => 'entrega-1',
                'descricao' => 'Relatório elaborado',
                'descricao_entrega' => 'Detalhe',
                'data_inicio' => '2026-01-01',
                'data_fim' => '2026-06-30',
                'meta' => ['quantitativo' => 100],
                'realizado' => ['quantitativo' => 75],
                'repeticao_ativa' => 0,
                'repeticao_valor' => null,
                'repeticao_unidade' => null,
                'etiquetas' => '[]',
                'situacao' => 'EM_ANDAMENTO',
                'entrega_pai_id' => null,
                'ponto_focal_nome' => 'Ana Souza',
                'esforco_planejado' => 40.0,
                'esforco_realizado' => 10.0,
                'vinculo_planejamento' => 1,
                'vinculo_cadeia_valor' => 0,
                'vinculo_entrega_subordinada' => 0,
            ],
        ]);
        $this->planoEntregaRepository->shouldReceive('participantesPorPlano')->once()->with('pe-1')
            ->andReturn(['entrega-1' => [['nome' => 'Ana Souza'], ['nome' => 'Bruno Lima']]]);

        $dto = new \App\V2\PlanoEntrega\DTOs\PlanoEntregaEntregaBuscaDTO('pe-1');
        $linhas = $this->service->buscarEntregasPorPlano($dto);

        expect($linhas)->toHaveCount(1);
        expect($linhas[0]['id'])->toBe('entrega-1')
            ->and($linhas[0]['nome'])->toBe('Relatório elaborado')
            ->and($linhas[0]['meta_valor'])->toBe(100.0)
            ->and($linhas[0]['valor_atingido'])->toBe(75.0)
            ->and($linhas[0]['esforco_planejado'])->toBe(40.0)
            ->and($linhas[0]['situacao'])->toBe('EM_ANDAMENTO')
            ->and($linhas[0]['situacao_label'])->toBe('Em andamento')
            ->and($linhas[0]['vinculo_planejamento'])->toBeTrue()
            ->and($linhas[0]['vinculo_entrega_superior'])->toBeFalse()
            ->and($linhas[0]['ponto_focal_nome'])->toBe('Ana Souza')
            ->and($linhas[0]['participantes'])->toHaveCount(2)
            // Sem repetição ativa e sem etiquetas cadastradas.
            ->and($linhas[0]['proxima_repeticao'])->toBeNull()
            ->and($linhas[0]['ultima_repeticao'])->toBeFalse()
            ->and($linhas[0]['etiquetas'])->toBe([]);
    });

    test('deriva situação complementar Finalização atrasada quando Em andamento e vencida', function () {
        $this->planoEntregaRepository->shouldReceive('resumoEntregasPorPlano')->once()->andReturn([
            [
                'id' => 'e1', 'descricao_entrega' => 'X', 'descricao' => null,
                'data_inicio' => '2020-01-01', 'data_fim' => '2020-06-30',
                'meta' => ['quantitativo' => 10], 'realizado' => ['quantitativo' => 0],
                'repeticao_ativa' => 0, 'repeticao_valor' => null, 'repeticao_unidade' => null,
                'etiquetas' => '[]', 'situacao' => 'EM_ANDAMENTO', 'entrega_pai_id' => null,
                'ponto_focal_nome' => null, 'esforco_planejado' => 0, 'esforco_realizado' => 0,
                'vinculo_planejamento' => 0, 'vinculo_cadeia_valor' => 0, 'vinculo_entrega_subordinada' => 0,
            ],
        ]);
        $this->planoEntregaRepository->shouldReceive('participantesPorPlano')->once()->andReturn([]);

        $dto = new \App\V2\PlanoEntrega\DTOs\PlanoEntregaEntregaBuscaDTO('pe-1');
        $linhas = $this->service->buscarEntregasPorPlano($dto);

        expect($linhas[0]['situacao_complementar'])->toBe('Finalização atrasada')
            ->and($linhas[0]['participantes'])->toBe([]);
    });

    test('entrega com repetição futura usa o início do 1º ciclo como próxima repetição', function () {
        $this->planoEntregaRepository->shouldReceive('resumoEntregasPorPlano')->once()->andReturn([
            [
                'id' => 'e1', 'descricao_entrega' => 'X', 'descricao' => 'Entrega futura',
                'data_inicio' => '2030-01-01', 'data_fim' => '2030-01-31',
                'meta' => ['quantitativo' => 10], 'realizado' => ['quantitativo' => 0],
                'repeticao_ativa' => 1, 'repeticao_valor' => 5, 'repeticao_unidade' => 'DIA',
                'etiquetas' => '[]', 'situacao' => 'EM_ANDAMENTO', 'entrega_pai_id' => null,
                'ponto_focal_nome' => null, 'esforco_planejado' => 0, 'esforco_realizado' => 0,
                'vinculo_planejamento' => 0, 'vinculo_cadeia_valor' => 0, 'vinculo_entrega_subordinada' => 0,
            ],
        ]);
        $this->planoEntregaRepository->shouldReceive('participantesPorPlano')->once()->andReturn([]);

        $dto = new \App\V2\PlanoEntrega\DTOs\PlanoEntregaEntregaBuscaDTO('pe-1');
        $linhas = $this->service->buscarEntregasPorPlano($dto);

        expect($linhas[0]['repeticao_ativa'])->toBeTrue()
            ->and($linhas[0]['proxima_repeticao'])->toBe('2030-01-01')
            ->and($linhas[0]['ultima_repeticao'])->toBeFalse();
    });

    test('entrega em curso com ciclos futuros retorna a próxima repetição', function () {
        $this->planoEntregaRepository->shouldReceive('resumoEntregasPorPlano')->once()->andReturn([
            [
                'id' => 'e1', 'descricao_entrega' => 'X', 'descricao' => 'Entrega em curso',
                'data_inicio' => '2020-01-01', 'data_fim' => '2099-12-31',
                'meta' => ['quantitativo' => 10], 'realizado' => ['quantitativo' => 0],
                'repeticao_ativa' => 1, 'repeticao_valor' => 1, 'repeticao_unidade' => 'SEMANA',
                'etiquetas' => '[]', 'situacao' => 'EM_ANDAMENTO', 'entrega_pai_id' => null,
                'ponto_focal_nome' => null, 'esforco_planejado' => 0, 'esforco_realizado' => 0,
                'vinculo_planejamento' => 0, 'vinculo_cadeia_valor' => 0, 'vinculo_entrega_subordinada' => 0,
            ],
        ]);
        $this->planoEntregaRepository->shouldReceive('participantesPorPlano')->once()->andReturn([]);

        $dto = new \App\V2\PlanoEntrega\DTOs\PlanoEntregaEntregaBuscaDTO('pe-1');
        $linhas = $this->service->buscarEntregasPorPlano($dto);

        // Período longo com ciclo semanal: ainda há ciclo seguinte após hoje.
        expect($linhas[0]['proxima_repeticao'])->not->toBeNull()
            ->and($linhas[0]['ultima_repeticao'])->toBeFalse();
    });

    test('entrega vencida sem ciclo seguinte indica última repetição sem data', function () {
        $this->planoEntregaRepository->shouldReceive('resumoEntregasPorPlano')->once()->andReturn([
            [
                'id' => 'e1', 'descricao_entrega' => 'X', 'descricao' => 'Entrega vencida',
                'data_inicio' => '2020-01-01', 'data_fim' => '2020-01-10',
                'meta' => ['quantitativo' => 10], 'realizado' => ['quantitativo' => 0],
                // Ciclos de 5 dias em um período de 10 dias: 2 ciclos, ambos vencidos.
                'repeticao_ativa' => 1, 'repeticao_valor' => 5, 'repeticao_unidade' => 'DIA',
                'etiquetas' => '[]', 'situacao' => 'EM_ANDAMENTO', 'entrega_pai_id' => null,
                'ponto_focal_nome' => null, 'esforco_planejado' => 0, 'esforco_realizado' => 0,
                'vinculo_planejamento' => 0, 'vinculo_cadeia_valor' => 0, 'vinculo_entrega_subordinada' => 0,
            ],
        ]);
        $this->planoEntregaRepository->shouldReceive('participantesPorPlano')->once()->andReturn([]);

        $dto = new \App\V2\PlanoEntrega\DTOs\PlanoEntregaEntregaBuscaDTO('pe-1');
        $linhas = $this->service->buscarEntregasPorPlano($dto);

        expect($linhas[0]['proxima_repeticao'])->toBeNull()
            ->and($linhas[0]['ultima_repeticao'])->toBeTrue();
    });

    test('linha com etiquetas decodifica o JSON para o array da entrega', function () {
        $etiquetas = json_encode([
            ['key' => 'prioridade', 'value' => 'Alta', 'icon' => 'bi-star-fill', 'color' => '#FF0000'],
            ['key' => 'critico', 'value' => 'Crítico', 'icon' => null, 'color' => null],
        ]);

        $this->planoEntregaRepository->shouldReceive('resumoEntregasPorPlano')->once()->andReturn([
            [
                'id' => 'e1', 'descricao_entrega' => 'X', 'descricao' => 'Entrega com etiquetas',
                'data_inicio' => '2026-01-01', 'data_fim' => '2026-06-30',
                'meta' => ['quantitativo' => 10], 'realizado' => ['quantitativo' => 0],
                'repeticao_ativa' => 0, 'repeticao_valor' => null, 'repeticao_unidade' => null,
                'etiquetas' => $etiquetas, 'situacao' => 'EM_ANDAMENTO', 'entrega_pai_id' => null,
                'ponto_focal_nome' => null, 'esforco_planejado' => 0, 'esforco_realizado' => 0,
                'vinculo_planejamento' => 0, 'vinculo_cadeia_valor' => 0, 'vinculo_entrega_subordinada' => 0,
            ],
        ]);
        $this->planoEntregaRepository->shouldReceive('participantesPorPlano')->once()->andReturn([]);

        $dto = new \App\V2\PlanoEntrega\DTOs\PlanoEntregaEntregaBuscaDTO('pe-1');
        $linhas = $this->service->buscarEntregasPorPlano($dto);

        expect($linhas[0]['etiquetas'])->toBe([
            ['key' => 'prioridade', 'value' => 'Alta', 'icon' => 'bi-star-fill', 'color' => '#FF0000'],
            ['key' => 'critico', 'value' => 'Crítico', 'icon' => null, 'color' => null],
        ]);
    });

    test('linha sem etiquetas e sem dados de repetição usa padrões vazios', function () {
        $this->planoEntregaRepository->shouldReceive('resumoEntregasPorPlano')->once()->andReturn([
            [
                'id' => 'e1', 'descricao_entrega' => 'X', 'descricao' => 'Entrega legada',
                'data_inicio' => '2026-01-01', 'data_fim' => '2026-06-30',
                'meta' => ['quantitativo' => 10], 'realizado' => ['quantitativo' => 0],
                // Repetição ativa sem valor/unidade (legado): sem ciclo calculável
                // → sem próxima repetição e marcada como última.
                'repeticao_ativa' => 1,
                'situacao' => 'EM_ANDAMENTO', 'entrega_pai_id' => null,
                'ponto_focal_nome' => null, 'esforco_planejado' => 0, 'esforco_realizado' => 0,
                'vinculo_planejamento' => 0, 'vinculo_cadeia_valor' => 0, 'vinculo_entrega_subordinada' => 0,
            ],
        ]);
        $this->planoEntregaRepository->shouldReceive('participantesPorPlano')->once()->andReturn([]);

        $dto = new \App\V2\PlanoEntrega\DTOs\PlanoEntregaEntregaBuscaDTO('pe-1');
        $linhas = $this->service->buscarEntregasPorPlano($dto);

        expect($linhas[0]['etiquetas'])->toBe([])
            ->and($linhas[0]['proxima_repeticao'])->toBeNull()
            ->and($linhas[0]['ultima_repeticao'])->toBeTrue();
    });
});
