<?php

namespace Tests\Unit\V2\PlanoEntrega\Entrega\Etiqueta;

use App\Exceptions\ForbiddenException;
use App\Exceptions\NotFoundException;
use App\Models\PlanoEntrega;
use App\Models\PlanoEntregaEntrega;
use App\Models\Unidade;
use App\Repository\PlanoEntregaEntregaRepository;
use App\Repository\UnidadeRepository;
use App\V2\PlanoEntrega\Entrega\Etiqueta\DTOs\EtiquetaDTO;
use App\V2\PlanoEntrega\Entrega\Etiqueta\DTOs\SincronizarEtiquetasDTO;
use App\V2\PlanoEntrega\Entrega\Etiqueta\EtiquetaService;
use App\V2\PlanoEntrega\Entrega\Validators\PlanoEntregaEntregaAuthorizationValidator;
use App\V2\PlanoEntrega\Validators\PlanoEntregaAuthorizationValidator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Mockery;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function () {
    $this->entregaRepo = Mockery::mock(PlanoEntregaEntregaRepository::class);
    $this->unidadeRepo = Mockery::mock(UnidadeRepository::class);
    $this->leituraAuth = Mockery::mock(PlanoEntregaAuthorizationValidator::class);
    $this->gestaoAuth = Mockery::mock(PlanoEntregaEntregaAuthorizationValidator::class);

    $this->service = new EtiquetaService(
        $this->entregaRepo,
        $this->unidadeRepo,
        $this->leituraAuth,
        $this->gestaoAuth,
    );

    Auth::shouldReceive('id')->andReturn('user-1')->byDefault();
    DB::shouldReceive('transaction')->andReturnUsing(fn (callable $cb) => $cb())->byDefault();
});

afterEach(fn () => Mockery::close());

function etiquetaEntrega(array $etiquetas = [], string $unidadeId = 'unidade-1'): PlanoEntregaEntrega
{
    $e = new PlanoEntregaEntrega();
    $e->id = 'entrega-1';
    $e->unidade_id = $unidadeId;
    $e->setAttribute('etiquetas', $etiquetas);

    return $e;
}

function etiquetaUnidade(string $id, array $etiquetas = []): Unidade
{
    $u = new Unidade();
    $u->id = $id;
    $u->setAttribute('etiquetas', $etiquetas);

    return $u;
}

function etiquetaPlano(string $unidadeId = 'unidade-pe'): PlanoEntrega
{
    $pe = new PlanoEntrega();
    $pe->id = 'plano-1';
    $pe->unidade_id = $unidadeId;

    return $pe;
}

describe('disponiveis', function () {
    test('mescla catálogo da unidade do PE + ascendentes e marca aplicadas (dedup por key)', function () {
        $aplicada = ['key' => 'a', 'value' => 'Aplicada', 'color' => null, 'icon' => null];
        // Entrega numa unidade distinta da do PE: o catálogo deve vir da unidade do PE (RN41).
        $entrega = etiquetaEntrega([$aplicada], 'unidade-entrega');

        $this->leituraAuth->shouldReceive('autorizarLeitura')->once()->with('plano-1', 'user-1')->andReturn(etiquetaPlano('unidade-pe'));
        $this->entregaRepo->shouldReceive('findByIdAndPlano')->once()->with('entrega-1', 'plano-1')->andReturn($entrega);

        $this->unidadeRepo->shouldReceive('linhaAscendente')->once()->with('unidade-pe')->andReturn(['unidade-pai', 'unidade-pe']);
        $this->unidadeRepo->shouldReceive('findById')->with('unidade-pai')->andReturn(etiquetaUnidade('unidade-pai', [
            ['key' => 'b', 'value' => 'Do Pai', 'color' => null, 'icon' => null],
        ]));
        $this->unidadeRepo->shouldReceive('findById')->with('unidade-pe')->andReturn(etiquetaUnidade('unidade-pe', [
            ['key' => 'b', 'value' => 'Do Pai dup', 'color' => null, 'icon' => null], // dup por key b
            ['key' => 'c', 'value' => 'Da Unidade PE', 'color' => null, 'icon' => null],
        ]));

        $resultado = $this->service->disponiveis('plano-1', 'entrega-1');

        $keys = collect($resultado['disponiveis'])->pluck('key')->all();
        expect($keys)->toBe(['b', 'c', 'a']) // catálogo (b,c) + aplicada (a); dup b removido
            ->and($resultado['aplicadas'])->toBe([$aplicada]);
    });

    test('lança NotFound quando a entrega não existe', function () {
        $this->leituraAuth->shouldReceive('autorizarLeitura')->once()->andReturn(etiquetaPlano());
        $this->entregaRepo->shouldReceive('findByIdAndPlano')->once()->andReturn(null);

        expect(fn () => $this->service->disponiveis('plano-1', 'entrega-1'))->toThrow(NotFoundException::class);
    });
});

