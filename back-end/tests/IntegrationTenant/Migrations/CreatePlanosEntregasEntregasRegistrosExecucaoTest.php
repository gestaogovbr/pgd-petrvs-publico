<?php

namespace Tests\IntegrationTenant\Migrations;

use App\Models\PlanoEntrega;
use App\Models\PlanoEntregaEntrega;
use App\Models\PlanoEntregaEntregaRegistroExecucao;
use App\Models\Usuario;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

uses()->group('integration-tenant');

test('tabela e colunas dos Registros de Execução existem', function () {
    expect(Schema::hasTable('planos_entregas_entregas_registros_execucao'))->toBeTrue();

    foreach ([
        'id',
        'plano_entrega_entrega_id',
        'usuario_id',
        'periodo_inicio',
        'periodo_fim',
        'realizado_periodo',
        'acumulado',
        'detalhamento',
        'created_at',
        'updated_at',
        'deleted_at',
    ] as $coluna) {
        expect(Schema::hasColumn('planos_entregas_entregas_registros_execucao', $coluna))->toBeTrue($coluna);
    }

    // Não há coluna de origem (ex.: created_by).
    expect(Schema::hasColumn('planos_entregas_entregas_registros_execucao', 'origem'))->toBeFalse();
});

test('índice composto em (plano_entrega_entrega_id, periodo_fim) existe', function () {
    $indices = Schema::getIndexes('planos_entregas_entregas_registros_execucao');

    $temIndice = collect($indices)->contains(
        fn (array $indice) => $indice['columns'] === ['plano_entrega_entrega_id', 'periodo_fim'],
    );

    expect($temIndice)->toBeTrue();
});

test('realizado_periodo e acumulado aceitam valores negativos', function () {
    $plano = PlanoEntrega::factory()->create();
    $entrega = PlanoEntregaEntrega::factory()->forPlanoEntrega($plano)->create();

    $registro = PlanoEntregaEntregaRegistroExecucao::create([
        'plano_entrega_entrega_id' => $entrega->id,
        'usuario_id' => Usuario::factory()->create()->id,
        'periodo_inicio' => '2026-11-01',
        'periodo_fim' => '2026-11-15',
        'realizado_periodo' => -50,
        'acumulado' => -50,
        'detalhamento' => 'Correção de período anterior',
    ]);

    expect((float) $registro->fresh()->realizado_periodo)->toBe(-50.0)
        ->and((float) $registro->fresh()->acumulado)->toBe(-50.0);
});

test('chave estrangeira para planos_entregas_entregas impede registro órfão', function () {
    $this->expectException(\Illuminate\Database\QueryException::class);

    DB::table('planos_entregas_entregas_registros_execucao')->insert([
        'id' => (string) \Illuminate\Support\Str::uuid(),
        'plano_entrega_entrega_id' => '00000000-0000-0000-0000-00000000000f',
        'usuario_id' => \App\Models\Usuario::factory()->create()->id,
        'periodo_inicio' => '2026-11-01',
        'periodo_fim' => '2026-11-15',
        'realizado_periodo' => 10,
        'acumulado' => 10,
    ]);
});
