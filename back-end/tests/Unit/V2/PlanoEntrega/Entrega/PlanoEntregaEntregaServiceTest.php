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

    $this->service = new PlanoEntregaEntregaService(
        $this->authorizationValidator,
        $this->storeValidator,
        $this->updateValidator,
        $this->entregaRepository,
        $this->catalogoRepository,
    );

    DB::shouldReceive('transaction')->andReturnUsing(fn (callable $cb) => $cb())->byDefault();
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
        metaValor: $data['meta_valor'],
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
        descricaoEntrega: 'Relatório revisado',
        descricao: 'Nova descrição',
        dataInicio: '2026-01-01',
        dataFim: '2026-06-30',
        iniciarAutomaticamente: false,
        metaValor: 30.0,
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
        $this->authorizationValidator->shouldReceive('validar')->once()->with('plano-1', 'usuario-1');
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

        expect($this->service->store(storeDTO(), 'usuario-1'))->toBe($entrega);
    });

    test('cria entrega de catálogo padrão quando não existe uma do tipo QUANTIDADE', function () {
        $this->authorizationValidator->shouldReceive('validar')->once();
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

        expect($this->service->store(storeDTO(), 'usuario-1'))->toBe($entrega);
    });
});

describe('PlanoEntregaEntregaService::update', function () {

    test('autoriza, busca por id+plano, valida e atualiza a entrega', function () {
        $this->authorizationValidator->shouldReceive('validar')->once()->with('plano-1', 'usuario-1');

        $entrega = Mockery::mock(PlanoEntregaEntrega::class)->makePartial();
        $entrega->id = 'entrega-1';

        $this->entregaRepository->shouldReceive('findByIdAndPlano')
            ->once()->with('entrega-1', 'plano-1')->andReturn($entrega);

        $this->updateValidator->shouldReceive('validar')->once()->with(Mockery::type(PlanoEntregaEntregaUpdateDTO::class), $entrega);

        $atualizada = Mockery::mock(PlanoEntregaEntrega::class);

        $this->entregaRepository->shouldReceive('update')
            ->once()->with('entrega-1', Mockery::type('array'))->andReturn($atualizada);

        expect($this->service->update('plano-1', 'entrega-1', updateDTO(), 'usuario-1'))->toBe($atualizada);
    });

    test('lança NotFoundException quando a entrega não pertence ao plano', function () {
        $this->authorizationValidator->shouldReceive('validar')->once();

        $this->entregaRepository->shouldReceive('findByIdAndPlano')
            ->once()->with('entrega-x', 'plano-1')->andReturn(null);

        $this->updateValidator->shouldNotReceive('validar');
        $this->entregaRepository->shouldNotReceive('update');

        $this->service->update('plano-1', 'entrega-x', updateDTO(), 'usuario-1');
    })->throws(NotFoundException::class, 'Entrega não encontrada.');
});
