<?php

namespace Tests\IntegrationTenant\Repository;

use App\Models\Entrega;
use App\Models\PlanoEntrega;
use App\Models\PlanoEntregaEntrega;
use App\Models\PlanoTrabalho;
use App\Models\PlanoTrabalhoConsolidacao;
use App\Models\PlanoTrabalhoConsolidacaoContribuicao;
use App\Models\PlanoTrabalhoEntrega;
use App\Models\Programa;
use App\Models\Unidade;
use App\Models\Usuario;
use App\Repository\PlanoEntregaEntregaRepository;
use Illuminate\Support\Carbon;

uses()->group('integration-tenant');

/**
 * Monta um cenário completo: uma entrega do PE, um PT de um participante com uma
 * entrega de planejamento vinculada, um período avaliativo e uma contribuição de
 * execução (ptcc) registrada. Retorna as peças para asserções/variações.
 *
 * @return array{pee: PlanoEntregaEntrega, pt: PlanoTrabalho, consolidacao: PlanoTrabalhoConsolidacao, pte: PlanoTrabalhoEntrega, usuario: Usuario}
 */
function cenarioRegistroIndividual(array $overridesPt = [], array $overridesPtcc = []): array
{
    $unidade = Unidade::factory()->create();
    $usuario = Usuario::factory()->create(['nome' => 'Ana Participante']);
    $programa = Programa::factory()->create();

    $entregaCatalogo = Entrega::factory()->create(['unidade_id' => $unidade->id]);
    $planoEntrega = PlanoEntrega::factory()->create([
        'unidade_id' => $unidade->id,
        'criacao_usuario_id' => $usuario->id,
    ]);
    $pee = PlanoEntregaEntrega::factory()->create([
        'plano_entrega_id' => $planoEntrega->id,
        'entrega_id' => $entregaCatalogo->id,
        'unidade_id' => $unidade->id,
    ]);

    $pt = PlanoTrabalho::factory()->create(array_merge([
        'usuario_id' => $usuario->id,
        'unidade_id' => $unidade->id,
        'criacao_usuario_id' => $usuario->id,
        'programa_id' => $programa->id,
        'status' => 'ATIVO',
        'carga_horaria' => 8,
        'data_inicio' => '2025-01-01 00:00:00',
        'data_fim' => '2025-06-30 00:00:00',
    ], $overridesPt));

    $pte = PlanoTrabalhoEntrega::factory()->create([
        'plano_trabalho_id' => $pt->id,
        'plano_entrega_entrega_id' => $pee->id,
        'forca_trabalho' => 50,
        'esforco_executado' => 50,
    ]);

    $consolidacao = PlanoTrabalhoConsolidacao::create([
        'plano_trabalho_id' => $pt->id,
        'data_inicio' => '2025-01-01',
        'data_fim' => '2025-01-31',
        'status' => 'INCLUIDO',
    ]);

    PlanoTrabalhoConsolidacaoContribuicao::create(array_merge([
        'plano_trabalho_consolidacao_id' => $consolidacao->id,
        'plano_trabalho_entrega_id' => $pte->id,
        'plano_entrega_entrega_id' => $pee->id,
        'descricao' => 'Trabalho executado no período',
        'esforco_executado' => 25,
        'registrado_at' => Carbon::parse('2025-02-01 10:00:00'),
    ], $overridesPtcc));

    return compact('pee', 'pt', 'consolidacao', 'pte', 'usuario');
}

test('registrosExecucaoIndividuais retorna registro com esforços calculados', function () {
    $repo = app(PlanoEntregaEntregaRepository::class);
    $c = cenarioRegistroIndividual();

    $registros = $repo->registrosExecucaoIndividuais($c['pee']->id);

    expect($registros)->toHaveCount(1);
    $r = $registros[0];
    expect($r['participante'])->toBe('Ana Participante');
    // planejado = carga(8) * forca_trabalho(50) / 100 = 4.0
    expect($r['esforco_planejado'])->toBe(4.0);
    // realizado = carga(8) * esforco_executado(25) / 100 = 2.0
    expect($r['esforco_realizado'])->toBe(2.0);
    expect($r['conteudo'])->toBe('Trabalho executado no período');
});

test('registrosExecucaoIndividuais exibe planejado nulo quando a contribuição não tem entrega de planejamento (sem pte)', function () {
    $repo = app(PlanoEntregaEntregaRepository::class);
    $c = cenarioRegistroIndividual(overridesPtcc: ['plano_trabalho_entrega_id' => null]);

    $registros = $repo->registrosExecucaoIndividuais($c['pee']->id);

    expect($registros)->toHaveCount(1);
    expect($registros[0]['esforco_planejado'])->toBeNull();
    expect($registros[0]['esforco_realizado'])->toBe(2.0);
});

test('registrosExecucaoIndividuais ignora contribuições não registradas (registrado_at null)', function () {
    $repo = app(PlanoEntregaEntregaRepository::class);
    $c = cenarioRegistroIndividual(overridesPtcc: ['registrado_at' => null]);

    expect($repo->registrosExecucaoIndividuais($c['pee']->id))->toBeEmpty();
});

test('registrosExecucaoIndividuais filtra por participante', function () {
    $repo = app(PlanoEntregaEntregaRepository::class);
    $c = cenarioRegistroIndividual();
    $outro = Usuario::factory()->create()->id;

    expect($repo->registrosExecucaoIndividuais($c['pee']->id, $c['usuario']->id))->toHaveCount(1);
    expect($repo->registrosExecucaoIndividuais($c['pee']->id, $outro))->toBeEmpty();
});

test('registrosExecucaoIndividuais filtra por período do PT (interseção de vigência)', function () {
    $repo = app(PlanoEntregaEntregaRepository::class);
    $c = cenarioRegistroIndividual(); // PT vigente 2025-01-01 a 2025-06-30

    // Janela que intersecta
    expect($repo->registrosExecucaoIndividuais($c['pee']->id, null, '2025-03-01', '2025-04-01'))->toHaveCount(1);
    // Janela posterior à vigência
    expect($repo->registrosExecucaoIndividuais($c['pee']->id, null, '2025-07-01', '2025-08-01'))->toBeEmpty();
    // Janela anterior à vigência
    expect($repo->registrosExecucaoIndividuais($c['pee']->id, null, '2024-01-01', '2024-12-01'))->toBeEmpty();
});

test('participantesComRegistroIndividual lista participantes distintos com registro', function () {
    $repo = app(PlanoEntregaEntregaRepository::class);
    $c = cenarioRegistroIndividual();

    $participantes = $repo->participantesComRegistroIndividual($c['pee']->id);

    expect($participantes)->toHaveCount(1);
    expect($participantes[0]['nome'])->toBe('Ana Participante');
    expect($participantes[0]['usuario_id'])->toBe($c['usuario']->id);
});

test('exibe o nome social do participante quando disponível (registros e filtro)', function () {
    $repo = app(PlanoEntregaEntregaRepository::class);
    $c = cenarioRegistroIndividual();
    // Atualiza direto no banco para não disparar observers (ex.: envio API PGD).
    \Illuminate\Support\Facades\DB::table('usuarios')->where('id', $c['usuario']->id)->update(['nome_social' => 'Ana Social']);

    $registros = $repo->registrosExecucaoIndividuais($c['pee']->id);
    expect($registros[0]['participante'])->toBe('Ana Social');

    $participantes = $repo->participantesComRegistroIndividual($c['pee']->id);
    expect($participantes[0]['nome'])->toBe('Ana Social');
});
