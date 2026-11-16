<?php

use App\V2\AcompanhamentoEspecial\AcompanhamentoEspecialConstantes;
use App\V2\AcompanhamentoEspecial\DTOs\AcompanhamentoEspecialEntregaRowDTO;
use App\V2\AcompanhamentoEspecial\DTOs\UnidadeHierarquiaDTO;
use App\V2\AcompanhamentoEspecial\Support\CategoriaAgrupamentoAssembler;
use App\V2\AcompanhamentoEspecial\Support\CategoriaCorPalette;
use App\V2\AcompanhamentoEspecial\Support\UnidadeAgrupamentoAssembler;
use Tests\TestCase;

uses(TestCase::class);

function rowEntrega(
    string $id,
    string $unidadeId,
    string $unidadeNome,
    ?string $categoriaId = null,
    ?string $categoriaNome = null,
): AcompanhamentoEspecialEntregaRowDTO {
    return new AcompanhamentoEspecialEntregaRowDTO(
        id: $id,
        entregaNome: 'Entrega ' . $id,
        unidade_id: $unidadeId,
        unidadeNome: $unidadeNome,
        unidadeSigla: '',
        unidadePaiId: null,
        unidadePath: '',
        unidadeInstituidora: false,
        demandanteHierarquia: $unidadeNome,
        data_inicio: '2026-01-01',
        data_fim: '2026-12-31',
        tipo_meta: 'QUANTIDADE',
        meta_valor: 10.0,
        progresso_inicio: 0.0,
        valor_atingido: 5.0,
        esforco_planejado: 8.0,
        esforco_realizado: 2.0,
        repeticao_ativa: false,
        vinculo_planejamento: false,
        vinculo_cadeia_valor: false,
        vinculo_entrega_superior: false,
        vinculo_entrega_subordinada: false,
        ponto_focal_nome: null,
        situacao: 'EM_ANDAMENTO',
        situacao_label: 'Em andamento',
        situacao_complementar: null,
        participantes: [],
        plano_id: 'plano-1',
        plano_numero: '1',
        plano_nome: 'Plano',
        plano_rotulo: '1 — Plano',
        categoria_id: $categoriaId,
        categoria_nome: $categoriaNome,
        categoria_cor: $categoriaId ? '#2563EB' : null,
    );
}

describe('UnidadeAgrupamentoAssembler', function () {
    it('agrupa a partir da instituidora, inclui níveis intermediários e ordena alfabeticamente', function () {
        $unidades = [
            'inst-b' => new UnidadeHierarquiaDTO('inst-b', 'Unidade Instituidora 2', null, true, '', 'UI2'),
            'inst-a' => new UnidadeHierarquiaDTO('inst-a', 'Unidade Instituidora 1', null, true, '', 'UI1'),
            'dir-2' => new UnidadeHierarquiaDTO('dir-2', 'Diretoria 2', 'inst-a', false, '/inst-a/', 'DIR2'),
            'dir-1' => new UnidadeHierarquiaDTO('dir-1', 'Diretoria 1', 'inst-a', false, '/inst-a/', 'DIR1'),
            'coord-2' => new UnidadeHierarquiaDTO('coord-2', 'Coordenação 2', 'dir-1', false, '/inst-a/dir-1/', 'COORD2'),
            'coord-1' => new UnidadeHierarquiaDTO('coord-1', 'Coordenação 1', 'dir-1', false, '/inst-a/dir-1/', 'COORD1'),
        ];

        $entregas = [
            rowEntrega('e1', 'coord-2', 'Coordenação 2'),
            rowEntrega('e2', 'dir-2', 'Diretoria 2'),
            rowEntrega('e3', 'inst-b', 'Unidade Instituidora 2'),
        ];

        $grupos = (new UnidadeAgrupamentoAssembler())->agrupar($entregas, $unidades);

        expect($grupos)->toHaveCount(2);
        expect($grupos[0]->nome)->toBe('UI1');
        expect($grupos[1]->nome)->toBe('UI2');

        $inst1 = $grupos[0];
        expect($inst1->children)->toHaveCount(2);
        expect($inst1->children[0]->nome)->toBe('DIR1');
        expect($inst1->children[1]->nome)->toBe('DIR2');
        expect($inst1->children[0]->entregas)->toHaveCount(0);
        expect($inst1->children[0]->children)->toHaveCount(1);
        expect($inst1->children[0]->children[0]->nome)->toBe('COORD2');
        expect($inst1->children[0]->children[0]->entregas)->toHaveCount(1);
        expect($inst1->children[1]->entregas[0]->id)->toBe('e2');
        expect($grupos[1]->entregas[0]->id)->toBe('e3');
    });
});

describe('CategoriaAgrupamentoAssembler', function () {
    it('agrupa por categoria em ordem alfabética e coloca Sem categoria por último', function () {
        $entregas = [
            rowEntrega('e1', 'u1', 'U1', 'c2', 'Zebra'),
            rowEntrega('e2', 'u1', 'U1', null, null),
            rowEntrega('e3', 'u1', 'U1', 'c1', 'Alpha'),
        ];

        $grupos = (new CategoriaAgrupamentoAssembler())->agrupar($entregas);

        expect($grupos)->toHaveCount(3);
        expect($grupos[0]->nome)->toBe('Alpha');
        expect($grupos[1]->nome)->toBe('Zebra');
        expect($grupos[2]->nome)->toBe(AcompanhamentoEspecialConstantes::GRUPO_SEM_CATEGORIA_NOME);
        expect($grupos[2]->id)->toBe(AcompanhamentoEspecialConstantes::GRUPO_SEM_CATEGORIA_ID);
        expect($grupos[2]->entregas)->toHaveCount(1);
    });
});

describe('CategoriaCorPalette', function () {
    it('escolhe a primeira cor ainda não utilizada', function () {
        $cor = CategoriaCorPalette::proxima(['#2563EB', '#DC2626']);
        expect($cor)->toBe('#16A34A');
    });

    it('repete a paleta quando todas as cores já foram usadas', function () {
        $cor = CategoriaCorPalette::proxima(AcompanhamentoEspecialConstantes::PALETA_CORES);
        expect($cor)->toBe(AcompanhamentoEspecialConstantes::PALETA_CORES[0]);
    });
});
