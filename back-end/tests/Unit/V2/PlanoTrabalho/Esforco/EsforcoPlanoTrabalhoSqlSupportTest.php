<?php

use App\V2\PlanoTrabalho\Esforco\EsforcoPlanoTrabalhoSqlSupport;
use Tests\TestCase;

uses(TestCase::class);

describe('EsforcoPlanoTrabalhoSqlSupport::percentual', function () {

    test('calcula percentual com duas casas decimais', function () {
        expect(EsforcoPlanoTrabalhoSqlSupport::percentual(25, 100))->toBe(25.0)
            ->and(EsforcoPlanoTrabalhoSqlSupport::percentual(1, 3))->toBe(33.33);
    });

    test('retorna zero quando total é zero ou negativo', function () {
        expect(EsforcoPlanoTrabalhoSqlSupport::percentual(10, 0))->toBe(0.0)
            ->and(EsforcoPlanoTrabalhoSqlSupport::percentual(10, -5))->toBe(0.0);
    });
});

describe('EsforcoPlanoTrabalhoSqlSupport::chdPtSql / status', function () {

    test('chdPtSql aplica fallback de 8 horas quando carga_horaria é 0/nula', function () {
        expect(EsforcoPlanoTrabalhoSqlSupport::chdPtSql())->toBe('COALESCE(NULLIF(pt.carga_horaria, 0), 8)');
    });

    test('ptStatusPlanejadoIn lista os status pactuados', function () {
        expect(EsforcoPlanoTrabalhoSqlSupport::ptStatusPlanejadoIn())
            ->toBe("'AGUARDANDO_ASSINATURA','ATIVO','CONCLUIDO','AVALIADO'");
    });
});

describe('EsforcoPlanoTrabalhoSqlSupport::esforcoPlanejado', function () {

    test('esforcoPlanejadoHorasSql aplica a fórmula canônica (CHD × dias úteis do PT × força de trabalho)', function () {
        $sql = EsforcoPlanoTrabalhoSqlSupport::esforcoPlanejadoHorasSql();

        expect($sql)->toContain('pt.carga_horaria')
            ->and($sql)->toContain('pt.data_inicio')
            ->and($sql)->toContain('pt.data_fim')
            ->and($sql)->toContain('(pte.forca_trabalho / 100.0)');
    });
});

describe('EsforcoPlanoTrabalhoSqlSupport::esforcoExecutado (por período avaliativo)', function () {

    test('esforcoExecutadoHorasSql multiplica a CH diária pelo fator de horas do join', function () {
        $sql = EsforcoPlanoTrabalhoSqlSupport::esforcoExecutadoHorasSql();

        expect($sql)->toContain('pte_exec.fator_horas')
            ->and($sql)->toContain('pt.carga_horaria');
    });

    test('esforcoExecutadoPteJoinSql soma esforco × dias úteis do PA, só de PAs a partir de Aguardando Avaliação', function () {
        $join = EsforcoPlanoTrabalhoSqlSupport::esforcoExecutadoPteJoinSql();

        expect($join)->toContain('planos_trabalhos_consolidacoes_contribuicoes')
            ->and($join)->toContain('planos_trabalhos_consolidacoes')
            ->and($join)->toContain('SUM((ptcc.esforco_executado / 100.0)')
            ->and($join)->toContain('ptcc.registrado_at IS NOT NULL')
            ->and($join)->toContain('ptcc.deleted_at IS NULL')
            ->and($join)->toContain("ptc.status IN ('CONCLUIDO','AVALIADO')")
            ->and($join)->toContain('GROUP BY ptcc.plano_trabalho_entrega_id');
    });
});
