<?php

namespace Tests\Unit\V2\PlanoEntrega\Entrega;

use App\Enums\RepeticaoUnidade;
use App\Exceptions\NotFoundException;
use App\Models\Entrega;
use App\Models\PlanoEntregaEntrega;
use App\Repository\EntregaRepository;
use App\Repository\PlanoEntregaEntregaRepository;
use App\V2\PlanoEntrega\Entrega\DTOs\PlanoEntregaEntregaStoreDTO;
use App\V2\PlanoEntrega\Entrega\DTOs\PlanoEntregaEntregaUpdateDTO;
use App\V2\PlanoEntrega\Entrega\PlanoEntregaEntregaService;
use App\V2\PlanoEntrega\Entrega\Validators\PlanoEntregaEntregaAuthorizationValidator;
use App\V2\PlanoEntrega\Entrega\Validators\PlanoEntregaEntregaStoreValidator;
use App\V2\PlanoEntrega\Entrega\Validators\PlanoEntregaEntregaUpdateValidator;
use App\V2\PlanoEntrega\Validators\PlanoEntregaAuthorizationValidator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Mockery;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function () {
    $this->authorizationValidator = Mockery::mock(PlanoEntregaEntregaAuthorizationValidator::class);
    $this->storeValidator = Mockery::mock(PlanoEntregaEntregaStoreValidator::class);
    $this->updateValidator = Mockery::mock(PlanoEntregaEntregaUpdateValidator::class);
    $this->entregaRepository = Mockery::mock(PlanoEntregaEntregaRepository::class);
    $this->catalogoRepository = Mockery::mock(EntregaRepository::class);
    $this->planoAuthorizationValidator = Mockery::mock(PlanoEntregaAuthorizationValidator::class);
    $this->situacaoPolicy = new \App\V2\PlanoEntrega\Entrega\PlanoEntregaEntregaSituacaoPolicy();
    $this->statusPolicy = new \App\V2\PlanoEntrega\PlanoEntregaStatusPolicy();
    $this->cienciaRegistrar = Mockery::mock(\App\V2\PlanoEntrega\Ciencia\PlanoEntregaCienciaRegistrar::class);
    $this->statusService = Mockery::mock(\App\V2\StatusService::class);
    app()->instance(\App\V2\StatusService::class, $this->statusService);

    $this->service = new PlanoEntregaEntregaService(
        $this->authorizationValidator,
        $this->storeValidator,
        $this->updateValidator,
        $this->entregaRepository,
        $this->catalogoRepository,
        $this->planoAuthorizationValidator,
        $this->situacaoPolicy,
        $this->statusPolicy,
        $this->cienciaRegistrar,
    );

    DB::shouldReceive('transaction')->andReturnUsing(fn (callable $cb) => $cb())->byDefault();

    // Por padrão, nenhuma ciência é registrada (planos sem status / não Em Execução).
    $this->cienciaRegistrar->shouldReceive('registrarInclusaoEntrega')->byDefault();
    $this->cienciaRegistrar->shouldReceive('registrarAlteracaoMetaEntrega')->byDefault();

    // Catálogo padrão resolvido por tipo (QUANTIDADE por default); os testes de store
    // específicos sobrescrevem com expectativas próprias (->once()->with(...)).
    $catalogoPadrao = Mockery::mock(Entrega::class)->makePartial();
    $catalogoPadrao->id = 'catalogo-1';
    $this->catalogoRepository->shouldReceive('findFirstByTipoIndicador')->andReturn($catalogoPadrao)->byDefault();
});

afterEach(function () {
    Mockery::close();
});

function storeDTO(array $overrides = []): PlanoEntregaEntregaStoreDTO
{
    $defaults = [
        'meta_valor' => 20.0,
        'repeticao_ativa' => false,
        'repeticao_valor' => null,
        'repeticao_unidade' => null,
    ];
    $data = array_merge($defaults, $overrides);

    return new PlanoEntregaEntregaStoreDTO(
        planoEntregaId: 'plano-1',
        descricaoEntrega: 'Relatório elaborado',
        descricao: 'Descrição',
        dataInicio: '2026-01-01',
        dataFim: '2026-06-30',
        iniciarAutomaticamente: false,
        tipoMeta: \App\Enums\TipoMeta::QUANTIDADE,
        metaValor: $data['meta_valor'],
        progressoInicio: 0.0,
        descricaoMeta: 'Descrição da meta',
        repeticaoAtiva: $data['repeticao_ativa'],
        repeticaoValor: $data['repeticao_valor'],
        repeticaoUnidade: $data['repeticao_unidade'],
        demandanteId: 'unidade-1',
        destinatario: 'Diretoria',
    );
}

function updateDTO(): PlanoEntregaEntregaUpdateDTO
{
    return new PlanoEntregaEntregaUpdateDTO(
        planoEntregaId: 'plano-1',
        entregaId: 'entrega-1',
        descricaoEntrega: 'Relatório revisado',
        descricao: 'Nova descrição',
        dataInicio: '2026-01-01',
        dataFim: '2026-06-30',
        iniciarAutomaticamente: false,
        tipoMeta: \App\Enums\TipoMeta::QUANTIDADE,
        metaValor: 30.0,
        progressoInicio: 0.0,
        descricaoMeta: 'Meta revisada',
        repeticaoAtiva: false,
        repeticaoValor: null,
        repeticaoUnidade: null,
        demandanteId: 'unidade-1',
        destinatario: 'Diretoria',
    );
}

