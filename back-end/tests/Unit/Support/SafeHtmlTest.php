<?php

namespace Tests\Unit\Support;

use App\Support\SafeHtml;

describe('SafeHtml::sanitize', function () {

    test('preserva formatação HTML segura', function () {
        $html = '<p>Olá <strong>mundo</strong> e <em>você</em></p><ul><li>um</li><li>dois</li></ul>';

        expect(SafeHtml::sanitize($html))->toBe($html);
    });

    test('remove scripts e manipuladores de evento', function (string $entrada) {
        $saida = SafeHtml::sanitize($entrada);

        expect($saida)->not->toContain('alert')
            ->and($saida)->not->toMatch('/<script|onerror|onload|onclick/i');
    })->with([
        'script' => ['<p>x</p><script>alert(1)</script>'],
        'img onerror' => ['<img src="https://a.com/a.png" onerror="alert(1)">'],
        'svg onload' => ['<svg onload="alert(1)"><circle/></svg>'],
        'onclick' => ['<p onclick="alert(1)">x</p>'],
        'iframe' => ['<iframe src="https://evil.com"></iframe><p>x</p>'],
    ]);

    test('bloqueia esquemas perigosos em links e imagens', function (string $entrada) {
        expect(SafeHtml::sanitize($entrada))->not->toMatch('/javascript:|data:|vbscript:/i');
    })->with([
        'javascript' => ['<a href="javascript:alert(1)">x</a>'],
        'javascript maiúsculo' => ['<a href="JaVaScRiPt:alert(1)">x</a>'],
        'data html' => ['<a href="data:text/html,<script>alert(1)</script>">x</a>'],
        'img data' => ['<img src="data:image/svg+xml;base64,PHN2Zz4=">'],
    ]);

    test('links externos recebem rel e target seguros', function () {
        $saida = SafeHtml::sanitize('<a href="https://gov.br">gov</a>');

        expect($saida)->toContain('href="https://gov.br"')
            ->and($saida)->toContain('rel="noopener noreferrer"')
            ->and($saida)->toContain('target="_blank"');
    });

    test('remove atributo style', function () {
        expect(SafeHtml::sanitize('<p style="background:url(javascript:alert(1))">x</p>'))->toBe('<p>x</p>');
    });

    test('mantém texto simples inalterado', function () {
        expect(SafeHtml::sanitize('Manutenção às 10h'))->toBe('Manutenção às 10h');
    });
});
