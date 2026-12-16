<?php

namespace Tests\Unit\Services;

use App\Services\GoogleService;
use Google\Client;
use Mockery;
use RuntimeException;

const GOOGLE_CLIENT_ID_TESTE = 'cliente-petrvs.apps.googleusercontent.com';

function payloadGoogleValido(array $override = []): array
{
    return array_merge([
        'iss' => 'https://accounts.google.com',
        'aud' => GOOGLE_CLIENT_ID_TESTE,
        'sub' => '1234567890',
        'email' => 'fulano@gov.br',
        'email_verified' => true,
        'name' => 'Fulano',
        'picture' => 'https://exemplo/foto.png',
    ], $override);
}

function googleServiceComRetorno(mixed $retornoVerifyIdToken, string $clientId = GOOGLE_CLIENT_ID_TESTE): GoogleService
{
    $client = Mockery::mock(Client::class);
    $client->shouldReceive('verifyIdToken')->andReturn($retornoVerifyIdToken);

    return new GoogleService(['client_id' => $clientId], $client);
}

describe('GoogleService::verifyToken', function () {

    afterEach(fn () => Mockery::close());

    test('retorna o payload quando o token é válido', function () {
        $resultado = googleServiceComRetorno(payloadGoogleValido())->verifyToken('token');

        expect($resultado)->not->toHaveKey('error')
            ->and($resultado['email'])->toBe('fulano@gov.br');
    });

    test('aceita email_verified como string "true"', function () {
        $resultado = googleServiceComRetorno(payloadGoogleValido(['email_verified' => 'true']))->verifyToken('token');

        expect($resultado)->not->toHaveKey('error');
    });

    test('rejeita token emitido para outro client_id', function () {
        $resultado = googleServiceComRetorno(payloadGoogleValido(['aud' => 'app-do-atacante']))->verifyToken('token');

        expect($resultado)->toHaveKey('error');
    });

    test('rejeita payload sem aud', function () {
        $payload = payloadGoogleValido();
        unset($payload['aud']);

        expect(googleServiceComRetorno($payload)->verifyToken('token'))->toHaveKey('error');
    });

    test('rejeita e-mail não verificado', function (mixed $valor) {
        $resultado = googleServiceComRetorno(payloadGoogleValido(['email_verified' => $valor]))->verifyToken('token');

        expect($resultado)->toHaveKey('error');
    })->with([
        'false' => [false],
        'string false' => ['false'],
        'ausente' => [null],
    ]);

    test('rejeita payload sem e-mail ou sem sub', function (string $campo) {
        $payload = payloadGoogleValido();
        unset($payload[$campo]);

        expect(googleServiceComRetorno($payload)->verifyToken('token'))->toHaveKey('error');
    })->with(['email', 'sub']);

    test('rejeita quando a verificação do Google retorna false', function () {
        expect(googleServiceComRetorno(false)->verifyToken('token'))->toHaveKey('error');
    });

    test('rejeita quando a biblioteca lança exceção', function () {
        $client = Mockery::mock(Client::class);
        $client->shouldReceive('verifyIdToken')->andThrow(new RuntimeException('falha de rede'));
        $service = new GoogleService(['client_id' => GOOGLE_CLIENT_ID_TESTE], $client);

        $resultado = $service->verifyToken('token');

        expect($resultado)->toHaveKey('error')
            ->and($resultado['error'])->not->toContain('falha de rede');
    });

    test('rejeita sem consultar o Google quando o client_id não está configurado', function () {
        $client = Mockery::mock(Client::class);
        $client->shouldNotReceive('verifyIdToken');
        $service = new GoogleService(['client_id' => ''], $client);

        expect($service->verifyToken('token'))->toHaveKey('error');
    });
});
