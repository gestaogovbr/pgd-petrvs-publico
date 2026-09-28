<?php

use App\Models\PlanoEntregaEntrega;
use App\Repository\PlanoEntregaEntrega\Contracts\PlanoEntregaEntregaReadRepositoryContract;
use App\Repository\PlanoEntregaEntrega\Contracts\PlanoEntregaEntregaWriteRepositoryContract;
use App\Repository\PlanoEntregaEntregaRepository;
use Tests\TestCase;

uses(TestCase::class);

afterEach(function () {
    Mockery::close();
});

describe('PlanoEntregaEntregaRepository', function () {
    test('delega busca da entrega por id', function () {
        $entrega = Mockery::mock(PlanoEntregaEntrega::class);

        $readRepository = Mockery::mock(PlanoEntregaEntregaReadRepositoryContract::class);
        $readRepository->shouldReceive('findById')->once()->with('entrega-uuid-123')->andReturn($entrega);

        $writeRepository = Mockery::mock(PlanoEntregaEntregaWriteRepositoryContract::class);

        $repository = new PlanoEntregaEntregaRepository($readRepository, $writeRepository);

        expect($repository->findById('entrega-uuid-123'))->toBe($entrega);
    });

    test('delega busca por id e plano', function () {
        $entrega = Mockery::mock(PlanoEntregaEntrega::class);

        $readRepository = Mockery::mock(PlanoEntregaEntregaReadRepositoryContract::class);
        $readRepository->shouldReceive('findByIdAndPlano')
            ->once()
            ->with('entrega-uuid-123', 'plano-uuid-1')
            ->andReturn($entrega);

        $writeRepository = Mockery::mock(PlanoEntregaEntregaWriteRepositoryContract::class);

        $repository = new PlanoEntregaEntregaRepository($readRepository, $writeRepository);

        expect($repository->findByIdAndPlano('entrega-uuid-123', 'plano-uuid-1'))->toBe($entrega);
    });

    test('delega criação ao write repository', function () {
        $entrega = Mockery::mock(PlanoEntregaEntrega::class);
        $atributos = ['descricao' => 'Nova entrega', 'plano_entrega_id' => 'plano-uuid-1'];

        $writeRepository = Mockery::mock(PlanoEntregaEntregaWriteRepositoryContract::class);
        $writeRepository->shouldReceive('create')->once()->with($atributos)->andReturn($entrega);

        $readRepository = Mockery::mock(PlanoEntregaEntregaReadRepositoryContract::class);

        $repository = new PlanoEntregaEntregaRepository($readRepository, $writeRepository);

        expect($repository->create($atributos))->toBe($entrega);
    });

    test('delega atualização ao write repository', function () {
        $entrega = Mockery::mock(PlanoEntregaEntrega::class);
        $atributos = ['descricao' => 'Editada'];

        $writeRepository = Mockery::mock(PlanoEntregaEntregaWriteRepositoryContract::class);
        $writeRepository->shouldReceive('update')->once()->with('entrega-uuid-123', $atributos)->andReturn($entrega);

        $readRepository = Mockery::mock(PlanoEntregaEntregaReadRepositoryContract::class);

        $repository = new PlanoEntregaEntregaRepository($readRepository, $writeRepository);

        expect($repository->update('entrega-uuid-123', $atributos))->toBe($entrega);
    });

    test('update retorna null quando a entrega não existe', function () {
        $writeRepository = Mockery::mock(PlanoEntregaEntregaWriteRepositoryContract::class);
        $writeRepository->shouldReceive('update')->once()->with('inexistente', [])->andReturn(null);

        $readRepository = Mockery::mock(PlanoEntregaEntregaReadRepositoryContract::class);

        $repository = new PlanoEntregaEntregaRepository($readRepository, $writeRepository);

        expect($repository->update('inexistente', []))->toBeNull();
    });

    test('delega busca por id com relações', function () {
        $entrega = Mockery::mock(PlanoEntregaEntrega::class);

        $readRepository = Mockery::mock(PlanoEntregaEntregaReadRepositoryContract::class);
        $readRepository->shouldReceive('findByIdComRelacoes')
            ->once()->with('entrega-1', 'plano-1')->andReturn($entrega);

        $writeRepository = Mockery::mock(PlanoEntregaEntregaWriteRepositoryContract::class);

        $repository = new PlanoEntregaEntregaRepository($readRepository, $writeRepository);

        expect($repository->findByIdComRelacoes('entrega-1', 'plano-1'))->toBe($entrega);
    });

    test('delega resumo escalar da entrega', function () {
        $resumo = new \App\V2\PlanoEntrega\Entrega\DTOs\ResumoEntregaDTO(
            esforcoPlanejado: 12.0,
            esforcoRealizado: 4.0,
            vinculoPlanejamento: true,
            vinculoCadeiaValor: false,
        );

        $readRepository = Mockery::mock(PlanoEntregaEntregaReadRepositoryContract::class);
        $readRepository->shouldReceive('resumoEscalarEntrega')->once()->with('entrega-1')->andReturn($resumo);

        $writeRepository = Mockery::mock(PlanoEntregaEntregaWriteRepositoryContract::class);

        $repository = new PlanoEntregaEntregaRepository($readRepository, $writeRepository);

        expect($repository->resumoEscalarEntrega('entrega-1'))->toBe($resumo);
    });

    test('delega busca de participantes da entrega', function () {
        $participantes = [['usuario_id' => 'u-1', 'nome' => 'Ana', 'plano_trabalho_id' => 'pt-1', 'plano_trabalho_numero' => 1]];

        $readRepository = Mockery::mock(PlanoEntregaEntregaReadRepositoryContract::class);
        $readRepository->shouldReceive('participantesDaEntrega')->once()->with('entrega-1')->andReturn($participantes);

        $writeRepository = Mockery::mock(PlanoEntregaEntregaWriteRepositoryContract::class);

        $repository = new PlanoEntregaEntregaRepository($readRepository, $writeRepository);

        expect($repository->participantesDaEntrega('entrega-1'))->toBe($participantes);
    });

    test('delega busca de contribuições individuais', function () {
        $contribuicoes = [['participante' => 'Ana', 'plano_trabalho_id' => 'pt-1']];

        $readRepository = Mockery::mock(PlanoEntregaEntregaReadRepositoryContract::class);
        $readRepository->shouldReceive('contribuicoesIndividuais')->once()->with('entrega-1')->andReturn($contribuicoes);

        $writeRepository = Mockery::mock(PlanoEntregaEntregaWriteRepositoryContract::class);

        $repository = new PlanoEntregaEntregaRepository($readRepository, $writeRepository);

        expect($repository->contribuicoesIndividuais('entrega-1'))->toBe($contribuicoes);
    });

    test('delega listagem de elegíveis a ponto focal por unidade', function () {
        $elegiveis = ['items' => [['id' => 'u-1', 'nome' => 'Ana'], ['id' => 'u-2', 'nome' => 'Bruno']], 'total' => 2];
        $query = new \App\V2\PlanoEntrega\Entrega\DTOs\ElegiveisPontoFocalQueryDTO('plano-1', 'entrega-1', null, 1, 20);

        $readRepository = Mockery::mock(PlanoEntregaEntregaReadRepositoryContract::class);
        $readRepository->shouldReceive('usuariosElegiveisPontoFocal')->once()->with('unidade-1', $query)->andReturn($elegiveis);

        $writeRepository = Mockery::mock(PlanoEntregaEntregaWriteRepositoryContract::class);

        $repository = new PlanoEntregaEntregaRepository($readRepository, $writeRepository);

        expect($repository->usuariosElegiveisPontoFocal('unidade-1', $query))->toBe($elegiveis);
    });

    test('delega verificação de elegibilidade a ponto focal', function () {
        $readRepository = Mockery::mock(PlanoEntregaEntregaReadRepositoryContract::class);
        $readRepository->shouldReceive('isUsuarioElegivelPontoFocal')->once()->with('unidade-1', 'u-1')->andReturn(true);

        $writeRepository = Mockery::mock(PlanoEntregaEntregaWriteRepositoryContract::class);

        $repository = new PlanoEntregaEntregaRepository($readRepository, $writeRepository);

        expect($repository->isUsuarioElegivelPontoFocal('unidade-1', 'u-1'))->toBeTrue();
    });

    test('delega histórico da entrega', function () {
        $historico = [['codigo' => 'PAUSADA', 'justificativa' => 'x', 'data_hora' => '2026-09-01 10:00:00', 'responsavel' => 'Ana']];

        $readRepository = Mockery::mock(PlanoEntregaEntregaReadRepositoryContract::class);
        $readRepository->shouldReceive('historicoEntrega')->once()->with('entrega-1')->andReturn($historico);

        $writeRepository = Mockery::mock(PlanoEntregaEntregaWriteRepositoryContract::class);

        $repository = new PlanoEntregaEntregaRepository($readRepository, $writeRepository);

        expect($repository->historicoEntrega('entrega-1'))->toBe($historico);
    });

    test('delega entregas acompanhadas (leitura)', function () {
        $readRepository = Mockery::mock(PlanoEntregaEntregaReadRepositoryContract::class);
        $readRepository->shouldReceive('entregasAcompanhadas')->once()->with('user-1', 'plano-1')->andReturn(['entrega-1', 'entrega-2']);

        $writeRepository = Mockery::mock(PlanoEntregaEntregaWriteRepositoryContract::class);

        $repository = new PlanoEntregaEntregaRepository($readRepository, $writeRepository);

        expect($repository->entregasAcompanhadas('user-1', 'plano-1'))->toBe(['entrega-1', 'entrega-2']);
    });

    test('delega listagem de entregas acompanhadas do usuario', function () {
        $lista = [['id' => 'entrega-1', 'nome' => 'X', 'situacao' => 'EM_ANDAMENTO', 'plano_entrega_id' => 'pe-1', 'plano_numero' => 10, 'unidade_sigla' => 'UND', 'data_inicio' => null, 'data_fim' => null]];

        $readRepository = Mockery::mock(PlanoEntregaEntregaReadRepositoryContract::class);
        $readRepository->shouldReceive('listarEntregasAcompanhadas')->once()->with('user-1')->andReturn($lista);

        $writeRepository = Mockery::mock(PlanoEntregaEntregaWriteRepositoryContract::class);

        $repository = new PlanoEntregaEntregaRepository($readRepository, $writeRepository);

        expect($repository->listarEntregasAcompanhadas('user-1'))->toBe($lista);
    });

    test('delega toggle de acompanhamento especial (escrita)', function () {
        $readRepository = Mockery::mock(PlanoEntregaEntregaReadRepositoryContract::class);

        $writeRepository = Mockery::mock(PlanoEntregaEntregaWriteRepositoryContract::class);
        $writeRepository->shouldReceive('toggleAcompanhamentoEspecial')->once()->with('user-1', 'entrega-1')->andReturn(true);

        $repository = new PlanoEntregaEntregaRepository($readRepository, $writeRepository);

        expect($repository->toggleAcompanhamentoEspecial('user-1', 'entrega-1'))->toBeTrue();
    });
});
