<?php

declare(strict_types=1);

use App\V2\PlanoEntrega\Contribuicao\Validators\PlanoEntregaContribuicaoRequestValidator;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

uses(TestCase::class);

function requestContribuicao(mixed $percentual): Request
{
    return Request::create('/api/v2/planos-entregas/x/contribuicoes', 'POST', [
        'contribuicoes' => [[
            'plano_entrega_entrega_id' => '0b6f1c1e-6a3f-4b8e-9d55-2f0b6a6a0001',
            'usuario_id' => '0b6f1c1e-6a3f-4b8e-9d55-2f0b6a6a0002',
            'percentual' => $percentual,
        ]],
    ]);
}

test('aceita percentuais dentro do limite com até 2 casas decimais', function (mixed $percentual) {
    $data = PlanoEntregaContribuicaoRequestValidator::salvar(requestContribuicao($percentual));

    expect($data['contribuicoes'][0]['percentual'])->toBe($percentual);
})->with([0, 10, 150, 10.5, 33.33, 9999.99, '9999.99']);

test('rejeita percentual inválido com a mensagem correspondente', function (mixed $percentual, string $mensagem) {
    try {
        PlanoEntregaContribuicaoRequestValidator::salvar(requestContribuicao($percentual));
        $this->fail('Era esperada ValidationException.');
    } catch (ValidationException $e) {
        expect($e->errors()['contribuicoes.0.percentual'])->toContain($mensagem);
    }
})->with([
    'negativo' => [-1, 'O percentual da contribuição não pode ser negativo.'],
    'texto' => ['abc', 'O percentual da contribuição deve ser um número.'],
    'acima do máximo' => [10000, 'O percentual da contribuição não pode ser maior que 9.999,99.'],
    'mais de 2 casas' => [12.345, 'O percentual da contribuição deve ter no máximo 2 casas decimais.'],
]);
