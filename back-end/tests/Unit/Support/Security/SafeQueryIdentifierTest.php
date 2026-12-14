<?php

namespace Tests\Unit\Support\Security;

use App\Exceptions\DataInvalidException;
use App\Support\Security\SafeQueryIdentifier;

describe('SafeQueryIdentifier', function () {

    test('aceita identificadores simples e encadeados por ponto', function (string $campo) {
        expect(SafeQueryIdentifier::assert($campo))->toBe($campo);
    })->with([
        'id',
        'data_inicio',
        'unidade.sigla',
        'plano_trabalho.usuario.nome',
        '_privado1',
    ]);

    test('rejeita payloads de SQL injection e valores não textuais', function (mixed $campo) {
        expect(fn () => SafeQueryIdentifier::assert($campo))->toThrow(DataInvalidException::class);
    })->with([
        'id) OR 1=1 OR (1',
        'id = 1 -- ',
        'nome`; DROP TABLE usuarios; --',
        '(SELECT password FROM usuarios LIMIT 1)',
        'unidade.sigla AS x, (SELECT 1)',
        'unidade..sigla',
        '.id',
        'id.',
        '1coluna',
        'id ',
        '',
        [['id']],
        123,
        null,
    ]);
});
