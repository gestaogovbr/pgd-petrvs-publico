<?php

namespace Tests\IntegrationTenant\V2\PlanoEntrega;

use App\Exceptions\NotFoundException;
use App\Models\Entrega;
use App\Models\PlanoEntrega;
use App\Models\PlanoEntregaEntrega;
use App\Models\Unidade;
use App\Models\UnidadeIntegranteAtribuicao;
use App\Models\Usuario;
use App\V2\PlanoEntrega\Entrega\PlanoEntregaEntregaService;
use App\V2\PlanoEntrega\PlanoEntregaService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses()->group('integration-tenant');

/** Plano criado na versão informada, com um GESTOR da unidade autenticado (leitura autorizada). */
function criarPlanoParaLegado(int $versaoTela, array $atributos = []): PlanoEntrega
{
    $plano = PlanoEntrega::factory()->create(array_merge(['versao_tela' => $versaoTela], $atributos));
    $usuario = Usuario::factory()->create();
    UnidadeIntegranteAtribuicao::factory()->gestor()
        ->paraUsuarioUnidade($usuario->id, Unidade::query()->findOrFail($plano->unidade_id)->id)->create();
    test()->actingAs($usuario);

    return $plano;
}

describe('PlanoEntregaService::legado', function () {

    test('devolve planejamento, cadeia de valor, plano superior e criador de um plano v1', function () {
        $superior = PlanoEntrega::factory()->create(['nome' => 'Plano Superior']);
        $planejamentoId = (string) Str::uuid();
        $cadeiaId = (string) Str::uuid();
        $unidade = Unidade::factory()->create();

        DB::table('planejamentos')->insert([
            'id' => $planejamentoId, 'nome' => 'Planejamento 2024', 'missao' => 'M', 'visao' => 'V',
            'data_inicio' => now(), 'data_fim' => now()->addYear(), 'valores' => '[]',
            'entidade_id' => $unidade->entidade_id, 'unidade_id' => $unidade->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('cadeias_valores')->insert([
            'id' => $cadeiaId, 'data_inicio' => now(), 'nome' => 'Cadeia de Valor X',
            'entidade_id' => $unidade->entidade_id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $plano = criarPlanoParaLegado(1, [
            'planejamento_id' => $planejamentoId,
            'cadeia_valor_id' => $cadeiaId,
            'plano_entrega_id' => $superior->id,
        ]);

        $legado = app(PlanoEntregaService::class)->legado($plano->id);

        expect($legado['planejamento_nome'])->toBe('Planejamento 2024')
            ->and($legado['cadeia_valor_nome'])->toBe('Cadeia de Valor X')
            ->and($legado['plano_superior_numero'])->toBe((int) $superior->fresh()->numero)
            ->and($legado['plano_superior_nome'])->toBe('Plano Superior')
            ->and($legado['criador_nome'])->not->toBeNull();
    });

    test('campos sem valor voltam nulos', function () {
        $plano = criarPlanoParaLegado(1);

        $legado = app(PlanoEntregaService::class)->legado($plano->id);

        expect($legado['planejamento_nome'])->toBeNull()
            ->and($legado['cadeia_valor_nome'])->toBeNull()
            ->and($legado['plano_superior_numero'])->toBeNull()
            ->and($legado['plano_superior_nome'])->toBeNull();
    });

    test('plano criado na v2 responde 404', function () {
        $plano = criarPlanoParaLegado(2);

        app(PlanoEntregaService::class)->legado($plano->id);
    })->throws(NotFoundException::class);
});

describe('PlanoEntregaEntregaService::legado', function () {

    test('devolve catálogo, valores originais, parcelas, homologado, entrega superior, produtos e comentários', function () {
        $plano = criarPlanoParaLegado(1);
        $catalogo = Entrega::factory()->create(['nome' => 'Meta de Valor', 'tipo_indicador' => 'VALOR']);

        $pai = PlanoEntregaEntrega::factory()->forPlanoEntrega($plano)->create(['descricao' => 'Entrega Superior']);
        $entrega = PlanoEntregaEntrega::factory()->forPlanoEntrega($plano)->forEntregaCatalogo($catalogo)->create([
            'meta' => ['valor' => 1000],
            'progresso_inicio' => ['valor' => 100],
            'realizado' => ['valor' => 250],
            'progresso_esperado' => 50,
            'progresso_realizado' => 25.5,
            'homologado' => true,
        ]);
        DB::table('planos_entregas_entregas_vinculos')->insert([
            'id' => (string) Str::uuid(), 'entrega_id' => $entrega->id,
            'entrega_vinculada_id' => $pai->id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $produtoId = (string) Str::uuid();
        $autor = Usuario::factory()->create(['nome' => 'Autora Teste']);
        DB::table('produtos')->insert([
            'id' => $produtoId, 'responsavel_id' => $autor->id, 'nome' => 'Produto A', 'tipo' => 'produto',
            'descricao' => 'D', 'unidade_id' => $plano->unidade_id, 'identificador' => random_int(1000, 999999),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('planos_entregas_entregas_produtos')->insert([
            'id' => (string) Str::uuid(), 'entrega_id' => $entrega->id, 'produto_id' => $produtoId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('comentarios')->insert([
            ['id' => (string) Str::uuid(), 'texto' => 'Comentário público', 'data_comentario' => now(), 'tipo' => 'COMENTARIO',
                'privacidade' => 'PUBLICO', 'usuario_id' => $autor->id, 'plano_entrega_entrega_id' => $entrega->id,
                'created_at' => now(), 'updated_at' => now()],
            ['id' => (string) Str::uuid(), 'texto' => 'Comentário privado', 'data_comentario' => now(), 'tipo' => 'COMENTARIO',
                'privacidade' => 'PRIVADO', 'usuario_id' => $autor->id, 'plano_entrega_entrega_id' => $entrega->id,
                'created_at' => now(), 'updated_at' => now()],
        ]);

        $legado = app(PlanoEntregaEntregaService::class)->legado($plano->id, $entrega->id)->toArray();

        expect($legado['formato_meta_legado'])->toBeTrue()
            ->and($legado['catalogo_nome'])->toBe('Meta de Valor')
            ->and($legado['tipo_indicador'])->toBe('VALOR')
            ->and($legado['meta_original'])->toBe('1000')
            ->and($legado['progresso_inicio_original'])->toBe('100')
            ->and($legado['realizado_original'])->toBe('250')
            ->and($legado['progresso_esperado'])->toBe(50.0)
            ->and($legado['progresso_realizado'])->toBe(25.5)
            ->and($legado['homologado'])->toBeTrue()
            // A entrega superior não é dado legado: a hierarquia vive na tabela de vínculos
            // e não é mais campo do DTO.
            ->and($legado['produtos'])->toBe([['nome' => 'Produto A', 'tipo' => 'produto']])
            ->and($legado['comentarios'])->toHaveCount(1)
            ->and($legado['comentarios'][0]['texto'])->toBe('Comentário público')
            ->and($legado['comentarios'][0]['autor'])->toBe('Autora Teste');
    });

    test('tipos tratados pela v2 não devolvem valor original e listas vazias voltam vazias', function () {
        $plano = criarPlanoParaLegado(1);
        $catalogo = Entrega::factory()->create(['tipo_indicador' => 'QUANTIDADE']);
        $entrega = PlanoEntregaEntrega::factory()->forPlanoEntrega($plano)->forEntregaCatalogo($catalogo)
            ->create(['meta' => ['quantitativo' => 10]]);

        $legado = app(PlanoEntregaEntregaService::class)->legado($plano->id, $entrega->id)->toArray();

        expect($legado['formato_meta_legado'])->toBeFalse()
            ->and($legado['meta_original'])->toBeNull()
            ->and($legado['produtos'])->toBe([])
            ->and($legado['comentarios'])->toBe([]);
    });

    test('entrega de plano criado na v2 responde 404', function () {
        $plano = criarPlanoParaLegado(2);
        $entrega = PlanoEntregaEntrega::factory()->forPlanoEntrega($plano)->create();

        app(PlanoEntregaEntregaService::class)->legado($plano->id, $entrega->id);
    })->throws(NotFoundException::class);

    test('o detalhe da entrega informa a versão do plano', function () {
        $plano = criarPlanoParaLegado(1);
        $entrega = PlanoEntregaEntrega::factory()->forPlanoEntrega($plano)->create();

        $detalhe = app(PlanoEntregaEntregaService::class)->detalhe($plano->id, $entrega->id)->toArray();

        expect($detalhe['plano_versao_tela'])->toBe(1);
    });
});
