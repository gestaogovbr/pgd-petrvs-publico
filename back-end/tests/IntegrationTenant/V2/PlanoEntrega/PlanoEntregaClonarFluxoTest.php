<?php

namespace Tests\IntegrationTenant\V2\PlanoEntrega;

use App\Enums\EntregaSituacao;
use App\Enums\PlanoEntregaStatus;
use App\Models\PlanoEntrega;
use App\Models\PlanoEntregaEntrega;
use App\Models\Unidade;
use App\Models\UnidadeIntegranteAtribuicao;
use App\Models\Usuario;
use App\V2\PlanoEntrega\PlanoEntregaService;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * #2498 RN81-90: fluxo de clonagem de Plano de Entregas via store (clone_de).
 */
function criarObjetivo(string $entidadeId, string $unidadeId): string
{
    $planejamentoId = (string) Str::uuid();
    DB::table('planejamentos')->insert([
        'id' => $planejamentoId,
        'nome' => 'Planejamento Clone',
        'missao' => 'M', 'visao' => 'V',
        'data_inicio' => now(), 'data_fim' => now()->addYear(),
        'valores' => '[]',
        'entidade_id' => $entidadeId, 'unidade_id' => $unidadeId,
        'created_at' => now(), 'updated_at' => now(),
    ]);

    $eixoId = (string) Str::uuid();
    DB::table('eixos_tematicos')->insert([
        'id' => $eixoId, 'nome' => 'Eixo', 'icone' => 'fa', 'cor' => '#fff',
        'created_at' => now(), 'updated_at' => now(),
    ]);

    $objetivoId = (string) Str::uuid();
    DB::table('planejamentos_objetivos')->insert([
        'id' => $objetivoId, 'sequencia' => 0, 'fundamentacao' => 'F', 'nome' => 'Objetivo',
        'planejamento_id' => $planejamentoId, 'eixo_tematico_id' => $eixoId,
        'created_at' => now(), 'updated_at' => now(),
    ]);

    return $objetivoId;
}

function criarProcesso(string $entidadeId): string
{
    $cadeiaId = (string) Str::uuid();
    DB::table('cadeias_valores')->insert([
        'id' => $cadeiaId, 'data_inicio' => now(), 'nome' => 'Cadeia',
        'entidade_id' => $entidadeId,
        'created_at' => now(), 'updated_at' => now(),
    ]);

    $processoId = (string) Str::uuid();
    DB::table('cadeias_valores_processos')->insert([
        'id' => $processoId, 'sequencia' => 0, 'nome' => 'Processo', 'cadeia_valor_id' => $cadeiaId,
        'created_at' => now(), 'updated_at' => now(),
    ]);

    return $processoId;
}