describe('PlanoEntregaEntregaService::store', function () {

    test('autoriza, valida, monta dados e cria a entrega com a unidade', function () {
        Auth::shouldReceive('id')->andReturn('usuario-1');
        $plano = Mockery::mock(\App\Models\PlanoEntrega::class)->makePartial();
        $this->authorizationValidator->shouldReceive('validar')->once()->with('plano-1', 'usuario-1')->andReturn($plano);
        $this->authorizationValidator->shouldReceive('autorizarCicloVida')->once()->with($plano, 'usuario-1');
        $this->storeValidator->shouldReceive('validar')->once();

        $catalogo = Mockery::mock(Entrega::class)->makePartial();
        $catalogo->id = 'catalogo-1';
        $this->catalogoRepository->shouldReceive('findFirstByTipoIndicador')
            ->once()->with('QUANTIDADE')->andReturn($catalogo);

        $entrega = Mockery::mock(PlanoEntregaEntrega::class);

        $this->entregaRepository->shouldReceive('create')
            ->once()
            ->with(Mockery::on(function (array $data) {
                return $data['entrega_id'] === 'catalogo-1'
                    && $data['realizado'] === ['quantitativo' => 0]
                    && !array_key_exists('homologado', $data)
                    && !array_key_exists('progresso_esperado', $data)
                    && !array_key_exists('progresso_realizado', $data);
            }))
            ->andReturn($entrega);

        $this->statusService->shouldReceive('atualizaStatus')->once()->with($entrega, 'INCLUIDO', 'Entrega incluída.');

        expect($this->service->store(storeDTO()))->toBe($entrega);
    });

    test('#2461 RN28-31 - inclusão em plano Em Execução registra ciência da chefia superior', function () {
        Auth::shouldReceive('id')->andReturn('usuario-1');
        $plano = Mockery::mock(\App\Models\PlanoEntrega::class)->makePartial();
        $plano->status = 'ATIVO';
        $this->authorizationValidator->shouldReceive('validar')->once()->andReturn($plano);
        $this->authorizationValidator->shouldReceive('autorizarCicloVida')->once();
        $this->storeValidator->shouldReceive('validar')->once();

        $entrega = Mockery::mock(PlanoEntregaEntrega::class);
        $this->entregaRepository->shouldReceive('create')->once()->andReturn($entrega);
        $this->statusService->shouldReceive('atualizaStatus')->once();

        $this->cienciaRegistrar->shouldReceive('registrarInclusaoEntrega')->once()->with($plano, $entrega);

        expect($this->service->store(storeDTO()))->toBe($entrega);
    });

    test('#2461 - inclusão em plano fora de Em Execução NÃO registra ciência', function () {
        Auth::shouldReceive('id')->andReturn('usuario-1');
        $plano = Mockery::mock(\App\Models\PlanoEntrega::class)->makePartial();
        $plano->status = 'INCLUIDO';
        $this->authorizationValidator->shouldReceive('validar')->once()->andReturn($plano);
        $this->authorizationValidator->shouldReceive('autorizarCicloVida')->once();
        $this->storeValidator->shouldReceive('validar')->once();

        $entrega = Mockery::mock(PlanoEntregaEntrega::class);
        $this->entregaRepository->shouldReceive('create')->once()->andReturn($entrega);
        $this->statusService->shouldReceive('atualizaStatus')->once();

        $this->cienciaRegistrar->shouldNotReceive('registrarInclusaoEntrega');

        expect($this->service->store(storeDTO()))->toBe($entrega);
    });

    test('cria entrega de catálogo padrão quando não existe uma do tipo QUANTIDADE', function () {
        Auth::shouldReceive('id')->andReturn('usuario-1');
        $this->authorizationValidator->shouldReceive('validar')->once()->andReturn(Mockery::mock(\App\Models\PlanoEntrega::class)->makePartial());
        $this->authorizationValidator->shouldReceive('autorizarCicloVida')->once();
        $this->storeValidator->shouldReceive('validar')->once();

        $this->catalogoRepository->shouldReceive('findFirstByTipoIndicador')
            ->once()->with('QUANTIDADE')->andReturn(null);

        $novoCatalogo = Mockery::mock(Entrega::class)->makePartial();
        $novoCatalogo->id = 'catalogo-novo';
        $this->catalogoRepository->shouldReceive('create')->once()->andReturn($novoCatalogo);

        $entrega = Mockery::mock(PlanoEntregaEntrega::class);

        $this->entregaRepository->shouldReceive('create')
            ->once()
            ->with(Mockery::on(fn (array $data) => $data['entrega_id'] === 'catalogo-novo'))
            ->andReturn($entrega);

        $this->statusService->shouldReceive('atualizaStatus')->once()->with($entrega, 'INCLUIDO', 'Entrega incluída.');

        expect($this->service->store(storeDTO()))->toBe($entrega);
    });

    test('RN24-A/B - tipo PORCENTAGEM resolve catálogo PORCENTAGEM e grava meta em porcentagem', function () {
        Auth::shouldReceive('id')->andReturn('usuario-1');
        $this->authorizationValidator->shouldReceive('validar')->once()->andReturn(Mockery::mock(\App\Models\PlanoEntrega::class)->makePartial());
        $this->authorizationValidator->shouldReceive('autorizarCicloVida')->once();
        $this->storeValidator->shouldReceive('validar')->once();

        $catalogo = Mockery::mock(Entrega::class)->makePartial();
        $catalogo->id = 'catalogo-pct';
        $this->catalogoRepository->shouldReceive('findFirstByTipoIndicador')
            ->once()->with('PORCENTAGEM')->andReturn($catalogo);

        $entrega = Mockery::mock(PlanoEntregaEntrega::class);

        $this->entregaRepository->shouldReceive('create')
            ->once()
            ->with(Mockery::on(function (array $data) {
                return $data['entrega_id'] === 'catalogo-pct'
                    && $data['meta'] === ['porcentagem' => 80.0]
                    && $data['progresso_inicio'] === ['porcentagem' => 0.0]
                    && $data['realizado'] === ['porcentagem' => 0];
            }))
            ->andReturn($entrega);

        $this->statusService->shouldReceive('atualizaStatus')->once();

        $dto = new PlanoEntregaEntregaStoreDTO(
            planoEntregaId: 'plano-1',
            descricaoEntrega: 'Meta percentual',
            descricao: 'Descrição',
            dataInicio: '2026-01-01',
            dataFim: '2026-06-30',
            iniciarAutomaticamente: false,
            tipoMeta: \App\Enums\TipoMeta::PORCENTAGEM,
            metaValor: 80.0,
            progressoInicio: 0.0,
            descricaoMeta: 'Descrição da meta',
            repeticaoAtiva: false,
            repeticaoValor: null,
            repeticaoUnidade: null,
            demandanteId: 'unidade-1',
            destinatario: 'Diretoria',
        );

        expect($this->service->store($dto))->toBe($entrega);
    });
});

