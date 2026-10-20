<?php

namespace Tests\Unit\V2\PlanoEntrega\Contribuicao;

use App\Models\PlanoEntrega;
use App\Repository\PlanoEntregaContribuicaoRepository;
use App\Repository\PlanoEntregaRepository;
use App\V2\PlanoEntrega\Contribuicao\DTOs\ContribuicaoStoreDTO;
use App\V2\PlanoEntrega\Contribuicao\PlanoEntregaContribuicaoService;
use App\V2\PlanoEntrega\Contribuicao\Validators\PlanoEntregaContribuicaoAuthorizationValidator;
use App\V2\PlanoEntrega\Contribuicao\Validators\PlanoEntregaContribuicaoStoreValidator;
use App\V2\PlanoEntrega\Validators\PlanoEntregaAuthorizationValidator;
use Illuminate\Support\Facades\Auth;
use Mockery;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function () {
    Auth::shouldReceive('id')->andReturn('usuario-logado')->byDefault();

    $this->leituraValidator = Mockery::mock(PlanoEntregaAuthorizationValidator::class);
    $this->gestaoValidator = Mockery::mock(PlanoEntregaContribuicaoAuthorizationValidator::class);
    $this->storeValidator = Mockery::mock(PlanoEntregaContribuicaoStoreValidator::class);
    $this->planoRepo = Mockery::mock(PlanoEntregaRepository::class);
    $this->contribuicaoRepo = Mockery::mock(PlanoEntregaContribuicaoRepository::class);

    $this->service = new PlanoEntregaContribuicaoService(
        $this->leituraValidator,
        $this->gestaoValidator,
        $this->storeValidator,
        $this->planoRepo,
        $this->contribuicaoRepo,
    );
});

afterEach(function () {
    Mockery::close();
});

test('matriz monta linhas/colunas e preenche apenas células válidas', function () {
    $plano = Mockery::mock(PlanoEntrega::class)->makePartial();
    $plano->unidade_id = 'unidade-1';
    $this->leituraValidator->shouldReceive('autorizarLeitura')->once()->andReturn($plano);

    $this->planoRepo->shouldReceive('resumoEntregasPorPlano')->once()->andReturn([
        ['id' => 'e1', 'descricao' => 'Entrega 1'],
        ['id' => 'e2', 'descricao' => 'Entrega 2'],
    ]);
    $this->contribuicaoRepo->shouldReceive('participantesDaUnidade')->once()->andReturn([
        ['id' => 'u1', 'nome' => 'Ana'],
        ['id' => 'u2', 'nome' => 'Bia'],
    ]);
    $this->contribuicaoRepo->shouldReceive('matrizPorPlano')->once()->andReturn([
        'e1' => ['u1' => 40.0],
        'e2' => ['u2' => 60.0],
    ]);

    $matriz = $this->service->matriz('plano-1');

    expect($matriz['entregas'])->toHaveCount(2);
    expect($matriz['participantes'])->toHaveCount(2);
    expect($matriz['contribuicoes'])->toHaveCount(2);
    expect($matriz['contribuicoes'])->toContain([
        'plano_entrega_entrega_id' => 'e1',
        'usuario_id' => 'u1',
        'percentual' => 40.0,
    ]);
});

test('matriz descarta contribuições órfãs (entrega ou participante inexistente)', function () {
    $plano = Mockery::mock(PlanoEntrega::class)->makePartial();
    $plano->unidade_id = 'unidade-1';
    $this->leituraValidator->shouldReceive('autorizarLeitura')->andReturn($plano);

    $this->planoRepo->shouldReceive('resumoEntregasPorPlano')->andReturn([
        ['id' => 'e1', 'descricao' => 'Entrega 1'],
    ]);
    $this->contribuicaoRepo->shouldReceive('participantesDaUnidade')->andReturn([
        ['id' => 'u1', 'nome' => 'Ana'],
    ]);
    // Salvas: uma válida + órfãs (entrega e2 removida; usuário u9 saiu da unidade).
    $this->contribuicaoRepo->shouldReceive('matrizPorPlano')->andReturn([
        'e1' => ['u1' => 25.0, 'u9' => 10.0],
        'e2' => ['u1' => 70.0],
    ]);

    $matriz = $this->service->matriz('plano-1');

    expect($matriz['contribuicoes'])->toHaveCount(1);
    expect($matriz['contribuicoes'][0])->toBe([
        'plano_entrega_entrega_id' => 'e1',
        'usuario_id' => 'u1',
        'percentual' => 25.0,
    ]);
});

test('salvar autoriza gestão, valida e substitui integralmente', function () {
    $plano = Mockery::mock(PlanoEntrega::class)->makePartial();
    $plano->unidade_id = 'unidade-1';

    $dto = ContribuicaoStoreDTO::fromArray([
        'contribuicoes' => [
            ['plano_entrega_entrega_id' => 'e1', 'usuario_id' => 'u1', 'percentual' => 40],
            ['plano_entrega_entrega_id' => 'e1', 'usuario_id' => 'u2', 'percentual' => 0],
        ],
    ], 'plano-1');

    $this->gestaoValidator->shouldReceive('autorizarGestao')->once()->with('plano-1', 'usuario-logado')->andReturn($plano);
    $this->storeValidator->shouldReceive('validar')->once()->with($dto, $plano);
    $this->contribuicaoRepo->shouldReceive('substituirDoPlano')
        ->once()
        ->with('plano-1', [['plano_entrega_entrega_id' => 'e1', 'usuario_id' => 'u1', 'percentual' => 40.0]]);

    $this->service->salvar($dto);
});

test('disponiveisParaParticipante delega ao repository com a vigência do PT', function () {
    $this->contribuicaoRepo->shouldReceive('disponiveisParaParticipante')
        ->once()
        ->with('usuario-1', 'unidade-1', '2024-01-01', '2024-12-31')
        ->andReturn([
            ['plano_entrega_entrega_id' => 'e1', 'descricao' => 'Entrega 1', 'percentual' => 50.0],
        ]);

    $result = $this->service->disponiveisParaParticipante('usuario-1', 'unidade-1', '2024-01-01', '2024-12-31');

    expect($result)->toHaveCount(1);
    expect($result[0]['percentual'])->toBe(50.0);
});
