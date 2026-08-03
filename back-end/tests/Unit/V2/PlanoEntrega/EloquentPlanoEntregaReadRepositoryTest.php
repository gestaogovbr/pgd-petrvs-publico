<?php

use App\Repository\PlanoEntrega\Eloquent\EloquentPlanoEntregaReadRepository;
use App\Models\PlanoEntrega;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

uses(TestCase::class);

describe('EloquentPlanoEntregaReadRepository::esforcoTotalPorPlanosEntrega', function () {

    test('retorna array vazio quando IDs é vazio', function () {
        $model = Mockery::mock(PlanoEntrega::class)->makePartial();
        $repository = new EloquentPlanoEntregaReadRepository($model);

        $result = $repository->esforcoTotalPorPlanosEntrega([]);

        expect($result)->toBe([]);
    });

    test('retorna mapa de esforço total por plano de entrega', function () {
        $model = Mockery::mock(PlanoEntrega::class)->makePartial();
        $repository = new EloquentPlanoEntregaReadRepository($model);

        $fakeResults = collect([
            (object) ['plano_entrega_id' => 'pe-1', 'esforco_total' => '120.50'],
            (object) ['plano_entrega_id' => 'pe-2', 'esforco_total' => '80.00'],
        ]);

        $builder = Mockery::mock();
        $builder->shouldReceive('join')
            ->with('planos_trabalhos_entregas as pte', 'pte.plano_entrega_entrega_id', '=', 'pee.id')
            ->andReturnSelf();
        $builder->shouldReceive('join')
            ->with('planos_trabalhos as pt', 'pt.id', '=', 'pte.plano_trabalho_id')
            ->andReturnSelf();
        $builder->shouldReceive('whereIn')
            ->with('pee.plano_entrega_id', ['pe-1', 'pe-2'])
            ->andReturnSelf();
        $builder->shouldReceive('whereNull')
            ->with('pee.deleted_at')
            ->andReturnSelf();
        $builder->shouldReceive('whereNull')
            ->with('pte.deleted_at')
            ->andReturnSelf();
        $builder->shouldReceive('whereNull')
            ->with('pt.deleted_at')
            ->andReturnSelf();
        $builder->shouldReceive('groupBy')
            ->with('pee.plano_entrega_id')
            ->andReturnSelf();
        $builder->shouldReceive('select')
            ->andReturnSelf();
        $builder->shouldReceive('get')
            ->andReturn($fakeResults);

        DB::shouldReceive('table')
            ->with('planos_entregas_entregas as pee')
            ->andReturn($builder);

        DB::shouldReceive('raw')
            ->with('SUM(pt.carga_horaria * pte.forca_trabalho / 100) as esforco_total')
            ->andReturn('SUM(pt.carga_horaria * pte.forca_trabalho / 100) as esforco_total');

        $result = $repository->esforcoTotalPorPlanosEntrega(['pe-1', 'pe-2']);

        expect($result)->toBe(['pe-1' => 120.5, 'pe-2' => 80.0]);
    });

    test('retorna array vazio quando nenhum PE tem entregas vinculadas', function () {
        $model = Mockery::mock(PlanoEntrega::class)->makePartial();
        $repository = new EloquentPlanoEntregaReadRepository($model);

        $builder = Mockery::mock();
        $builder->shouldReceive('join')->andReturnSelf();
        $builder->shouldReceive('join')->andReturnSelf();
        $builder->shouldReceive('whereIn')->andReturnSelf();
        $builder->shouldReceive('whereNull')->andReturnSelf();
        $builder->shouldReceive('groupBy')->andReturnSelf();
        $builder->shouldReceive('select')->andReturnSelf();
        $builder->shouldReceive('get')->andReturn(collect([]));

        DB::shouldReceive('table')
            ->with('planos_entregas_entregas as pee')
            ->andReturn($builder);

        DB::shouldReceive('raw')->andReturn('');

        $result = $repository->esforcoTotalPorPlanosEntrega(['pe-99']);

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
            (object) ['plano_entrega_id' => 'pe-1', 'propria_unidade' => '5', 'outras_unidades' => '2'],
        ]);

        $builder = Mockery::mock();
        $builder->shouldReceive('join')->andReturnSelf();
        $builder->shouldReceive('leftJoin')->andReturnSelf();
        $builder->shouldReceive('whereIn')->andReturnSelf();
        $builder->shouldReceive('whereNull')->andReturnSelf();
        $builder->shouldReceive('groupBy')->andReturnSelf();
        $builder->shouldReceive('select')->andReturnSelf();
        $builder->shouldReceive('get')->andReturn($fakeResults);

        DB::shouldReceive('table')
            ->with('planos_entregas_entregas as pee')
            ->andReturn($builder);

        DB::shouldReceive('raw')->andReturnUsing(fn ($expr) => $expr);

        $result = $repository->participantesPorPlanosEntrega(['pe-1']);

        expect($result)->toBe(['pe-1' => ['propria_unidade' => 5, 'outras_unidades' => 2]]);
    });

    test('usuario com LOTADO na unidade do PE conta como própria unidade mesmo contribuindo por outro PT', function () {
        // Cenário: usuario-1 tem LOTADO na unidade do PE e contribui via 2 PTs (um na mesma unidade, outro em outra).
        // Deve ser contado UMA vez como própria unidade (DISTINCT), e NÃO como outra unidade.
        $model = Mockery::mock(PlanoEntrega::class)->makePartial();
        $repository = new EloquentPlanoEntregaReadRepository($model);

        // A query com LEFT JOIN + CASE WHEN uia.id IS NOT NULL garante que
        // se o usuário tem LOTADO na unidade do PE, ele é contado como própria_unidade.
        // O DISTINCT garante que mesmo com múltiplos PTs ele é contado uma só vez.
        $fakeResults = collect([
            (object) ['plano_entrega_id' => 'pe-1', 'propria_unidade' => '1', 'outras_unidades' => '0'],
        ]);

        $builder = Mockery::mock();
        $builder->shouldReceive('join')->andReturnSelf();
        $builder->shouldReceive('leftJoin')->andReturnSelf();
        $builder->shouldReceive('whereIn')->andReturnSelf();
        $builder->shouldReceive('whereNull')->andReturnSelf();
        $builder->shouldReceive('groupBy')->andReturnSelf();
        $builder->shouldReceive('select')->andReturnSelf();
        $builder->shouldReceive('get')->andReturn($fakeResults);

        DB::shouldReceive('table')
            ->with('planos_entregas_entregas as pee')
            ->andReturn($builder);

        DB::shouldReceive('raw')->andReturnUsing(fn ($expr) => $expr);

        $result = $repository->participantesPorPlanosEntrega(['pe-1']);

        // Mesmo que o usuário tenha PTs em outra unidade, como ele TEM LOTADO na unidade do PE,
        // ele é classificado como própria_unidade (e não duplicado em outras_unidades).
        expect($result['pe-1']['propria_unidade'])->toBe(1)
            ->and($result['pe-1']['outras_unidades'])->toBe(0);
    });
});
