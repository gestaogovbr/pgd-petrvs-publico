<?php

namespace Tests\IntegrationTenant\Migrations;

use App\Models\Entrega;
use App\Models\PlanoEntrega;
use App\Models\PlanoEntregaEntrega;
use App\Models\Usuario;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses()->group('integration-tenant');

function rodarMigracao(): void
{
    $migration = require base_path('database/migrations/tenant/2026_11_23_000100_backfill_planos_entregas_entregas_registros_execucao.php');
    $migration->up();
}

function criarEntrega(array $atributos = []): array
{
    $usuario = Usuario::factory()->create();
    $plano = PlanoEntrega::factory()->create();
    $entregaCatalogo = Entrega::factory()->create();
    $pee = PlanoEntregaEntrega::factory()
        ->forPlanoEntrega($plano)
        ->forEntregaCatalogo($entregaCatalogo)
        ->create($atributos + [
            'data_inicio' => '2026-01-01 00:00:00',
        ]);

    return compact('usuario', 'plano', 'entregaCatalogo', 'pee');
}

function criarProgresso(object $pee, object $usuario, array $atributos = []): void
{
    DB::table('planos_entregas_entregas_progressos')->insert($atributos + [
        'id' => (string) Str::uuid(),
        'plano_entrega_entrega_id' => $pee->id,
        'usuario_id' => $usuario->id,
        'data_progresso' => '2026-01-10',
        'data_inicio' => '2026-01-01 00:00:00',
        'homologado' => 0,
        'meta' => json_encode(['quantitativo' => 100]),
        'realizado' => json_encode(['quantitativo' => 10]),
        'progresso_esperado' => 0,
        'progresso_realizado' => 0,
        'registro_execucao' => null,
        'created_at' => '2026-01-10 10:00:00',
        'updated_at' => '2026-01-10 10:00:00',
    ]);
}

function registrosDaEntrega(object $pee): array
{
    return DB::table('planos_entregas_entregas_registros_execucao')
        ->where('plano_entrega_entrega_id', $pee->id)
        ->orderBy('periodo_fim')
        ->get()
        ->all();
}

test('mantém a última linha quando há snapshots no mesmo dia', function () {
    ['pee' => $pee, 'usuario' => $usuario] = criarEntrega();

    criarProgresso($pee, $usuario, [
        'data_progresso' => '2026-01-10',
        'realizado' => json_encode(['quantitativo' => 10]),
        'created_at' => '2026-01-10 09:00:00',
        'updated_at' => '2026-01-10 09:00:00',
    ]);
    criarProgresso($pee, $usuario, [
        'data_progresso' => '2026-01-10',
        'realizado' => json_encode(['quantitativo' => 25]),
        'created_at' => '2026-01-10 18:00:00',
        'updated_at' => '2026-01-10 18:00:00',
    ]);

    rodarMigracao();

    $registros = registrosDaEntrega($pee);

    expect($registros)->toHaveCount(1)
        ->and((float) $registros[0]->acumulado)->toBe(25.0)
        ->and((float) $registros[0]->realizado_periodo)->toBe(25.0)
        ->and($registros[0]->periodo_inicio)->toBe('2026-01-01')
        ->and($registros[0]->periodo_fim)->toBe('2026-01-10');
});