describe('sincronizar', function () {
    test('salva etiquetas na entrega e incorpora as novas ao catálogo da unidade do PE (RN41)', function () {
        $entrega = etiquetaEntrega([], 'unidade-entrega');
        $plano = etiquetaPlano('unidade-pe');

        $this->gestaoAuth->shouldReceive('validar')->once()->with('plano-1', 'user-1')->andReturn($plano);
        $this->entregaRepo->shouldReceive('findByIdAndPlano')->once()->andReturn($entrega);
        $this->gestaoAuth->shouldReceive('autorizarCicloVida')->once()->with($plano, 'user-1');

        // Grava as etiquetas da entrega (conjunto final).
        $this->entregaRepo->shouldReceive('update')->once()->with('entrega-1', Mockery::on(function ($attrs) {
            return isset($attrs['etiquetas']) && count($attrs['etiquetas']) === 2;
        }))->andReturn($entrega);

        // RN41: catálogo é o da unidade do PE (unidade-pe), não o da entrega.
        $this->unidadeRepo->shouldReceive('findById')->once()->with('unidade-pe')->andReturn(etiquetaUnidade('unidade-pe', [
            ['key' => 'a', 'value' => 'Existente', 'color' => null, 'icon' => null],
        ]));
        $this->unidadeRepo->shouldReceive('update')->once()->with('unidade-pe', Mockery::on(function ($attrs) {
            $keys = collect($attrs['etiquetas'])->pluck('key')->all();
            return $keys === ['a', 'nova']; // existente preservada + nova incorporada
        }));

        $dto = new SincronizarEtiquetasDTO('plano-1', 'entrega-1', [
            new EtiquetaDTO('a', 'Existente', null, null),
            new EtiquetaDTO('nova', 'Nova', null, null),
        ]);

        $salvas = $this->service->sincronizar($dto);
        expect($salvas)->toHaveCount(2);
    });

    test('bloqueia (403) quando usuário não pode gerir a entrega', function () {
        $entrega = etiquetaEntrega([], 'unidade-1');
        $this->gestaoAuth->shouldReceive('validar')->once()->andReturn(etiquetaPlano());
        $this->entregaRepo->shouldReceive('findByIdAndPlano')->once()->andReturn($entrega);
        $this->gestaoAuth->shouldReceive('autorizarCicloVida')->once()->andThrow(new ForbiddenException('x'));
        $this->entregaRepo->shouldNotReceive('update');

        $dto = new SincronizarEtiquetasDTO('plano-1', 'entrega-1', []);

        expect(fn () => $this->service->sincronizar($dto))->toThrow(ForbiddenException::class);
    });

    test('conjunto vazio limpa as etiquetas da entrega e não altera catálogo', function () {
        $entrega = etiquetaEntrega([['key' => 'a', 'value' => 'A', 'color' => null, 'icon' => null]], 'unidade-1');
        $this->gestaoAuth->shouldReceive('validar')->once()->andReturn(etiquetaPlano());
        $this->entregaRepo->shouldReceive('findByIdAndPlano')->once()->andReturn($entrega);
        $this->gestaoAuth->shouldReceive('autorizarCicloVida')->once();

        $this->entregaRepo->shouldReceive('update')->once()->with('entrega-1', ['etiquetas' => []])->andReturn($entrega);
        // Nenhuma nova → não busca/atualiza catálogo.
        $this->unidadeRepo->shouldNotReceive('findById');
        $this->unidadeRepo->shouldNotReceive('update');

        $salvas = $this->service->sincronizar(new SincronizarEtiquetasDTO('plano-1', 'entrega-1', []));
        expect($salvas)->toBe([]);
    });
});