describe('PlanoEntregaService::store clone (#2498 RN81-90)', function () {

    test('clona o PE: novo id, status INCLUIDO, origem intacta, entregas copiadas sem datas/derivados-PT, checklist resetado, hierarquia e vínculos preservados', function () {
        Bus::fake();

        // PE de origem (factory monta unidade/programa/entidade executora).
        $origem = PlanoEntrega::factory()->create([
            'status' => PlanoEntregaStatus::ATIVO->value,
            'data_inicio' => now()->subMonths(2),
            'data_fim' => now()->addMonths(2),
        ]);
        $unidade = Unidade::query()->findOrFail($origem->unidade_id);
        $entidadeId = $unidade->entidade_id;

        // Usuário GESTOR da unidade executora (RN81).
        $usuario = Usuario::factory()->create();
        UnidadeIntegranteAtribuicao::factory()->gestor()
            ->paraUsuarioUnidade($usuario->id, $unidade->id)->create();
        $this->actingAs($usuario);

        $objetivoId = criarObjetivo($entidadeId, $unidade->id);
        $processoId = criarProcesso($entidadeId);

        // Entrega PAI com dados completos + derivados de PT.
        $pai = PlanoEntregaEntrega::factory()->forPlanoEntrega($origem)->create([
            'descricao' => 'Entrega Pai',
            'descricao_entrega' => 'Titulo Pai',
            'descricao_meta' => 'Meta Pai',
            'destinatario' => 'Destino',
            'iniciar_automaticamente' => true,
            'data_inicio' => now()->subMonths(1),
            'data_fim' => now()->addMonths(1),
            'meta' => ['quantitativo' => 100],
            'etiquetas' => [['nome' => 'urgente']],
            'checklist' => [['id' => '1', 'texto' => 'Passo 1', 'checked' => true]],
            'repeticao_ativa' => true,
            'repeticao_valor' => 2,
            'repeticao_unidade' => 'MES',
            'situacao' => EntregaSituacao::EM_ANDAMENTO->value,
            'homologado' => true,
            'realizado' => ['quantitativo' => 50],
            'progresso_esperado' => 40,
            'progresso_realizado' => 30,
            'iniciada_em' => now()->subMonths(1),
        ]);

        DB::table('planos_entregas_entregas_objetivos')->insert([
            'id' => (string) Str::uuid(), 'planejamento_objetivo_id' => $objetivoId,
            'entrega_id' => $pai->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('planos_entregas_entregas_processos')->insert([
            'id' => (string) Str::uuid(), 'cadeia_processo_id' => $processoId,
            'entrega_id' => $pai->id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        // Entrega FILHA (hierarquia) — vínculo criado na tabela planos_entregas_entregas_vinculos.
        $filha = PlanoEntregaEntrega::factory()->forPlanoEntrega($origem)->create([
            'descricao' => 'Entrega Filha',
            'meta' => ['quantitativo' => 20],
            'checklist' => null,
            'situacao' => EntregaSituacao::EM_ANDAMENTO->value,
            'homologado' => true,
        ]);
        DB::table('planos_entregas_entregas_vinculos')->insert([
            'id' => (string) Str::uuid(), 'entrega_id' => $filha->id,
            'entrega_vinculada_id' => $pai->id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $novoInicio = now()->addMonths(6)->format('Y-m-d');
        $novoFim = now()->addMonths(9)->format('Y-m-d');

        /** @var PlanoEntregaService $service */
        $service = app(PlanoEntregaService::class);

        $clone = $service->store([
            'nome' => 'PE Clonado',
            'unidade_id' => $unidade->id,
            'programa_id' => $origem->programa_id,
            'data_inicio' => $novoInicio,
            'data_fim' => $novoFim,
            'clone_de' => $origem->id,
        ]);

        // RN90: novo id, status INCLUIDO (Rascunho).
        expect($clone->id)->not->toBe($origem->id);
        $clone->refresh();
        expect((string) $clone->status)->toBe(PlanoEntregaStatus::INCLUIDO->value)
            ->and(\Carbon\Carbon::parse($clone->data_inicio)->format('Y-m-d'))->toBe($novoInicio);

        // RN90-II: origem intacta.
        $origem->refresh();
        expect((string) $origem->status)->toBe(PlanoEntregaStatus::ATIVO->value);
        expect(PlanoEntregaEntrega::where('plano_entrega_id', $origem->id)->count())->toBe(2);

        // Entregas clonadas.
        $clonadas = PlanoEntregaEntrega::where('plano_entrega_id', $clone->id)->get();
        expect($clonadas)->toHaveCount(2);

        $paiClone = $clonadas->firstWhere('descricao', 'Entrega Pai');
        $filhaClone = $clonadas->firstWhere('descricao', 'Entrega Filha');
        expect($paiClone)->not->toBeNull()->and($filhaClone)->not->toBeNull();

        // RN85: datas não copiadas (data_inicio herda do novo PE, data_fim nula).
        expect(\Carbon\Carbon::parse($paiClone->data_inicio)->format('Y-m-d'))->toBe($novoInicio)
            ->and($paiClone->data_fim)->toBeNull();

        // RN87: metas, repetição, etiquetas, descrições copiadas.
        expect(json_decode(json_encode($paiClone->meta), true))->toBe(['quantitativo' => 100])
            ->and($paiClone->descricao_meta)->toBe('Meta Pai')
            ->and($paiClone->descricao_entrega)->toBe('Titulo Pai')
            ->and($paiClone->destinatario)->toBe('Destino')
            ->and((bool) $paiClone->iniciar_automaticamente)->toBeTrue()
            ->and((bool) $paiClone->repeticao_ativa)->toBeTrue()
            ->and((int) $paiClone->repeticao_valor)->toBe(2)
            ->and($paiClone->repeticao_unidade)->toBe('MES')
            ->and(json_decode(json_encode($paiClone->etiquetas), true))->toBe([['nome' => 'urgente']]);

        // RN87-A: checklist copiado SEM marcação de realização.
        $checklistClone = json_decode(json_encode($paiClone->checklist), true);
        expect($checklistClone)->toBe([['id' => '1', 'texto' => 'Passo 1', 'checked' => false]]);

        // RN86: situação nasce INCLUIDA; derivados de PT NÃO copiados.
        expect($paiClone->situacao)->toBe(EntregaSituacao::INCLUIDA)
            ->and((bool) $paiClone->homologado)->toBeFalse()
            ->and($paiClone->realizado)->toBeNull()
            ->and((float) $paiClone->progresso_esperado)->toBe(0.0)
            ->and((float) $paiClone->progresso_realizado)->toBe(0.0)
            ->and($paiClone->iniciada_em)->toBeNull();

        // RN87-IV: vínculos (objetivos/processos) copiados para a entrega clonada.
        expect(DB::table('planos_entregas_entregas_objetivos')
            ->where('entrega_id', $paiClone->id)->where('planejamento_objetivo_id', $objetivoId)->count())->toBe(1);
        expect(DB::table('planos_entregas_entregas_processos')
            ->where('entrega_id', $paiClone->id)->where('cadeia_processo_id', $processoId)->count())->toBe(1);

        // RN87: hierarquia preservada e remapeada (filha aponta para o novo pai) na tabela de vínculos.
        expect(DB::table('planos_entregas_entregas_vinculos')
            ->where('entrega_id', $filhaClone->id)
            ->where('entrega_vinculada_id', $paiClone->id)
            ->whereNull('deleted_at')
            ->count())->toBe(1);

        // versao_tela: clone criado pela API v2 fica com versão 2; origem continua com 1.
        expect((int) $clone->versao_tela)->toBe(2)
            ->and((int) $origem->versao_tela)->toBe(1);
    });

    test('não clona PE cancelado (RN) e não cria novo PE', function () {
        Bus::fake();

        $origem = PlanoEntrega::factory()->create([
            'status' => PlanoEntregaStatus::CANCELADO->value,
        ]);
        $unidade = Unidade::query()->findOrFail($origem->unidade_id);

        $usuario = Usuario::factory()->create();
        UnidadeIntegranteAtribuicao::factory()->gestor()
            ->paraUsuarioUnidade($usuario->id, $unidade->id)->create();
        $this->actingAs($usuario);

        $antes = PlanoEntrega::count();

        /** @var PlanoEntregaService $service */
        $service = app(PlanoEntregaService::class);

        expect(fn () => $service->store([
            'nome' => 'PE Clonado',
            'unidade_id' => $unidade->id,
            'programa_id' => $origem->programa_id,
            'data_inicio' => now()->addMonths(6)->format('Y-m-d'),
            'data_fim' => now()->addMonths(9)->format('Y-m-d'),
            'clone_de' => $origem->id,
        ]))->toThrow(\App\Exceptions\ValidateException::class);

        expect(PlanoEntrega::count())->toBe($antes);
    });
});