test('descarta snapshots sem informação e absorve o período no registro seguinte', function () {
    ['pee' => $pee, 'usuario' => $usuario] = criarEntrega();

    criarProgresso($pee, $usuario, [
        'data_progresso' => '2026-01-05',
        'realizado' => json_encode(['quantitativo' => 10]),
        'registro_execucao' => 'Primeira entrega',
    ]);
    criarProgresso($pee, $usuario, [
        'data_progresso' => '2026-01-06',
        'realizado' => json_encode(['quantitativo' => 10]),
    ]);
    criarProgresso($pee, $usuario, [
        'data_progresso' => '2026-01-10',
        'realizado' => json_encode(['quantitativo' => 30]),
        'registro_execucao' => 'Segunda entrega',
    ]);

    rodarMigracao();

    $registros = registrosDaEntrega($pee);

    expect($registros)->toHaveCount(2)
        ->and($registros[0]->periodo_inicio)->toBe('2026-01-01')
        ->and($registros[0]->periodo_fim)->toBe('2026-01-05')
        ->and($registros[0]->detalhamento)->toBe('Primeira entrega')
        ->and($registros[1]->periodo_inicio)->toBe('2026-01-06')
        ->and($registros[1]->periodo_fim)->toBe('2026-01-10')
        ->and((float) $registros[1]->realizado_periodo)->toBe(20.0)
        ->and((float) $registros[1]->acumulado)->toBe(30.0)
        ->and($registros[1]->detalhamento)->toBe('Segunda entrega');
});

test('valor decrescente gera realizado_periodo negativo', function () {
    ['pee' => $pee, 'usuario' => $usuario] = criarEntrega();

    criarProgresso($pee, $usuario, [
        'data_progresso' => '2026-01-05',
        'realizado' => json_encode(['quantitativo' => 50]),
        'registro_execucao' => 'Registro com erro',
    ]);
    criarProgresso($pee, $usuario, [
        'data_progresso' => '2026-01-10',
        'realizado' => json_encode(['quantitativo' => 30]),
        'registro_execucao' => 'Correção',
    ]);

    rodarMigracao();

    $registros = registrosDaEntrega($pee);

    expect($registros)->toHaveCount(2)
        ->and((float) $registros[1]->realizado_periodo)->toBe(-20.0)
        ->and((float) $registros[1]->acumulado)->toBe(30.0);
});

test('entrega QUALITATIVO é ignorada', function () {
    $usuario = Usuario::factory()->create();
    $plano = PlanoEntrega::factory()->create();
    $entregaCatalogo = Entrega::factory()->qualitativo()->create();
    $pee = PlanoEntregaEntrega::factory()
        ->forPlanoEntrega($plano)
        ->forEntregaCatalogo($entregaCatalogo)
        ->create(['data_inicio' => '2026-01-01 00:00:00']);

    criarProgresso($pee, $usuario, [
        'realizado' => json_encode(['qualitativo' => 'Feito']),
        'registro_execucao' => 'Entrega qualitativa',
    ]);

    rodarMigracao();

    expect(registrosDaEntrega($pee))->toHaveCount(0);
});

test('progressos apagados (deleted_at) são ignorados', function () {
    ['pee' => $pee, 'usuario' => $usuario] = criarEntrega();

    criarProgresso($pee, $usuario, [
        'data_progresso' => '2026-01-05',
        'realizado' => json_encode(['quantitativo' => 10]),
        'registro_execucao' => 'Apagado',
        'deleted_at' => '2026-01-06 00:00:00',
    ]);
    criarProgresso($pee, $usuario, [
        'data_progresso' => '2026-01-10',
        'realizado' => json_encode(['quantitativo' => 20]),
        'registro_execucao' => 'Válido',
    ]);

    rodarMigracao();

    $registros = registrosDaEntrega($pee);

    expect($registros)->toHaveCount(1)
        ->and($registros[0]->detalhamento)->toBe('Válido')
        ->and($registros[0]->periodo_inicio)->toBe('2026-01-01');
});

test('progresso com realizado nulo é ignorado', function () {
    ['pee' => $pee, 'usuario' => $usuario] = criarEntrega();

    criarProgresso($pee, $usuario, [
        'data_progresso' => '2026-01-05',
        'realizado' => null,
        'registro_execucao' => 'Sem valor',
    ]);
    criarProgresso($pee, $usuario, [
        'data_progresso' => '2026-01-10',
        'realizado' => json_encode(['quantitativo' => 15]),
    ]);

    rodarMigracao();

    $registros = registrosDaEntrega($pee);

    expect($registros)->toHaveCount(1)
        ->and((float) $registros[0]->acumulado)->toBe(15.0);
});

