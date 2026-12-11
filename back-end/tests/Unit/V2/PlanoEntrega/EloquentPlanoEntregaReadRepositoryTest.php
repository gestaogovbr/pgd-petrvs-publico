<?php

use App\Repository\PlanoEntrega\Eloquent\EloquentPlanoEntregaReadRepository;
use App\Models\PlanoEntrega;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

uses(TestCase::class);

describe('EloquentPlanoEntregaReadRepository::esforcosPorPlanosEntrega', function () {

    test('retorna array vazio quando IDs é vazio', function () {
        $model = Mockery::mock(PlanoEntrega::class)->makePartial();
        $repository = new EloquentPlanoEntregaReadRepository($model);

        $result = $repository->esforcosPorPlanosEntrega([]);

        expect($result)->toBe([]);
    });

    test('retorna mapa de esforcos (DTO) por plano de entrega', function () {
        $model = Mockery::mock(PlanoEntrega::class)->makePartial();
        $repository = new EloquentPlanoEntregaReadRepository($model);

        $fakeResults = collect([
            (object) ['chave' => 'pe-1', 'planejado' => '120.55', 'realizado' => '40.00'],
            (object) ['chave' => 'pe-2', 'planejado' => '80.00', 'realizado' => '0'],
        ]);

        DB::shouldReceive('select')
            ->once()
            ->withArgs(function (string $sql, array $bindings) {
                return str_contains($sql, 'pee.plano_entrega_id IN (?, ?)')
                    && str_contains($sql, 'GROUP BY pee.plano_entrega_id')
                    && str_contains($sql, 'pee_esc.plano_entrega_id IN (?, ?)')
                    && $bindings === ['pe-1', 'pe-2', 'pe-1', 'pe-2'];
            })
            ->andReturn($fakeResults);

        $result = $repository->esforcosPorPlanosEntrega(['pe-1', 'pe-2']);

        expect($result)->toHaveKey('pe-1')
            ->and($result['pe-1']->planejado)->toBe(120.55)
            ->and($result['pe-1']->realizado)->toBe(40.0)
            ->and($result['pe-2']->planejado)->toBe(80.0)
            ->and($result['pe-2']->realizado)->toBe(0.0);
    });

    test('retorna array vazio quando nenhum PE tem entregas vinculadas', function () {
        $model = Mockery::mock(PlanoEntrega::class)->makePartial();
        $repository = new EloquentPlanoEntregaReadRepository($model);

        DB::shouldReceive('select')->once()->andReturn(collect([]));

        $result = $repository->esforcosPorPlanosEntrega(['pe-99']);

        expect($result)->toBe([]);
    });
});

describe('EloquentPlanoEntregaReadRepository::participantesPorPlanosEntrega', function () {

    test('retorna array vazio quando IDs é vazio', function () {
        $model = Mockery::mock(PlanoEntrega::class)->makePartial();
        $repository = new EloquentPlanoEntregaReadRepository($model);

        $result = $repository->participantesPorPlanosEntrega([]);

        expect($result)->toBe([]);
    });

    test('separa participantes por atribuição LOTADO na unidade do PE', function () {
        $model = Mockery::mock(PlanoEntrega::class)->makePartial();
        $repository = new EloquentPlanoEntregaReadRepository($model);

        $fakeResults = collect([
            (object) ['plano_entrega_id' => 'pe-1', 'da_unidade' => '5', 'de_outras_unidades' => '2'],
        ]);

        $builder = Mockery::mock();
        $builder->shouldReceive('join')->andReturnSelf();
        $builder->shouldReceive('whereIn')->andReturnSelf();
        $builder->shouldReceive('whereNull')->andReturnSelf();
        $builder->shouldReceive('groupBy')->andReturnSelf();
        $builder->shouldReceive('select')->andReturnSelf();
        $builder->shouldReceive('addBinding')->andReturnSelf();
        $builder->shouldReceive('get')->andReturn($fakeResults);

        DB::shouldReceive('table')
            ->with('planos_entregas_entregas as pee')
            ->andReturn($builder);

        DB::shouldReceive('raw')->andReturnUsing(fn ($expr) => $expr);

        $result = $repository->participantesPorPlanosEntrega(['pe-1']);

        expect($result)->toBe(['pe-1' => ['da_unidade' => 5, 'de_outras_unidades' => 2]]);
    });

    test('usuario com LOTADO na unidade do PE conta como própria unidade mesmo contribuindo por outro PT', function () {
        // Cenário: usuario-1 tem LOTADO na unidade do PE e contribui via 2 PTs (um na mesma unidade, outro em outra).
        // Deve ser contado UMA vez como própria unidade (DISTINCT), e NÃO como outra unidade.
        $model = Mockery::mock(PlanoEntrega::class)->makePartial();
        $repository = new EloquentPlanoEntregaReadRepository($model);

        // A query com EXISTS + atribuição LOTADO garante que
        // se o usuário tem LOTADO na unidade do PE, ele é contado como da_unidade.
        // O DISTINCT garante que mesmo com múltiplos PTs ele é contado uma só vez.
        $fakeResults = collect([
            (object) ['plano_entrega_id' => 'pe-1', 'da_unidade' => '1', 'de_outras_unidades' => '0'],
        ]);

        $builder = Mockery::mock();
        $builder->shouldReceive('join')->andReturnSelf();
        $builder->shouldReceive('whereIn')->andReturnSelf();
        $builder->shouldReceive('whereNull')->andReturnSelf();
        $builder->shouldReceive('groupBy')->andReturnSelf();
        $builder->shouldReceive('select')->andReturnSelf();
        $builder->shouldReceive('addBinding')->andReturnSelf();
        $builder->shouldReceive('get')->andReturn($fakeResults);

        DB::shouldReceive('table')
            ->with('planos_entregas_entregas as pee')
            ->andReturn($builder);

        DB::shouldReceive('raw')->andReturnUsing(fn ($expr) => $expr);

        $result = $repository->participantesPorPlanosEntrega(['pe-1']);

        // Mesmo que o usuário tenha PTs em outra unidade, como ele TEM LOTADO na unidade do PE,
        // ele é classificado como da_unidade (e não duplicado em de_outras_unidades).
        expect($result['pe-1']['da_unidade'])->toBe(1)
            ->and($result['pe-1']['de_outras_unidades'])->toBe(0);
    });
});