describe('PlanoEntregaEntregaService::update', function () {

    test('autoriza, busca por id+plano, valida e atualiza a entrega', function () {
        Auth::shouldReceive('id')->andReturn('usuario-1');
        $plano = Mockery::mock(\App\Models\PlanoEntrega::class)->makePartial();
        $this->authorizationValidator->shouldReceive('validar')->once()->with('plano-1', 'usuario-1')->andReturn($plano);
        $this->authorizationValidator->shouldReceive('autorizarCicloVida')->once()->with($plano, 'usuario-1');

        $entrega = Mockery::mock(PlanoEntregaEntrega::class)->makePartial();
        $entrega->id = 'entrega-1';
        $entrega->unidade_id = 'unidade-1';
        $entrega->ponto_focal_id = null;

        $this->entregaRepository->shouldReceive('findByIdAndPlano')
            ->once()->with('entrega-1', 'plano-1')->andReturn($entrega);

        $this->updateValidator->shouldReceive('validar')->once()->with(Mockery::type(PlanoEntregaEntregaUpdateDTO::class), $entrega);
        $this->entregaRepository->shouldNotReceive('isUsuarioElegivelPontoFocal');

        $atualizada = Mockery::mock(PlanoEntregaEntrega::class);

        $this->entregaRepository->shouldReceive('update')
            ->once()->with('entrega-1', Mockery::type('array'))->andReturn($atualizada);

        expect($this->service->update(updateDTO()))->toBe($atualizada);
    });

    test('#2461 RN28-31 - alteração de meta em plano Em Execução registra ciência da chefia superior', function () {
        Auth::shouldReceive('id')->andReturn('usuario-1');
        $plano = Mockery::mock(\App\Models\PlanoEntrega::class)->makePartial();
        $plano->status = 'ATIVO';
        $this->authorizationValidator->shouldReceive('validar')->once()->andReturn($plano);
        $this->authorizationValidator->shouldReceive('autorizarCicloVida')->once();

        // Entrega atual com meta 20; updateDTO() altera para 30 → meta alterada.
        $entrega = Mockery::mock(PlanoEntregaEntrega::class)->makePartial();
        $entrega->id = 'entrega-1';
        $entrega->unidade_id = 'unidade-1';
        $entrega->ponto_focal_id = null;
        $entrega->meta = ['quantitativo' => 20];
        $entrega->progresso_inicio = ['quantitativo' => 0];
        $entrega->descricao_meta = 'Meta original';

        $this->entregaRepository->shouldReceive('findByIdAndPlano')->once()->andReturn($entrega);
        $this->updateValidator->shouldReceive('validar')->once();

        $atualizada = Mockery::mock(PlanoEntregaEntrega::class);
        $this->entregaRepository->shouldReceive('update')->once()->andReturn($atualizada);

        $this->cienciaRegistrar->shouldReceive('registrarAlteracaoMetaEntrega')->once()->with($plano, $atualizada);

        expect($this->service->update(updateDTO()))->toBe($atualizada);
    });

    test('#2461 - alteração sem mudança de meta em plano Em Execução NÃO registra ciência', function () {
        Auth::shouldReceive('id')->andReturn('usuario-1');
        $plano = Mockery::mock(\App\Models\PlanoEntrega::class)->makePartial();
        $plano->status = 'ATIVO';
        $this->authorizationValidator->shouldReceive('validar')->once()->andReturn($plano);
        $this->authorizationValidator->shouldReceive('autorizarCicloVida')->once();

        // Entrega atual já com os MESMOS valores de meta do updateDTO() (30 / 0 / 'Meta revisada').
        $entrega = Mockery::mock(PlanoEntregaEntrega::class)->makePartial();
        $entrega->id = 'entrega-1';
        $entrega->unidade_id = 'unidade-1';
        $entrega->ponto_focal_id = null;
        $entrega->meta = ['quantitativo' => 30];
        $entrega->progresso_inicio = ['quantitativo' => 0];
        $entrega->descricao_meta = 'Meta revisada';

        $this->entregaRepository->shouldReceive('findByIdAndPlano')->once()->andReturn($entrega);
        $this->updateValidator->shouldReceive('validar')->once();
        $this->entregaRepository->shouldReceive('update')->once()->andReturn(Mockery::mock(PlanoEntregaEntrega::class));

        $this->cienciaRegistrar->shouldNotReceive('registrarAlteracaoMetaEntrega');

        $this->service->update(updateDTO());
    });

    test('#2431 RN40 - limpa o ponto focal quando não é elegível na unidade responsável pela entrega', function () {
        Auth::shouldReceive('id')->andReturn('usuario-1');
        $plano = Mockery::mock(\App\Models\PlanoEntrega::class)->makePartial();
        $plano->unidade_id = 'plano-1';
        $this->authorizationValidator->shouldReceive('validar')->once()->andReturn($plano);
        $this->authorizationValidator->shouldReceive('autorizarCicloVida')->once();

        $entrega = Mockery::mock(PlanoEntregaEntrega::class)->makePartial();
        $entrega->id = 'entrega-1';
        $entrega->unidade_id = 'unidade-antiga';
        $entrega->ponto_focal_id = 'user-1';

        $this->entregaRepository->shouldReceive('findByIdAndPlano')->once()->andReturn($entrega);
        $this->updateValidator->shouldReceive('validar')->once();
        // RN40: a referência é a unidade do plano (responsável pela entrega), não a demandante
        $this->entregaRepository->shouldReceive('isUsuarioElegivelPontoFocal')->once()->with('plano-1', 'user-1')
            ->andReturn(false);
        $this->entregaRepository->shouldReceive('update')->once()
            ->with('entrega-1', Mockery::on(fn (array $d) => array_key_exists('ponto_focal_id', $d) && $d['ponto_focal_id'] === null))
            ->andReturn(Mockery::mock(PlanoEntregaEntrega::class));

        $this->service->update(updateDTO());
    });

    test('#2431 RN40 - mantém o ponto focal quando ele continua elegível na unidade responsável pela entrega', function () {
        Auth::shouldReceive('id')->andReturn('usuario-1');
        $plano = Mockery::mock(\App\Models\PlanoEntrega::class)->makePartial();
        $plano->unidade_id = 'plano-1';
        $this->authorizationValidator->shouldReceive('validar')->once()->andReturn($plano);
        $this->authorizationValidator->shouldReceive('autorizarCicloVida')->once();

        $entrega = Mockery::mock(PlanoEntregaEntrega::class)->makePartial();
        $entrega->id = 'entrega-1';
        $entrega->unidade_id = 'unidade-antiga';
        $entrega->ponto_focal_id = 'user-1';

        $this->entregaRepository->shouldReceive('findByIdAndPlano')->once()->andReturn($entrega);
        $this->updateValidator->shouldReceive('validar')->once();
        $this->entregaRepository->shouldReceive('isUsuarioElegivelPontoFocal')->once()->with('plano-1', 'user-1')
            ->andReturn(true);
        $this->entregaRepository->shouldReceive('update')->once()
            ->with('entrega-1', Mockery::on(fn (array $d) => !array_key_exists('ponto_focal_id', $d)))
            ->andReturn(Mockery::mock(PlanoEntregaEntrega::class));

        $this->service->update(updateDTO());
    });

    test('lança NotFoundException quando a entrega não pertence ao plano', function () {
        Auth::shouldReceive('id')->andReturn('usuario-1');
        $this->authorizationValidator->shouldReceive('validar')->once()->andReturn(Mockery::mock(\App\Models\PlanoEntrega::class)->makePartial());
        $this->authorizationValidator->shouldReceive('autorizarCicloVida')->once();

        $dto = new PlanoEntregaEntregaUpdateDTO(
            planoEntregaId: 'plano-1',
            entregaId: 'entrega-x',
            descricaoEntrega: 'x',
            descricao: 'x',
            dataInicio: '2026-01-01',
            dataFim: '2026-06-30',
            iniciarAutomaticamente: false,
            tipoMeta: \App\Enums\TipoMeta::QUANTIDADE,
            metaValor: 1.0,
            progressoInicio: 0.0,
            descricaoMeta: 'x',
            repeticaoAtiva: false,
            repeticaoValor: null,
            repeticaoUnidade: null,
            demandanteId: 'unidade-1',
            destinatario: 'Diretoria',
        );

        $this->entregaRepository->shouldReceive('findByIdAndPlano')
            ->once()->with('entrega-x', 'plano-1')->andReturn(null);

        $this->updateValidator->shouldNotReceive('validar');
        $this->entregaRepository->shouldNotReceive('update');

        $this->service->update($dto);
    })->throws(NotFoundException::class, 'Entrega não encontrada.');
});

