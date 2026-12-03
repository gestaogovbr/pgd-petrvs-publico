<?php

namespace Tests\Unit\V2\PlanoEntrega\Contribuicao;

use App\Exceptions\ValidateException;
use App\Models\PlanoEntrega;
use App\Repository\PlanoEntregaContribuicaoRepository;
use App\Repository\PlanoEntregaRepository;
use App\V2\PlanoEntrega\Contribuicao\DTOs\ContribuicaoStoreDTO;
use App\V2\PlanoEntrega\Contribuicao\Validators\PlanoEntregaContribuicaoStoreValidator;
use Mockery;
use Tests\TestCase;

uses(TestCase::class);

afterEach(function () {
    Mockery::close();
});

function planoFake(string $unidadeId = 'unidade-1'): PlanoEntrega
{
    $plano = Mockery::mock(PlanoEntrega::class)->makePartial();
    $plano->unidade_id = $unidadeId;
    return $plano;
}

function storeDtoContribuicao(array $celulas): ContribuicaoStoreDTO
{
    return ContribuicaoStoreDTO::fromArray(['contribuicoes' => $celulas], 'plano-1');
}

function criarContribuicaoStoreValidator(
    array $entregas = [['id' => 'e1'], ['id' => 'e2']],
    array $participantes = [['id' => 'u1', 'nome' => 'Ana'], ['id' => 'u2', 'nome' => 'Bia']],
): PlanoEntregaContribuicaoStoreValidator {
    $planoRepo = Mockery::mock(PlanoEntregaRepository::class);
    $planoRepo->shouldReceive('resumoEntregasPorPlano')->andReturn($entregas)->byDefault();

    $contribuicaoRepo = Mockery::mock(PlanoEntregaContribuicaoRepository::class);
    $contribuicaoRepo->shouldReceive('participantesDaUnidade')->andReturn($participantes)->byDefault();

    return new PlanoEntregaContribuicaoStoreValidator($planoRepo, $contribuicaoRepo);
}

test('não valida escopo quando não há células persistíveis', function () {
    $planoRepo = Mockery::mock(PlanoEntregaRepository::class);
    $planoRepo->shouldNotReceive('resumoEntregasPorPlano');
    $contribuicaoRepo = Mockery::mock(PlanoEntregaContribuicaoRepository::class);
    $contribuicaoRepo->shouldNotReceive('participantesDaUnidade');

    $validator = new PlanoEntregaContribuicaoStoreValidator($planoRepo, $contribuicaoRepo);
    $dto = storeDtoContribuicao([
        ['plano_entrega_entrega_id' => 'e1', 'usuario_id' => 'u1', 'percentual' => 0],
    ]);

    $validator->validar($dto, planoFake());

    // Early return: nenhuma consulta ao banco foi feita (shouldNotReceive acima).
    expect(true)->toBeTrue();
});

test('aceita células dentro do escopo de entregas e participantes', function () {
    $validator = criarContribuicaoStoreValidator();
    $dto = storeDtoContribuicao([
        ['plano_entrega_entrega_id' => 'e1', 'usuario_id' => 'u1', 'percentual' => 40],
        ['plano_entrega_entrega_id' => 'e2', 'usuario_id' => 'u2', 'percentual' => 60],
    ]);

    $validator->validar($dto, planoFake());

    expect(true)->toBeTrue();
});

test('rejeita célula com entrega fora do plano', function () {
    $validator = criarContribuicaoStoreValidator();
    $dto = storeDtoContribuicao([
        ['plano_entrega_entrega_id' => 'entrega-orfa', 'usuario_id' => 'u1', 'percentual' => 40],
    ]);

    expect(fn () => $validator->validar($dto, planoFake()))
        ->toThrow(ValidateException::class);
});

test('rejeita célula com participante fora da unidade', function () {
    $validator = criarContribuicaoStoreValidator();
    $dto = storeDtoContribuicao([
        ['plano_entrega_entrega_id' => 'e1', 'usuario_id' => 'usuario-externo', 'percentual' => 40],
    ]);

    expect(fn () => $validator->validar($dto, planoFake()))
        ->toThrow(ValidateException::class);
});

test('rejeita células duplicadas para a mesma entrega e participante', function () {
    $validator = criarContribuicaoStoreValidator();
    $dto = storeDtoContribuicao([
        ['plano_entrega_entrega_id' => 'e1', 'usuario_id' => 'u1', 'percentual' => 40],
        ['plano_entrega_entrega_id' => 'e1', 'usuario_id' => 'u1', 'percentual' => 10],
    ]);

    expect(fn () => $validator->validar($dto, planoFake()))
        ->toThrow(ValidateException::class);
});
