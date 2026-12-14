<?php

namespace Tests\Unit\Support;

use App\Support\EnvVariableAllowlist;

describe('EnvVariableAllowlist', function () {

    test('permite variável operacional não sensível', function () {
        expect(EnvVariableAllowlist::permite('CENTRAL_DOMAINS'))->toBeTrue();
    });

    test('nega segredos e variáveis desconhecidas', function (string $nome) {
        expect(EnvVariableAllowlist::permite($nome))->toBeFalse();
    })->with(['APP_KEY', 'DB_PASSWORD', 'APP_DEBUG', 'APP_ENV', 'central_domains', '']);

    test('lista apenas variáveis permitidas', function () {
        expect(EnvVariableAllowlist::nomes())->toBe(['CENTRAL_DOMAINS']);
    });
});