test('progresso anterior à data_inicio da entrega vira período de 1 dia no fim', function () {
    ['pee' => $pee, 'usuario' => $usuario] = criarEntrega();

    criarProgresso($pee, $usuario, [
        'data_progresso' => '2025-12-20',
        'realizado' => json_encode(['quantitativo' => 5]),
    ]);

    rodarMigracao();

    $registros = registrosDaEntrega($pee);

    expect($registros)->toHaveCount(1)
        ->and($registros[0]->periodo_inicio)->toBe('2025-12-20')
        ->and($registros[0]->periodo_fim)->toBe('2025-12-20');
});

test('migração é idempotente: rodar duas vezes não duplica registros', function () {
    ['pee' => $pee, 'usuario' => $usuario] = criarEntrega();

    criarProgresso($pee, $usuario, [
        'data_progresso' => '2026-01-05',
        'realizado' => json_encode(['quantitativo' => 10]),
    ]);
    criarProgresso($pee, $usuario, [
        'data_progresso' => '2026-01-10',
        'realizado' => json_encode(['quantitativo' => 20]),
    ]);

    rodarMigracao();
    rodarMigracao();

    $registros = registrosDaEntrega($pee);

    expect($registros)->toHaveCount(2);
});

test('migração conclui entregas restantes após interrupção simulada', function () {
    $cenario1 = criarEntrega();
    $cenario2 = criarEntrega();

    foreach ([$cenario1, $cenario2] as $cenario) {
        criarProgresso($cenario['pee'], $cenario['usuario'], [
            'data_progresso' => '2026-01-05',
            'realizado' => json_encode(['quantitativo' => 10]),
        ]);
        criarProgresso($cenario['pee'], $cenario['usuario'], [
            'data_progresso' => '2026-01-10',
            'realizado' => json_encode(['quantitativo' => 20]),
        ]);
    }

    $migrador = app(\App\V2\PlanoEntrega\Entrega\RegistroExecucao\Migracao\MigradorRegistrosExecucao::class);
    $migrador->migrar(1);

    $migradasNaInterrupcao = DB::table('planos_entregas_entregas_registros_execucao')->count();
    expect($migradasNaInterrupcao)->toBe(2);

    $migrador->migrar();

    expect(DB::table('planos_entregas_entregas_registros_execucao')->count())->toBe(4)
        ->and(registrosDaEntrega($cenario1['pee']))->toHaveCount(2)
        ->and(registrosDaEntrega($cenario2['pee']))->toHaveCount(2);
});

test('preserva usuario_id, created_at e updated_at dos progressos', function () {
    $usuario = Usuario::factory()->create();
    ['pee' => $pee] = criarEntrega();

    criarProgresso($pee, $usuario, [
        'data_progresso' => '2026-01-10',
        'realizado' => json_encode(['quantitativo' => 10]),
        'created_at' => '2026-01-10 14:30:00',
        'updated_at' => '2026-01-11 08:00:00',
    ]);

    rodarMigracao();

    $registros = registrosDaEntrega($pee);

    expect($registros)->toHaveCount(1)
        ->and($registros[0]->usuario_id)->toBe($usuario->id)
        ->and($registros[0]->created_at)->toBe('2026-01-10 14:30:00')
        ->and($registros[0]->updated_at)->toBe('2026-01-11 08:00:00');
});