describe('PlanoEntregaEntregaService::detalhe', function () {

    test('monta EntregaDetalheDTO com resumo, esforços e contribuições', function () {
        Auth::shouldReceive('id')->andReturn('usuario-1');
        $entrega = Mockery::mock(PlanoEntregaEntrega::class)->makePartial();
        $entrega->id = 'entrega-1';
        $entrega->numero = 7;
        $entrega->plano_entrega_id = 'plano-1';
        $entrega->descricao_entrega = 'Detalhe';
        $entrega->descricao = 'Validação Cadastral';
        $entrega->descricao_meta = 'Meta desc';
        $entrega->data_inicio = '2026-10-01';
        $entrega->data_fim = '2026-10-31';
        $entrega->meta = ['quantitativo' => 100];
        $entrega->realizado = ['quantitativo' => 75];
        $entrega->repeticao_ativa = false;
        $entrega->repeticao_valor = null;
        $entrega->repeticao_unidade = null;
        $entrega->destinatario = 'Unidades';
        $entrega->ponto_focal_id = null;
        $entrega->situacao = \App\Enums\EntregaSituacao::EM_ANDAMENTO;
        $entrega->created_at = \Carbon\Carbon::parse('2026-09-01 10:00:00');
        $entrega->setRelation('pontoFocal', null);
        $entrega->etiquetas = [
            ['key' => 'k1', 'icon' => 'bi bi-bar-chart', 'color' => '#1bac4b', 'value' => 'Atividade'],
        ];
        $entrega->setRelation('unidade', null);
        $planoEntrega = Mockery::mock(\App\Models\PlanoEntrega::class)->makePartial();
        $planoEntrega->numero = 42;
        $planoEntrega->versao_tela = 1;
        $entrega->setRelation('planoEntrega', $planoEntrega);

        $planoDetalhe = Mockery::mock(\App\Models\PlanoEntrega::class)->makePartial();
        $this->planoAuthorizationValidator->shouldReceive('autorizarLeitura')
            ->once()->with('plano-1', 'usuario-1')->andReturn($planoDetalhe);

        $this->entregaRepository->shouldReceive('findByIdComRelacoes')
            ->once()->with('entrega-1', 'plano-1')->andReturn($entrega);
        $this->entregaRepository->shouldReceive('resumoEscalarEntrega')
            ->once()->with('entrega-1')->andReturn(new \App\V2\PlanoEntrega\Entrega\DTOs\ResumoEntregaDTO(
                esforcoPlanejado: 200.0,
                esforcoRealizado: 50.0,
                vinculoPlanejamento: true,
                vinculoCadeiaValor: false,
            ));
        $this->entregaRepository->shouldReceive('participantesDaEntrega')
            ->once()->with('entrega-1')->andReturn([]);
        $this->entregaRepository->shouldReceive('contribuicoesIndividuais')
            ->once()->with('entrega-1')->andReturn([]);
        $this->entregaRepository->shouldReceive('historicoEntrega')
            ->once()->with('entrega-1')->andReturn([
                ['codigo' => 'INCLUIDO', 'justificativa' => 'Entrega incluída.', 'data_hora' => '2026-09-01 10:00:00', 'responsavel' => 'Ana'],
                ['codigo' => 'EM_ANDAMENTO', 'justificativa' => 'Entrega iniciada.', 'data_hora' => '2026-09-02 09:00:00', 'responsavel' => 'Ana'],
                ['codigo' => 'PAUSADA', 'justificativa' => 'Aguardando insumo', 'data_hora' => '2026-09-03 09:00:00', 'responsavel' => 'Ana'],
            ]);

        $this->authorizationValidator->shouldReceive('autorizarCicloVidaBool')
            ->once()->with($planoDetalhe, 'usuario-1')->andReturn(true);
        $this->authorizationValidator->shouldReceive('podeGerirRegistroExecucao')
            ->once()->with($planoDetalhe, $entrega, 'usuario-1')->andReturn(true);

        $dto = $this->service->detalhe('plano-1', 'entrega-1');
        $arr = $dto->toArray();

        expect($arr['nome'])->toBe('Validação Cadastral')
            ->and($arr['numero'])->toBe(7)
            ->and($arr['plano_entrega_numero'])->toBe(42)
            ->and($arr['plano_versao_tela'])->toBe(1)
            ->and($arr['meta_valor'])->toBe(100.0)
            ->and($arr['valor_atingido'])->toBe(75.0)
            ->and($arr['esforco_planejado'])->toBe(200.0)
            ->and($arr['esforco_realizado'])->toBe(50.0)
            ->and($arr['esforco_realizado_percentual'])->toBe(25.0)
            ->and($arr['vinculo_planejamento'])->toBeTrue()
            ->and($arr['vinculo_cadeia_valor'])->toBeFalse()
            ->and($arr['permissoes']['pode_gerir'])->toBeTrue()
            ->and($arr['permissoes']['pode_gerir_registro_execucao'])->toBeTrue();

        // #2431 RN90-95: Incluir (registrado no store) + transições, em ordem
        expect($arr['historico'])->toHaveCount(3)
            ->and($arr['historico'][0]['acao'])->toBe('Incluir')
            ->and($arr['historico'][0]['responsavel'])->toBe('Ana')
            ->and($arr['historico'][1]['acao'])->toBe('Iniciar')
            ->and($arr['historico'][2]['acao'])->toBe('Pausar')
            ->and($arr['historico'][2]['justificativa'])->toBe('Aguardando insumo');

        expect(json_encode($arr['etiquetas']))
            ->toBe('[{"key":"k1","icon":"bi bi-bar-chart","color":"#1bac4b","value":"Atividade"}]');
    });

    test('lança NotFoundException quando a entrega não existe', function () {
        Auth::shouldReceive('id')->andReturn('usuario-1');
        $this->planoAuthorizationValidator->shouldReceive('autorizarLeitura')
            ->once()->with('plano-1', 'usuario-1')->andReturn(Mockery::mock(\App\Models\PlanoEntrega::class)->makePartial());

        $this->entregaRepository->shouldReceive('findByIdComRelacoes')
            ->once()->with('entrega-x', 'plano-1')->andReturn(null);

        $this->entregaRepository->shouldNotReceive('resumoEscalarEntrega');

        $this->service->detalhe('plano-1', 'entrega-x');
    })->throws(NotFoundException::class, 'Entrega não encontrada.');
});

