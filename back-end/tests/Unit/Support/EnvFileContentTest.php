<?php

namespace Tests\Unit\Support;

use App\Support\EnvFileContent;
use InvalidArgumentException;

describe('EnvFileContent::upsert', function () {

    test('substitui o valor de uma variável existente', function () {
        $conteudo = "APP_ENV=local\nAPP_DEBUG=true\n";

        $resultado = EnvFileContent::upsert($conteudo, 'APP_DEBUG', 'false');

        expect($resultado)->toBe("APP_ENV=local\nAPP_DEBUG=false\n");
    });

    test('acrescenta a variável quando ela não existe', function () {
        $resultado = EnvFileContent::upsert("APP_ENV=local\n", 'NOVA_VAR', 'x');

        expect($resultado)->toBe("APP_ENV=local\n\nNOVA_VAR=x\n");
    });

    test('não interpreta referências de regex no valor', function () {
        $resultado = EnvFileContent::upsert("SENHA=antiga\n", 'SENHA', 'a$1b\\1c$0');

        expect($resultado)->toBe("SENHA=a\$1b\\1c\$0\n");
    });

    test('não confunde chave com prefixo igual', function () {
        $conteudo = "DB_HOST_X=um\nDB_HOST=dois\n";

        $resultado = EnvFileContent::upsert($conteudo, 'DB_HOST', 'tres');

        expect($resultado)->toBe("DB_HOST_X=um\nDB_HOST=tres\n");
    });

    test('rejeita valor com quebra de linha', function (string $valor) {
        EnvFileContent::upsert("A=1\n", 'A', $valor);
    })->with([
        'LF' => ["x\nAPP_KEY=injetada"],
        'CR' => ["x\rAPP_KEY=injetada"],
        'NUL' => ["x\0y"],
    ])->throws(InvalidArgumentException::class);

    test('rejeita nome de variável inválido', function (string $chave) {
        EnvFileContent::upsert("A=1\n", $chave, 'x');
    })->with([
        'regex' => ['.*'],
        'espaço' => ['A B'],
        'delimitador' => ['A/B'],
        'vazio' => [''],
        'começa com dígito' => ['1A'],
    ])->throws(InvalidArgumentException::class);
});