test('converte realizado conforme o tipo da meta (PORCENTAGEM e VALOR)', function () {
    $usuario = Usuario::factory()->create();
    $plano = PlanoEntrega::factory()->create();
    $entregaCatalogo = Entrega::factory()->create(['tipo_indicador' => 'PORCENTAGEM']);
    $pee = PlanoEntregaEntrega::factory()
        ->forPlanoEntrega($plano)
        ->forEntregaCatalogo($entregaCatalogo)
        ->create(['data_inicio' => '2026-01-01 00:00:00']);

    criarProgresso($pee, $usuario, [
        'data_progresso' => '2026-01-10',
        'meta' => json_encode(['porcentagem' => 100]),
        'realizado' => json_encode(['porcentagem' => 42.5]),
    ]);

    rodarMigracao();

    $registros = registrosDaEntrega($pee);

    expect($registros)->toHaveCount(1)
        ->and((float) $registros[0]->acumulado)->toBe(42.5);
});

test('corta acumulado e realizado_periodo acima do maior valor da coluna', function () {
    ['pee' => $pee, 'usuario' => $usuario] = criarEntrega();

    criarProgresso($pee, $usuario, [
        'data_progresso' => '2026-01-10',
        'realizado' => json_encode(['quantitativo' => 15000000000]),
    ]);

    rodarMigracao();

    $registros = registrosDaEntrega($pee);

    expect($registros)->toHaveCount(1)
        ->and((float) $registros[0]->acumulado)->toBe(9999999999.99)
        ->and((float) $registros[0]->realizado_periodo)->toBe(9999999999.99);
});

test('corta realizado_periodo quando o aumento ultrapassa o maior valor da coluna', function () {
    ['pee' => $pee, 'usuario' => $usuario] = criarEntrega();

    criarProgresso($pee, $usuario, [
        'data_progresso' => '2026-01-05',
        'realizado' => json_encode(['quantitativo' => 9999999999.98]),
    ]);
    criarProgresso($pee, $usuario, [
        'data_progresso' => '2026-01-10',
        'realizado' => json_encode(['quantitativo' => 15000000000]),
    ]);

    rodarMigracao();

    $registros = registrosDaEntrega($pee);

    expect($registros)->toHaveCount(2)
        ->and((float) $registros[0]->acumulado)->toBe(9999999999.98)
        ->and((float) $registros[1]->acumulado)->toBe(9999999999.99)
        ->and((float) $registros[1]->realizado_periodo)->toBe(0.01);
});

test('decodifica realizado gravado como string JSON duplo-escapada', function () {
    ['pee' => $pee, 'usuario' => $usuario] = criarEntrega();

    // Formato encontrado em produção: o JSON inteiro gravado como string escapada.
    criarProgresso($pee, $usuario, [
        'data_progresso' => '2026-01-10',
        'realizado' => '"{\"quantitativo\": 42.5}"',
    ]);

    rodarMigracao();

    $registros = registrosDaEntrega($pee);

    expect($registros)->toHaveCount(1)
        ->and((float) $registros[0]->acumulado)->toBe(42.5)
        ->and((float) $registros[0]->realizado_periodo)->toBe(42.5);
});

test('corta valor de realizado duplo-escapado acima do maior valor da coluna', function () {
    ['pee' => $pee, 'usuario' => $usuario] = criarEntrega();

    criarProgresso($pee, $usuario, [
        'data_progresso' => '2026-01-10',
        'realizado' => '"{\"quantitativo\": 15000000000}"',
    ]);

    rodarMigracao();

    $registros = registrosDaEntrega($pee);

    expect($registros)->toHaveCount(1)
        ->and((float) $registros[0]->acumulado)->toBe(9999999999.99);
});

test('realizado duplo-escapado igual ao anterior é descartado como snapshot sem informação', function () {
    ['pee' => $pee, 'usuario' => $usuario] = criarEntrega();

    criarProgresso($pee, $usuario, [
        'data_progresso' => '2026-01-05',
        'realizado' => '"{\"quantitativo\": 10}"',
        'registro_execucao' => 'Primeira entrega',
    ]);
    criarProgresso($pee, $usuario, [
        'data_progresso' => '2026-01-10',
        'realizado' => '"{\"quantitativo\": 10}"',
    ]);

    rodarMigracao();

    expect(registrosDaEntrega($pee))->toHaveCount(1);
});
