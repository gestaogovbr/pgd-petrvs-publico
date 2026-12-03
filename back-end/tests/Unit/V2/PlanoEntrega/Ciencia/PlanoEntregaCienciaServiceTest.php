<?php

use App\Exceptions\ForbiddenException;
use App\Exceptions\NotFoundException;
use App\Models\PlanoEntregaCiencia;
use App\Repository\PlanoEntregaCienciaRepository;
use App\Repository\UnidadeRepository;
use App\V2\PlanoEntrega\Ciencia\PlanoEntregaCienciaService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function () {
    $this->cienciaRepo = Mockery::mock(PlanoEntregaCienciaRepository::class);
    $this->unidadeRepo = Mockery::mock(UnidadeRepository::class);

    $this->service = new PlanoEntregaCienciaService(
        $this->cienciaRepo,
        $this->unidadeRepo,
    );

    Auth::shouldReceive('id')->andReturn('chefe-1')->byDefault();
    DB::shouldReceive('transaction')->andReturnUsing(fn (callable $cb) => $cb())->byDefault();
});

afterEach(function () {
    Mockery::close();
});

function mockCienciaPendente(): PlanoEntregaCiencia
{
    $ciencia = Mockery::mock(PlanoEntregaCiencia::class)->makePartial();
    $ciencia->id = 'ciencia-1';
    $ciencia->plano_entrega_id = 'pe-1';
    $ciencia->unidade_id = 'unidade-superior-1';
    $ciencia->confirmado_at = null;

    return $ciencia;
}

describe('PlanoEntregaCienciaService::confirmar (RN30)', function () {

    test('registra a ciência quando o usuário é chefia da unidade superior', function () {
        $ciencia = mockCienciaPendente();

        $this->cienciaRepo->shouldReceive('findPendenteComRelacoes')->once()->with('ciencia-1')->andReturn($ciencia);
        $this->unidadeRepo->shouldReceive('isUsuarioChefiaDaUnidade')->once()
            ->with('unidade-superior-1', 'chefe-1')->andReturn(true);

        $this->cienciaRepo->shouldReceive('update')->once()
            ->with('ciencia-1', Mockery::on(fn ($a) =>
                $a['usuario_ciente_id'] === 'chefe-1'
                && !empty($a['confirmado_at'])
            ))
            ->andReturn($ciencia);

        $this->service->confirmar('ciencia-1');
    });

    test('lança NotFoundException quando a ciência pendente não existe', function () {
        $this->cienciaRepo->shouldReceive('findPendenteComRelacoes')->once()->with('ciencia-x')->andReturn(null);
        $this->cienciaRepo->shouldNotReceive('update');

        $this->service->confirmar('ciencia-x');
    })->throws(NotFoundException::class);

    test('lança ForbiddenException quando o usuário não é chefia da unidade superior', function () {
        $ciencia = mockCienciaPendente();

        $this->cienciaRepo->shouldReceive('findPendenteComRelacoes')->once()->andReturn($ciencia);
        $this->unidadeRepo->shouldReceive('isUsuarioChefiaDaUnidade')->once()->andReturn(false);
        $this->cienciaRepo->shouldNotReceive('update');

        $this->service->confirmar('ciencia-1');
    })->throws(ForbiddenException::class);
});