describe('PlanoEntregaEntregaService::legado', function () {

    test('devolve os dados legados da entrega de um plano criado na v1', function () {
        Auth::shouldReceive('id')->andReturn('usuario-1');
        $plano = Mockery::mock(\App\Models\PlanoEntrega::class)->makePartial();
        $plano->versao_tela = 1;
        $this->planoAuthorizationValidator->shouldReceive('autorizarLeitura')
            ->once()->with('plano-1', 'usuario-1')->andReturn($plano);

        $entrega = Mockery::mock(PlanoEntregaEntrega::class)->makePartial();
        $entrega->id = 'entrega-1';
        $this->entregaRepository->shouldReceive('findByIdAndPlano')
            ->once()->with('entrega-1', 'plano-1')->andReturn($entrega);

        $legado = new \App\V2\PlanoEntrega\Entrega\DTOs\EntregaLegadoDTO(
            formatoMetaLegado: true,
            catalogoNome: 'Meta de valor',
            tipoIndicador: 'VALOR',
            metaOriginal: '1000',
            progressoInicioOriginal: '0',
            realizadoOriginal: '250',
            progressoEsperado: 50.0,
            progressoRealizado: 25.0,
            homologado: true,
            entregaSuperiorNome: null,
            entregaSuperiorUnidadeSigla: null,
            entregaSuperiorPlanoNumero: null,
            entregaSuperiorPlanoNome: null,
            produtos: [],
            comentarios: [],
        );
        $this->entregaRepository->shouldReceive('buscarDadosLegado')->once()->with('entrega-1')->andReturn($legado);

        expect($this->service->legado('plano-1', 'entrega-1'))->toBe($legado);
    });

    test('lança NotFoundException quando o plano foi criado na v2', function () {
        Auth::shouldReceive('id')->andReturn('usuario-1');
        $plano = Mockery::mock(\App\Models\PlanoEntrega::class)->makePartial();
        $plano->versao_tela = 2;
        $this->planoAuthorizationValidator->shouldReceive('autorizarLeitura')->once()->andReturn($plano);

        $this->entregaRepository->shouldNotReceive('findByIdAndPlano');
        $this->entregaRepository->shouldNotReceive('buscarDadosLegado');

        $this->service->legado('plano-1', 'entrega-1');
    })->throws(NotFoundException::class, 'A Entrega não possui dados legados.');

    test('lança NotFoundException quando a entrega não pertence ao plano', function () {
        Auth::shouldReceive('id')->andReturn('usuario-1');
        $plano = Mockery::mock(\App\Models\PlanoEntrega::class)->makePartial();
        $plano->versao_tela = 1;
        $this->planoAuthorizationValidator->shouldReceive('autorizarLeitura')->once()->andReturn($plano);
        $this->entregaRepository->shouldReceive('findByIdAndPlano')->once()->with('entrega-x', 'plano-1')->andReturn(null);
        $this->entregaRepository->shouldNotReceive('buscarDadosLegado');

        $this->service->legado('plano-1', 'entrega-x');
    })->throws(NotFoundException::class, 'Entrega não encontrada.');
});

