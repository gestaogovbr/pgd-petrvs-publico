<?php

namespace Tests\Unit\Support\Security;

use App\Support\Security\CorsOrigins;

describe('CorsOrigins::origins', function () {

    test('usa a origem de APP_URL quando nada é configurado', function (?string $configurado) {
        expect(CorsOrigins::origins($configurado, 'https://PGD.Exemplo.gov.br/'))->toBe(['https://pgd.exemplo.gov.br']);
    })->with([null, '', '   ']);

    test('em ambiente local, sem configuração, libera também o front de desenvolvimento', function (?string $configurado) {
        expect(CorsOrigins::origins($configurado, 'http://localhost', 'local'))
            ->toBe(['http://localhost', 'http://localhost:4200'])
            ->and(CorsOrigins::origins($configurado, 'http://localhost:8080', 'local'))
            ->toBe(['http://localhost:8080', 'http://localhost', 'http://localhost:4200']);
    })->with([null, '', '   ']);

    test('fora do ambiente local, sem configuração, não libera localhost', function (?string $ambiente) {
        expect(CorsOrigins::origins(null, 'https://pgd.gov.br', $ambiente))->toBe(['https://pgd.gov.br']);
    })->with([null, 'production', 'testing', 'homologacao']);

    test('em ambiente local, a lista configurada substitui o padrão', function () {
        expect(CorsOrigins::origins('http://localhost:3000', 'http://localhost', 'local'))->toBe(['http://localhost:3000']);
    });

    test('preserva a porta de APP_URL', function () {
        expect(CorsOrigins::origins(null, 'http://localhost:8080/app'))->toBe(['http://localhost:8080']);
    });

    test('lê a lista separada por vírgula e normaliza a barra final', function () {
        expect(CorsOrigins::origins(' https://a.gov.br/ , http://localhost:4200,https://a.gov.br', 'https://ignorado.gov.br'))
            ->toBe(['https://a.gov.br', 'http://localhost:4200']);
    });

    test('nunca aceita o curinga, mesmo se configurado', function () {
        expect(CorsOrigins::origins('*', 'https://pgd.gov.br'))->toBe([])
            ->and(CorsOrigins::origins('*,https://a.gov.br', null))->toBe(['https://a.gov.br']);
    });

    test('retorna lista vazia sem configuração e sem APP_URL válida', function (?string $appUrl) {
        expect(CorsOrigins::origins(null, $appUrl))->toBe([]);
    })->with([null, '', 'localhost', '/relativo']);
});

describe('CorsOrigins::patterns', function () {

    test('aceita regex válidas e descarta inválidas', function () {
        expect(CorsOrigins::patterns('#^chrome-extension://[a-p]{32}$#, #inválida('))
            ->toBe(['#^chrome-extension://[a-p]{32}$#']);
    });

    test('retorna vazio sem configuração', function () {
        expect(CorsOrigins::patterns(null))->toBe([])
            ->and(CorsOrigins::patterns(''))->toBe([]);
    });
});
