<?php

namespace Tests\Unit\V2\PlanoEntrega\Contribuicao;

use App\Exceptions\ForbiddenException;
use App\Exceptions\ValidateException;
use App\Models\PlanoEntrega;
use App\Repository\PlanoEntregaContribuicaoRepository;
use App\Repository\PlanoEntregaRepository;
use App\V2\PlanoEntrega\Contribuicao\DTOs\ContribuicaoEscopoDTO;
use App\V2\PlanoEntrega\Contribuicao\DTOs\ContribuicaoStoreDTO;
use App\V2\PlanoEntrega\Contribuicao\Enums\ContribuicaoEscopoEnum;
use App\V2\PlanoEntrega\Contribuicao\PlanoEntregaContribuicaoService;
use App\V2\PlanoEntrega\Contribuicao\Validators\PlanoEntregaContribuicaoAuthorizationValidator;
use App\V2\PlanoEntrega\Contribuicao\Validators\PlanoEntregaContribuicaoStoreValidator;
use Illuminate\Support\Facades\Auth;
use Mockery;
use Tests\TestCase;

uses(TestCase::class);

function escopo(PlanoEntrega $plano, ContribuicaoEscopoEnum $valor): ContribuicaoEscopoDTO
{
    return ContribuicaoEscopoDTO::montar($plano, $valor);
}

beforeEach(function () {
    Auth::shouldReceive('id')->andReturn('usuario-logado')->byDefault();

    $this->gestaoValidator = Mockery::mock(PlanoEntregaContribuicaoAuthorizationValidator::class);
    $this->storeValidator = Mockery::mock(PlanoEntregaContribuicaoStoreValidator::class);
    $this->planoRepo = Mockery::mock(PlanoEntregaRepository::class);
    $this->contribuicaoRepo = Mockery::mock(PlanoEntregaContribuicaoRepository::class);

    $this->service = new PlanoEntregaContribuicaoService(
        $this->gestaoValidator,
        $this->storeValidator,
        $this->planoRepo,
        $this->contribuicaoRepo,
    );

    $this->plano = Mockery::mock(PlanoEntrega::class)->makePartial();
    $this->plano->unidade_id = 'unidade-1';
    $this->plano->status = 'INCLUIDO';
});

afterEach(function () {
    Mockery::close();
});

test('matriz com escopo COMPLETO (chefia) devolve a matriz completa', function () {
    $this->gestaoValidator->shouldReceive('autorizarGestao')->once()
        ->andReturn(escopo($this->plano, ContribuicaoEscopoEnum::COMPLETO));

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
    expect($matriz['escopo'])->toBe('COMPLETO');
});

