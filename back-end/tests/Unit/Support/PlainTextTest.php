<?php

namespace Tests\Unit\Support;

use App\Support\PlainText;

describe('PlainText::sanitize', function () {

    test('remove tags e scripts', function (string $entrada, string $esperado) {
        expect(PlainText::sanitize($entrada))->toBe($esperado);
    })->with([
        'script' => ['Olá <script>alert(1)</script>mundo', 'Olá alert(1)mundo'],
        'img onerror' => ['<img src=x onerror=alert(1)>aviso', 'aviso'],
        'tag aninhada' => ['<scr<script>ipt>x', 'x'],
    ]);

    test('preserva texto simples e acentuação', function () {
        expect(PlainText::sanitize('  Manutenção às 10h  '))->toBe('Manutenção às 10h');
    });

    test('remove caractere NUL', function () {
        expect(PlainText::sanitize("a\0b"))->toBe('ab');
    });
});
