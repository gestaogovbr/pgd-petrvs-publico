<?php

namespace Tests\Unit\V2\PlanoEntrega\Entrega\Etapa;

use App\Exceptions\ForbiddenException;
use App\Exceptions\NotFoundException;
use App\Models\PlanoEntrega;
use App\Models\PlanoEntregaEntrega;
use App\Repository\PlanoEntregaEntregaRepository;
use App\V2\PlanoEntrega\Entrega\Etapa\DTOs\EtapaDTO;
use App\V2\PlanoEntrega\Entrega\Etapa\DTOs\SincronizarEtapasDTO;
use App\V2\PlanoEntrega\Entrega\Etapa\EtapaService;
use App\V2\PlanoEntrega\Entrega\Validators\PlanoEntregaEntregaAuthorizationValidator;
use App\V2\PlanoEntrega\Validators\PlanoEntregaAuthorizationValidator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Mockery;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function () {
    $this->entregaRepo = Mockery::mock(PlanoEntregaEntregaRepository::class);
    $this->leituraAuth = Mockery::mock(PlanoEntregaAuthorizationValidator::class);
    $this->gestaoAuth = Mockery::mock(PlanoEntregaEntregaAuthorizationValidator::class);

    $this->service = new EtapaService($this->entregaRepo, $this->leituraAuth, $this->gestaoAuth);

    Auth::shouldReceive('id')->andReturn('user-1')->byDefault();
    DB::shouldReceive('transaction')->andReturnUsing(fn (callable $cb) => $cb())->byDefault();
});

afterEach(fn () => Mockery::close());

function etapaEntrega(array $checklist = []): PlanoEntregaEntrega
{
    $e = new PlanoEntregaEntrega();
    $e->id = 'entrega-1';
    $e->unidade_id = 'unidade-1';
    $e->setAttribute('checklist', $checklist);

    return $e;
}

function etapaPlano(): PlanoEntrega
{
    $pe = new PlanoEntrega();
    $pe->id = 'plano-1';

    return $pe;
}

describe('listar', function () {
    test('normaliza o checklist da entrega para o shape {id,texto,checked}', function () {
        $entrega = etapaEntrega([
            ['id' => 'a', 'texto' => 'Primeira', 'checked' => true],
            ['id' => 'b', 'texto' => 'Segunda', 'checked' => 0],
            ['id' => 'c', 'texto' => ''], // descartada (sem texto)
        ]);

        $this->leituraAuth->shouldReceive('autorizarLeitura')->once()->with('plano-1', 'user-1')->andReturn(etapaPlano());
        $this->entregaRepo->shouldReceive('findByIdAndPlano')->once()->with('entrega-1', 'plano-1')->andReturn($entrega);

        $etapas = $this->service->listar('plano-1', 'entrega-1');

        expect($etapas)->toBe([
            ['id' => 'a', 'texto' => 'Primeira', 'checked' => true],
            ['id' => 'b', 'texto' => 'Segunda', 'checked' => false],
        ]);
    });

    test('lança NotFound quando a entrega não existe', function () {
        $this->leituraAuth->shouldReceive('autorizarLeitura')->once()->andReturn(etapaPlano());
        $this->entregaRepo->shouldReceive('findByIdAndPlano')->once()->andReturn(null);

        expect(fn () => $this->service->listar('plano-1', 'entrega-1'))->toThrow(NotFoundException::class);
    });
});

describe('sincronizar', function () {
    test('salva o conjunto final na coluna checklist preservando a ordem (RN43)', function () {
        $entrega = etapaEntrega();
        $plano = etapaPlano();

        $this->gestaoAuth->shouldReceive('validar')->once()->with('plano-1', 'user-1')->andReturn($plano);
        $this->entregaRepo->shouldReceive('findByIdAndPlano')->once()->andReturn($entrega);
        $this->gestaoAuth->shouldReceive('autorizarCicloVida')->once()->with($plano, 'user-1');

        $this->entregaRepo->shouldReceive('update')->once()->with('entrega-1', Mockery::on(function ($attrs) {
            $ids = array_column($attrs['checklist'] ?? [], 'id');
            return $ids === ['x', 'y']; // ordem preservada
        }))->andReturn($entrega);

        $dto = new SincronizarEtapasDTO('plano-1', 'entrega-1', [
            new EtapaDTO('x', 'Primeira', false),
            new EtapaDTO('y', 'Segunda', true),
        ]);

        $salvas = $this->service->sincronizar($dto);
        expect($salvas)->toHaveCount(2)
            ->and($salvas[1]['checked'])->toBeTrue();
    });

    test('bloqueia (403) quando usuário não pode gerir a entrega (RN04)', function () {
        $entrega = etapaEntrega();
        $this->gestaoAuth->shouldReceive('validar')->once()->andReturn(etapaPlano());
        $this->entregaRepo->shouldReceive('findByIdAndPlano')->once()->andReturn($entrega);
        $this->gestaoAuth->shouldReceive('autorizarCicloVida')->once()->andThrow(new ForbiddenException('x'));
        $this->entregaRepo->shouldNotReceive('update');

        $dto = new SincronizarEtapasDTO('plano-1', 'entrega-1', []);

        expect(fn () => $this->service->sincronizar($dto))->toThrow(ForbiddenException::class);
    });

    test('conjunto vazio limpa as etapas da entrega', function () {
        $entrega = etapaEntrega([['id' => 'a', 'texto' => 'A', 'checked' => false]]);
        $this->gestaoAuth->shouldReceive('validar')->once()->andReturn(etapaPlano());
        $this->entregaRepo->shouldReceive('findByIdAndPlano')->once()->andReturn($entrega);
        $this->gestaoAuth->shouldReceive('autorizarCicloVida')->once();
        $this->entregaRepo->shouldReceive('update')->once()->with('entrega-1', ['checklist' => []])->andReturn($entrega);

        $salvas = $this->service->sincronizar(new SincronizarEtapasDTO('plano-1', 'entrega-1', []));
        expect($salvas)->toBe([]);
    });
});
