<?php

namespace Tests\Unit\Support\Security;

use App\Exceptions\DataInvalidException;
use App\Support\Security\SafeStoragePath;

describe('SafeStoragePath::assertPath', function () {

    test('aceita caminhos relativos dentro do disco privado', function (string $path) {
        expect(SafeStoragePath::assertPath($path))->toBe($path);
    })->with([
        'documentos',
        'documentos/2026/12',
        'tenant/anexos',
        'publicacoes/arquivo',
    ]);

    test('rejeita travessia, caminho absoluto e disco público', function (mixed $path) {
        expect(fn () => SafeStoragePath::assertPath($path))->toThrow(DataInvalidException::class);
    })->with([
        '../.env',
        'documentos/../../config',
        'documentos\\..\\..\\config',
        '/etc',
        'public',
        'public/avatars',
        './public/x',
        'PUBLIC',
        '',
        "docs\0/x",
        null,
        ['public'],
    ]);
});

describe('SafeStoragePath::assertFileName', function () {

    test('aceita nomes de arquivo comuns', function (string $name) {
        expect(SafeStoragePath::assertFileName($name))->toBe($name);
    })->with([
        'relatorio.pdf',
        'foto_perfil.jpg',
        'planilha 2026.xlsx',
    ]);

    test('rejeita extensões executáveis/ativas e nomes com diretório', function (mixed $name) {
        expect(fn () => SafeStoragePath::assertFileName($name))->toThrow(DataInvalidException::class);
    })->with([
        'shell.php',
        'shell.PHP',
        'shell.phtml',
        'shell.php.jpg',
        'shell.php.',
        'pagina.html',
        'imagem.svg',
        '.htaccess',
        '../shell.jpg',
        'dir/arquivo.pdf',
        '',
        null,
    ]);
});

describe('SafeStoragePath::assertFilePath', function () {

    test('aceita arquivo privado', function () {
        expect(SafeStoragePath::assertFilePath('documentos/relatorio.pdf'))->toBe('documentos/relatorio.pdf');
    });

    test('rejeita remoção fora do disco privado ou de arquivo ativo', function (string $file) {
        expect(fn () => SafeStoragePath::assertFilePath($file))->toThrow(DataInvalidException::class);
    })->with([
        '../../.env',
        'public/shell.php',
        'documentos/../../../composer.json',
    ]);
});