test('matriz descarta contribuições órfãs (entrega ou participante inexistente)', function () {
    $this->gestaoValidator->shouldReceive('autorizarGestao')->andReturn(
        escopo($this->plano, ContribuicaoEscopoEnum::COMPLETO)
    );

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

test('matriz com escopo PROPRIA_COLUNA (participante) devolve só a própria coluna', function () {
    Auth::shouldReceive('id')->andReturn('u1');

    $this->gestaoValidator->shouldReceive('autorizarGestao')->once()
        ->andReturn(escopo($this->plano, ContribuicaoEscopoEnum::PROPRIA_COLUNA));

    $this->planoRepo->shouldReceive('resumoEntregasPorPlano')->once()->andReturn([
        ['id' => 'e1', 'descricao' => 'Entrega 1'],
        ['id' => 'e2', 'descricao' => 'Entrega 2'],
    ]);
    $this->contribuicaoRepo->shouldReceive('participantesDaUnidade')->once()->andReturn([
        ['id' => 'u1', 'nome' => 'Ana'],
        ['id' => 'u2', 'nome' => 'Bia'],
    ]);
    $this->contribuicaoRepo->shouldReceive('matrizPorPlano')->once()->andReturn([
        'e1' => ['u1' => 40.0, 'u2' => 60.0],
    ]);

    $matriz = $this->service->matriz('plano-1');

    expect($matriz['participantes'])->toHaveCount(1, 'Participante vê apenas a própria coluna.');
    expect($matriz['participantes'][0]['id'])->toBe('u1');
    // Mantém todas as entregas (linhas), mas sem valores alheios.
    expect($matriz['entregas'])->toHaveCount(2);
    foreach ($matriz['contribuicoes'] as $celula) {
        expect($celula['usuario_id'])->toBe('u1');
    }
    expect($matriz['escopo'])->toBe('PROPRIA_COLUNA');
});

test('salvar com escopo COMPLETO (chefia) valida e substitui integralmente', function () {
    $dto = ContribuicaoStoreDTO::fromArray([
        'contribuicoes' => [
            ['plano_entrega_entrega_id' => 'e1', 'usuario_id' => 'u1', 'percentual' => 40],
            ['plano_entrega_entrega_id' => 'e1', 'usuario_id' => 'u2', 'percentual' => 0],
        ],
    ], 'plano-1');

    $this->gestaoValidator->shouldReceive('autorizarGestao')->once()->with('plano-1', 'usuario-logado')
        ->andReturn(escopo($this->plano, ContribuicaoEscopoEnum::COMPLETO));
    $this->storeValidator->shouldReceive('validar')->once()->with($dto, $this->plano);
    $this->contribuicaoRepo->shouldReceive('substituirDoPlano')
        ->once()
        ->with('plano-1', [['plano_entrega_entrega_id' => 'e1', 'usuario_id' => 'u1', 'percentual' => 40.0]]);
    $this->contribuicaoRepo->shouldNotReceive('substituirDoPlanoParaUsuario');

    $this->service->salvar($dto);
});

test('salvar com escopo PROPRIA_COLUNA grava só a coluna do participante', function () {
    Auth::shouldReceive('id')->andReturn('u1');

    $dto = ContribuicaoStoreDTO::fromArray([
        'contribuicoes' => [
            ['plano_entrega_entrega_id' => 'e1', 'usuario_id' => 'u1', 'percentual' => 40],
        ],
    ], 'plano-1');

    $this->gestaoValidator->shouldReceive('autorizarGestao')->once()
        ->andReturn(escopo($this->plano, ContribuicaoEscopoEnum::PROPRIA_COLUNA));
    $this->storeValidator->shouldReceive('validar')->once()->with($dto, $this->plano);
    $this->contribuicaoRepo->shouldNotReceive('substituirDoPlano');
    $this->contribuicaoRepo->shouldReceive('substituirDoPlanoParaUsuario')
        ->once()
        ->with('plano-1', 'u1', [['plano_entrega_entrega_id' => 'e1', 'usuario_id' => 'u1', 'percentual' => 40.0]]);

    $this->service->salvar($dto);
});

test('participante tentando gravar coluna alheia recebe erro', function () {
    $dto = ContribuicaoStoreDTO::fromArray([
        'contribuicoes' => [
            ['plano_entrega_entrega_id' => 'e1', 'usuario_id' => 'u2', 'percentual' => 40],
        ],
    ], 'plano-1');

    $this->gestaoValidator->shouldReceive('autorizarGestao')
        ->andReturn(escopo($this->plano, ContribuicaoEscopoEnum::PROPRIA_COLUNA));
    $this->storeValidator->shouldReceive('validar')->with($dto, $this->plano);

    $this->service->salvar($dto);
})->throws(ForbiddenException::class);

test('salvar rejeita PE em status não editável (RN25)', function () {
    $this->plano->status = 'HOMOLOGANDO';

    $dto = ContribuicaoStoreDTO::fromArray([
        'contribuicoes' => [
            ['plano_entrega_entrega_id' => 'e1', 'usuario_id' => 'u1', 'percentual' => 40],
        ],
    ], 'plano-1');

    $this->gestaoValidator->shouldReceive('autorizarGestao')
        ->andReturn(escopo($this->plano, ContribuicaoEscopoEnum::COMPLETO));

    $this->service->salvar($dto);
})->throws(ValidateException::class);

test('salvar aceita PE em ATIVO (RN25)', function () {
    $this->plano->status = 'ATIVO';

    $dto = ContribuicaoStoreDTO::fromArray([
        'contribuicoes' => [],
    ], 'plano-1');

    $this->gestaoValidator->shouldReceive('autorizarGestao')
        ->andReturn(escopo($this->plano, ContribuicaoEscopoEnum::COMPLETO));
    $this->storeValidator->shouldReceive('validar')->with($dto, $this->plano);
    $this->contribuicaoRepo->shouldReceive('substituirDoPlano')->once()->with('plano-1', []);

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
