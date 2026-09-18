<?php

use App\Exceptions\ValidateException;
use App\Models\PlanoEntrega;
use App\Repository\PlanoEntregaRepository;
use App\V2\PlanoEntrega\DTOs\PlanoEntregaUpdateDTO;
use App\V2\PlanoEntrega\Validators\PlanoEntregaUpdateValidator;
use Tests\TestCase;

uses(TestCase::class);

afterEach(function () {
    Mockery::close();
});

function updateDTO(array $overrides = []): PlanoEntregaUpdateDTO
{
    return PlanoEntregaUpdateDTO::fromArray(array_merge([
        'nome' => 'Plano',
        'data_inicio' => '2026-01-01',
        'data_fim' => '2026-06-30',
    ], $overrides), 'pe-1');
}

function planoStatus(string $status): PlanoEntrega
{
    $plano = Mockery::mock(PlanoEntrega::class)->makePartial();
    $plano->status = $status;

    return $plano;
}

describe('PlanoEntregaUpdateValidator', function () {

    test('passa quando Em Execução, vigência válida e entregas dentro do período', function () {
        $repo = Mockery::mock(PlanoEntregaRepository::class);
        $repo->shouldReceive('existeEntregaForaDoPeriodo')->once()->with('pe-1', '2026-01-01', '2026-06-30')->andReturn(false);

        $validator = new PlanoEntregaUpdateValidator($repo);

        $validator->validar(updateDTO(), planoStatus('ATIVO'));
        expect(true)->toBeTrue();
    });

    test('rejeita edição quando status não é Rascunho nem Em Execução (RN16)', function () {
        $repo = Mockery::mock(PlanoEntregaRepository::class);
        $repo->shouldNotReceive('existeEntregaForaDoPeriodo');

        $validator = new PlanoEntregaUpdateValidator($repo);

        expect(fn () => $validator->validar(updateDTO(), planoStatus('AVALIADO')))
            ->toThrow(ValidateException::class);
    });

    test('rejeita quando início não é anterior ao fim (RN07)', function () {
        $repo = Mockery::mock(PlanoEntregaRepository::class);
        $validator = new PlanoEntregaUpdateValidator($repo);

        expect(fn () => $validator->validar(
            updateDTO(['data_inicio' => '2026-06-30', 'data_fim' => '2026-06-30']),
            planoStatus('INCLUIDO'),
        ))->toThrow(ValidateException::class);
    });

    test('rejeita quando vigência excede 366 dias (RN07)', function () {
        $repo = Mockery::mock(PlanoEntregaRepository::class);
        $validator = new PlanoEntregaUpdateValidator($repo);

        expect(fn () => $validator->validar(
            updateDTO(['data_inicio' => '2026-01-01', 'data_fim' => '2027-06-30']),
            planoStatus('INCLUIDO'),
        ))->toThrow(ValidateException::class);
    });

    test('rejeita quando há entrega fora do novo período (RN22)', function () {
        $repo = Mockery::mock(PlanoEntregaRepository::class);
        $repo->shouldReceive('existeEntregaForaDoPeriodo')->once()->andReturn(true);

        $validator = new PlanoEntregaUpdateValidator($repo);

        expect(fn () => $validator->validar(updateDTO(), planoStatus('ATIVO')))
            ->toThrow(ValidateException::class, 'As datas das Entregas devem estar compreendidas na vigência do Plano de Entregas.');
    });
});
