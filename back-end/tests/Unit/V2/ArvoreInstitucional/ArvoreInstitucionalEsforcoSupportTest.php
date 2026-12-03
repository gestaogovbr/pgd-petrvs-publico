<?php

use App\V2\ArvoreInstitucional\ArvoreInstitucionalEsforcoSupport;
use Tests\TestCase;

uses(TestCase::class);

describe('ArvoreInstitucionalEsforcoSupport::visibilidadeEsforco', function () {

    test('PE aguardando homologação exibe apenas esforço disponível', function () {
        $vis = ArvoreInstitucionalEsforcoSupport::visibilidadeEsforco('HOMOLOGANDO', true, true);

        expect($vis['mostrar_disponivel'])->toBeTrue()
            ->and($vis['mostrar_planejado'])->toBeFalse()
            ->and($vis['mostrar_executado'])->toBeFalse();
    });

    test('PE em execução com PT pactuado exibe disponível e planejado', function () {
        $vis = ArvoreInstitucionalEsforcoSupport::visibilidadeEsforco('ATIVO', true, false);

        expect($vis['mostrar_disponivel'])->toBeTrue()
            ->and($vis['mostrar_planejado'])->toBeTrue()
            ->and($vis['mostrar_executado'])->toBeFalse();
    });

    test('PE em execução com execução registrada em período avaliativo exibe executado', function () {
        $vis = ArvoreInstitucionalEsforcoSupport::visibilidadeEsforco('ATIVO', true, true);

        expect($vis['mostrar_disponivel'])->toBeTrue()
            ->and($vis['mostrar_planejado'])->toBeTrue()
            ->and($vis['mostrar_executado'])->toBeTrue();
    });

    test('PE concluído exibe todos os tipos de esforço', function () {
        $vis = ArvoreInstitucionalEsforcoSupport::visibilidadeEsforco('CONCLUIDO', false, false);

        expect($vis['mostrar_disponivel'])->toBeTrue()
            ->and($vis['mostrar_planejado'])->toBeFalse()
            ->and($vis['mostrar_executado'])->toBeTrue();
    });
});
