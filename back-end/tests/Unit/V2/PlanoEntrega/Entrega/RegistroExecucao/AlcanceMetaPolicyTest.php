<?php

namespace Tests\Unit\V2\PlanoEntrega\Entrega\RegistroExecucao;

use App\V2\PlanoEntrega\Entrega\RegistroExecucao\AlcanceMetaPolicy;
use Tests\TestCase;

uses(TestCase::class);

describe('AlcanceMetaPolicy', function () {
    test('calcula (valor / meta) * 100 (RN27)', function () {
        expect((new AlcanceMetaPolicy())->calcular(50.0, 200.0))->toBe(25.0);
    });

    test('permite percentual acima de 100% (RN28)', function () {
        expect((new AlcanceMetaPolicy())->calcular(250.0, 200.0))->toBe(125.0);
    });

    test('retorna 0 quando a meta é zero', function () {
        expect((new AlcanceMetaPolicy())->calcular(50.0, 0.0))->toBe(0.0);
    });

    test('arredonda para uma casa decimal', function () {
        expect((new AlcanceMetaPolicy())->calcular(1.0, 3.0))->toBe(33.3);
    });
});