describe('PlanoEntregaEntregaService::definirPontoFocal', function () {

    test('RN40 - define o ponto focal quando elegível na unidade responsável pela entrega', function () {
        Auth::shouldReceive('id')->andReturn('usuario-1');

        $entrega = Mockery::mock(PlanoEntregaEntrega::class)->makePartial();
        $entrega->id = 'entrega-1';
        $entrega->unidade_id = 'unidade-1';

        $plano = Mockery::mock(\App\Models\PlanoEntrega::class)->makePartial();
        $plano->unidade_id = 'plano-1';
        $this->authorizationValidator->shouldReceive('validar')->once()->with('plano-1', 'usuario-1')->andReturn($plano);
        $this->authorizationValidator->shouldReceive('autorizarCicloVida')->once();
        $this->entregaRepository->shouldReceive('findByIdAndPlano')->once()->with('entrega-1', 'plano-1')->andReturn($entrega);
        $this->entregaRepository->shouldReceive('isUsuarioElegivelPontoFocal')->once()->with('plano-1', 'user-2')
            ->andReturn(true);
        $this->entregaRepository->shouldReceive('update')->once()->with('entrega-1', ['ponto_focal_id' => 'user-2'])->andReturn($entrega);

        $dto = new \App\V2\PlanoEntrega\Entrega\DTOs\DefinirPontoFocalDTO('plano-1', 'entrega-1', 'user-2');

        expect($this->service->definirPontoFocal($dto))->toBe($entrega);
    });

    test('remove o ponto focal quando id é nulo, sem checar elegibilidade', function () {
        Auth::shouldReceive('id')->andReturn('usuario-1');

        $entrega = Mockery::mock(PlanoEntregaEntrega::class)->makePartial();
        $entrega->id = 'entrega-1';
        $entrega->unidade_id = 'unidade-1';

        $plano = Mockery::mock(\App\Models\PlanoEntrega::class)->makePartial();
        $plano->unidade_id = 'plano-1';
        $this->authorizationValidator->shouldReceive('validar')->once()->with('plano-1', 'usuario-1')->andReturn($plano);
        $this->authorizationValidator->shouldReceive('autorizarCicloVida')->once();
        $this->entregaRepository->shouldReceive('findByIdAndPlano')->once()->andReturn($entrega);
        $this->entregaRepository->shouldNotReceive('isUsuarioElegivelPontoFocal');
        $this->entregaRepository->shouldReceive('update')->once()->with('entrega-1', ['ponto_focal_id' => null])->andReturn($entrega);

        $dto = new \App\V2\PlanoEntrega\Entrega\DTOs\DefinirPontoFocalDTO('plano-1', 'entrega-1', null);

        expect($this->service->definirPontoFocal($dto))->toBe($entrega);
    });

    test('RN40 - rejeita ponto focal não elegível na unidade responsável pela entrega', function () {
        Auth::shouldReceive('id')->andReturn('usuario-1');

        $entrega = Mockery::mock(PlanoEntregaEntrega::class)->makePartial();
        $entrega->id = 'entrega-1';
        $entrega->unidade_id = 'unidade-1';

        $plano = Mockery::mock(\App\Models\PlanoEntrega::class)->makePartial();
        $plano->unidade_id = 'plano-1';
        $this->authorizationValidator->shouldReceive('validar')->once()->andReturn($plano);
        $this->authorizationValidator->shouldReceive('autorizarCicloVida')->once();
        $this->entregaRepository->shouldReceive('findByIdAndPlano')->once()->andReturn($entrega);
        $this->entregaRepository->shouldReceive('isUsuarioElegivelPontoFocal')->once()->with('plano-1', 'estranho')
            ->andReturn(false);
        $this->entregaRepository->shouldNotReceive('update');

        $dto = new \App\V2\PlanoEntrega\Entrega\DTOs\DefinirPontoFocalDTO('plano-1', 'entrega-1', 'estranho');

        $this->service->definirPontoFocal($dto);
    })->throws(\App\Exceptions\ValidateException::class, 'O Ponto Focal deve estar lotado, vinculado ou ser delegado da unidade responsável pela Entrega.');

    test('lança NotFoundException quando a entrega não existe', function () {
        Auth::shouldReceive('id')->andReturn('usuario-1');

        $this->authorizationValidator->shouldReceive('validar')->once()->andReturn(Mockery::mock(\App\Models\PlanoEntrega::class)->makePartial());
        $this->authorizationValidator->shouldReceive('autorizarCicloVida')->once();
        $this->entregaRepository->shouldReceive('findByIdAndPlano')->once()->andReturn(null);
        $this->entregaRepository->shouldNotReceive('update');

        $dto = new \App\V2\PlanoEntrega\Entrega\DTOs\DefinirPontoFocalDTO('plano-1', 'entrega-x', 'user-1');

        $this->service->definirPontoFocal($dto);
    })->throws(NotFoundException::class, 'Entrega não encontrada.');
});

describe('registrosExecucaoIndividuais (#2676 RN01-RN17)', function () {
    test('autoriza leitura, monta cabeçalho da entrega e delega filtros ao repository', function () {
        Auth::shouldReceive('id')->andReturn('usuario-1');

        $this->planoAuthorizationValidator->shouldReceive('autorizarLeitura')->once()->with('plano-1', 'usuario-1');

        $entrega = Mockery::mock(PlanoEntregaEntrega::class)->makePartial();
        $entrega->id = 'entrega-1';
        $entrega->numero = 7;
        $entrega->descricao = 'Relatório elaborado';

        $this->entregaRepository->shouldReceive('findByIdComRelacoes')->once()->with('entrega-1', 'plano-1')->andReturn($entrega);

        $this->entregaRepository->shouldReceive('registrosExecucaoIndividuais')
            ->once()
            ->with('entrega-1', 'user-9', '2025-01-01', '2025-12-31')
            ->andReturn([[
                'id' => 'ptcc-1',
                'participante' => 'Ana',
                'plano_trabalho_id' => 'pt-1',
                'plano_trabalho_numero' => 3,
                'pt_data_inicio' => '2025-01-01 00:00:00',
                'pt_data_fim' => '2025-06-30 00:00:00',
                'periodo_inicio' => '2025-01-01',
                'periodo_fim' => '2025-01-31',
                'esforco_planejado' => 4.0,
                'esforco_realizado' => 2.0,
                'conteudo' => 'Fiz X',
                'registrado_at' => '2025-02-01 10:00:00',
            ]]);

        $this->entregaRepository->shouldReceive('participantesComRegistroIndividual')
            ->once()
            ->with('entrega-1')
            ->andReturn([['usuario_id' => 'user-9', 'nome' => 'Ana']]);

        $query = new \App\V2\PlanoEntrega\Entrega\DTOs\RegistrosExecucaoIndividuaisQueryDTO(
            planoEntregaId: 'plano-1',
            entregaId: 'entrega-1',
            participanteId: 'user-9',
            periodoInicio: '2025-01-01',
            periodoFim: '2025-12-31',
        );

        $resultado = $this->service->registrosExecucaoIndividuais($query);

        expect($resultado['entrega'])->toBe(['id' => 'entrega-1', 'numero' => 7, 'nome' => 'Relatório elaborado']);
        expect($resultado['registros'])->toHaveCount(1);
        expect($resultado['registros'][0]['esforco_planejado'])->toBe(4.0);
        expect($resultado['registros'][0]['conteudo'])->toBe('Fiz X');
        expect($resultado['participantes'])->toBe([['usuario_id' => 'user-9', 'nome' => 'Ana']]);
    });

    test('preserva esforço planejado nulo vindo do repository (registro sem planejamento)', function () {
        Auth::shouldReceive('id')->andReturn('usuario-1');

        $this->planoAuthorizationValidator->shouldReceive('autorizarLeitura')->once();

        $entrega = Mockery::mock(PlanoEntregaEntrega::class)->makePartial();
        $entrega->id = 'entrega-1';
        $entrega->numero = 1;
        $entrega->descricao_entrega = 'Entrega';
        $this->entregaRepository->shouldReceive('findByIdComRelacoes')->once()->andReturn($entrega);

        $this->entregaRepository->shouldReceive('registrosExecucaoIndividuais')->once()->andReturn([[
            'id' => 'ptcc-1',
            'participante' => 'Ana',
            'plano_trabalho_id' => 'pt-1',
            'plano_trabalho_numero' => 3,
            'pt_data_inicio' => '2025-01-01 00:00:00',
            'pt_data_fim' => '2025-06-30 00:00:00',
            'periodo_inicio' => '2025-01-01',
            'periodo_fim' => '2025-01-31',
            'esforco_planejado' => null,
            'esforco_realizado' => 2.0,
            'conteudo' => 'Executado sem planejamento',
            'registrado_at' => '2025-02-01 10:00:00',
        ]]);
        $this->entregaRepository->shouldReceive('participantesComRegistroIndividual')->once()->andReturn([]);

        $query = new \App\V2\PlanoEntrega\Entrega\DTOs\RegistrosExecucaoIndividuaisQueryDTO('plano-1', 'entrega-1');

        $resultado = $this->service->registrosExecucaoIndividuais($query);

        expect($resultado['registros'][0]['esforco_planejado'])->toBeNull();
    });

    test('lança NotFoundException quando a entrega não existe', function () {
        Auth::shouldReceive('id')->andReturn('usuario-1');
        $this->planoAuthorizationValidator->shouldReceive('autorizarLeitura')->once();
        $this->entregaRepository->shouldReceive('findByIdComRelacoes')->once()->andReturn(null);
        $this->entregaRepository->shouldNotReceive('registrosExecucaoIndividuais');

        $query = new \App\V2\PlanoEntrega\Entrega\DTOs\RegistrosExecucaoIndividuaisQueryDTO('plano-1', 'entrega-x');

        $this->service->registrosExecucaoIndividuais($query);
    })->throws(NotFoundException::class, 'Entrega não encontrada.');
});

describe('PlanoEntregaEntregaService - Iniciar Automaticamente (RN19/RN20/RN36/RN37.B)', function () {

    function storeDTOInicioAutomatico(bool $iniciarAutomaticamente, string $dataInicio): PlanoEntregaEntregaStoreDTO
    {
        return new PlanoEntregaEntregaStoreDTO(
            planoEntregaId: 'plano-1',
            descricaoEntrega: 'Entrega',
            descricao: 'Descrição',
            dataInicio: $dataInicio,
            dataFim: '2099-12-31',
            iniciarAutomaticamente: $iniciarAutomaticamente,
            tipoMeta: \App\Enums\TipoMeta::QUANTIDADE,
            metaValor: 10.0,
            progressoInicio: 0.0,
            descricaoMeta: 'Meta',
            repeticaoAtiva: false,
            repeticaoValor: null,
            repeticaoUnidade: null,
            demandanteId: 'unidade-1',
            destinatario: 'Diretoria',
        );
    }

    function updateDTOInicioAutomatico(bool $iniciarAutomaticamente, string $dataInicio): PlanoEntregaEntregaUpdateDTO
    {
        return new PlanoEntregaEntregaUpdateDTO(
            planoEntregaId: 'plano-1',
            entregaId: 'entrega-1',
            descricaoEntrega: 'Entrega',
            descricao: 'Descrição',
            dataInicio: $dataInicio,
            dataFim: '2099-12-31',
            iniciarAutomaticamente: $iniciarAutomaticamente,
            tipoMeta: \App\Enums\TipoMeta::QUANTIDADE,
            metaValor: 10.0,
            progressoInicio: 0.0,
            descricaoMeta: 'Meta',
            repeticaoAtiva: false,
            repeticaoValor: null,
            repeticaoUnidade: null,
            demandanteId: 'unidade-1',
            destinatario: 'Diretoria',
        );
    }

    test('RN20 - store com toggle habilitado e data prevista passada inicia a entrega imediatamente', function () {
        Auth::shouldReceive('id')->andReturn('usuario-1');
        $plano = Mockery::mock(\App\Models\PlanoEntrega::class)->makePartial();
        $plano->status = 'ATIVO';
        $this->authorizationValidator->shouldReceive('validar')->once()->andReturn($plano);
        $this->authorizationValidator->shouldReceive('autorizarCicloVida')->once();
        $this->storeValidator->shouldReceive('validar')->once();

        $entrega = Mockery::mock(PlanoEntregaEntrega::class)->makePartial();
        $entrega->iniciar_automaticamente = true;
        $entrega->situacao = \App\Enums\EntregaSituacao::INCLUIDA;
        $entrega->data_inicio = now()->subDay()->format('Y-m-d');
        $this->entregaRepository->shouldReceive('create')->once()->andReturn($entrega);

        // Inclusão + início (EM_ANDAMENTO) devem ser registrados.
        $this->statusService->shouldReceive('atualizaStatus')->once()->with($entrega, 'INCLUIDO', 'Entrega incluída.');
        $this->statusService->shouldReceive('atualizaStatus')->once()->with($entrega, 'EM_ANDAMENTO', 'Entrega iniciada.');

        $this->service->store(storeDTOInicioAutomatico(true, now()->subDay()->format('Y-m-d')));
    });

    test('RN37 - store com toggle habilitado e data prevista futura NÃO inicia imediatamente', function () {
        Auth::shouldReceive('id')->andReturn('usuario-1');
        $plano = Mockery::mock(\App\Models\PlanoEntrega::class)->makePartial();
        $plano->status = 'ATIVO';
        $this->authorizationValidator->shouldReceive('validar')->once()->andReturn($plano);
        $this->authorizationValidator->shouldReceive('autorizarCicloVida')->once();
        $this->storeValidator->shouldReceive('validar')->once();

        $entrega = Mockery::mock(PlanoEntregaEntrega::class)->makePartial();
        $entrega->iniciar_automaticamente = true;
        $entrega->situacao = \App\Enums\EntregaSituacao::INCLUIDA;
        $entrega->data_inicio = now()->addDays(5)->format('Y-m-d');
        $this->entregaRepository->shouldReceive('create')->once()->andReturn($entrega);

        $this->statusService->shouldReceive('atualizaStatus')->once()->with($entrega, 'INCLUIDO', 'Entrega incluída.');
        $this->statusService->shouldNotReceive('atualizaStatus')->with($entrega, 'EM_ANDAMENTO', Mockery::any());

        $this->service->store(storeDTOInicioAutomatico(true, now()->addDays(5)->format('Y-m-d')));
    });

    test('store com toggle desabilitado NÃO inicia, mesmo com data passada', function () {
        Auth::shouldReceive('id')->andReturn('usuario-1');
        $plano = Mockery::mock(\App\Models\PlanoEntrega::class)->makePartial();
        $plano->status = 'ATIVO';
        $this->authorizationValidator->shouldReceive('validar')->once()->andReturn($plano);
        $this->authorizationValidator->shouldReceive('autorizarCicloVida')->once();
        $this->storeValidator->shouldReceive('validar')->once();

        $entrega = Mockery::mock(PlanoEntregaEntrega::class)->makePartial();
        $entrega->iniciar_automaticamente = false;
        $entrega->situacao = \App\Enums\EntregaSituacao::INCLUIDA;
        $entrega->data_inicio = now()->subDay()->format('Y-m-d');
        $this->entregaRepository->shouldReceive('create')->once()->andReturn($entrega);

        $this->statusService->shouldReceive('atualizaStatus')->once()->with($entrega, 'INCLUIDO', 'Entrega incluída.');
        $this->statusService->shouldNotReceive('atualizaStatus')->with($entrega, 'EM_ANDAMENTO', Mockery::any());

        $this->service->store(storeDTOInicioAutomatico(false, now()->subDay()->format('Y-m-d')));
    });

    test('store com toggle habilitado e plano fora de execução NÃO inicia', function () {
        Auth::shouldReceive('id')->andReturn('usuario-1');
        $plano = Mockery::mock(\App\Models\PlanoEntrega::class)->makePartial();
        $plano->status = 'INCLUIDO';
        $this->authorizationValidator->shouldReceive('validar')->once()->andReturn($plano);
        $this->authorizationValidator->shouldReceive('autorizarCicloVida')->once();
        $this->storeValidator->shouldReceive('validar')->once();

        $entrega = Mockery::mock(PlanoEntregaEntrega::class)->makePartial();
        $entrega->iniciar_automaticamente = true;
        $entrega->situacao = \App\Enums\EntregaSituacao::INCLUIDA;
        $entrega->data_inicio = now()->subDay()->format('Y-m-d');
        $this->entregaRepository->shouldReceive('create')->once()->andReturn($entrega);

        $this->statusService->shouldReceive('atualizaStatus')->once()->with($entrega, 'INCLUIDO', 'Entrega incluída.');
        $this->statusService->shouldNotReceive('atualizaStatus')->with($entrega, 'EM_ANDAMENTO', Mockery::any());

        $this->service->store(storeDTOInicioAutomatico(true, now()->subDay()->format('Y-m-d')));
    });

    test('RN36 - update habilitando toggle com data passada inicia entrega ainda Incluída', function () {
        Auth::shouldReceive('id')->andReturn('usuario-1');
        $plano = Mockery::mock(\App\Models\PlanoEntrega::class)->makePartial();
        $plano->status = 'ATIVO';
        $this->authorizationValidator->shouldReceive('validar')->once()->andReturn($plano);
        $this->authorizationValidator->shouldReceive('autorizarCicloVida')->once();

        $entrega = Mockery::mock(PlanoEntregaEntrega::class)->makePartial();
        $entrega->id = 'entrega-1';
        $entrega->unidade_id = 'unidade-1';
        $entrega->ponto_focal_id = null;
        $entrega->meta = ['quantitativo' => 10];
        $entrega->progresso_inicio = ['quantitativo' => 0];
        $entrega->descricao_meta = 'Meta';
        $this->entregaRepository->shouldReceive('findByIdAndPlano')->once()->andReturn($entrega);
        $this->updateValidator->shouldReceive('validar')->once();

        $atualizada = Mockery::mock(PlanoEntregaEntrega::class)->makePartial();
        $atualizada->iniciar_automaticamente = true;
        $atualizada->situacao = \App\Enums\EntregaSituacao::INCLUIDA;
        $atualizada->data_inicio = now()->subDay()->format('Y-m-d');
        $this->entregaRepository->shouldReceive('update')->once()->andReturn($atualizada);

        $this->statusService->shouldReceive('atualizaStatus')->once()->with($atualizada, 'EM_ANDAMENTO', 'Entrega iniciada.');

        $this->service->update(updateDTOInicioAutomatico(true, now()->subDay()->format('Y-m-d')));
    });

    test('RN37.B - update NÃO altera a situação de entrega já iniciada', function () {
        Auth::shouldReceive('id')->andReturn('usuario-1');
        $plano = Mockery::mock(\App\Models\PlanoEntrega::class)->makePartial();
        $plano->status = 'ATIVO';
        $this->authorizationValidator->shouldReceive('validar')->once()->andReturn($plano);
        $this->authorizationValidator->shouldReceive('autorizarCicloVida')->once();

        $entrega = Mockery::mock(PlanoEntregaEntrega::class)->makePartial();
        $entrega->id = 'entrega-1';
        $entrega->unidade_id = 'unidade-1';
        $entrega->ponto_focal_id = null;
        $entrega->meta = ['quantitativo' => 10];
        $entrega->progresso_inicio = ['quantitativo' => 0];
        $entrega->descricao_meta = 'Meta';
        $this->entregaRepository->shouldReceive('findByIdAndPlano')->once()->andReturn($entrega);
        $this->updateValidator->shouldReceive('validar')->once();

        $atualizada = Mockery::mock(PlanoEntregaEntrega::class)->makePartial();
        $atualizada->iniciar_automaticamente = true;
        $atualizada->situacao = \App\Enums\EntregaSituacao::EM_ANDAMENTO;
        $atualizada->data_inicio = now()->subDay()->format('Y-m-d');
        $this->entregaRepository->shouldReceive('update')->once()->andReturn($atualizada);

        $this->statusService->shouldNotReceive('atualizaStatus')->with($atualizada, 'EM_ANDAMENTO', Mockery::any());

        $this->service->update(updateDTOInicioAutomatico(true, now()->subDay()->format('Y-m-d')));
    });
});
