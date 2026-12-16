<?php

use App\Http\Controllers\LoginController;
use App\Models\Usuario;
use App\Services\FirebaseAuthService;
use App\Services\LoginService;
use Illuminate\Http\Request;
use Tests\TestCase;

uses(TestCase::class);

function loginUserPasswordRequest(string $email, string $password = 'qualquer-senha'): Request
{
    $request = Request::create('/api/login-user-password', 'POST', [
        'entidade' => 'TESTE',
        'email' => $email,
        'password' => $password,
        'device_name' => 'probe-teste',
    ]);

    // o controller usa session()->put("kind") após autenticação bem-sucedida
    $request->setLaravelSession(app('session.store'));

    return $request;
}

function loginControllerWithMockedService($serviceMock): LoginController
{
    return new LoginController($serviceMock);
}

afterEach(function () {
    Mockery::close();
});

describe('LoginController::authenticateApiUserPassword — BE-001 (delegação com Hash::check)', function () {

    test('senha CORRETA: delega ao LoginService e retorna token/entidade/usuario', function () {
        $usuario = Mockery::mock(Usuario::class)->makePartial();
        $usuario->id = 'user-1';

        $service = Mockery::mock(LoginService::class);
        $service->shouldReceive('authenticateApiUserPassword')
            ->once()
            ->withArgs(fn ($creds, $req) => $creds['email'] === 'user@example.org'
                && $creds['password'] === 'senha-correta')
            ->andReturn([
                'token' => 'sanctum-token-abc',
                'entidade' => ['id' => 'ent-1'],
                'usuario' => $usuario,
                'horario_servidor' => '2026-12-14 12:00:00',
            ]);

        $controller = loginControllerWithMockedService($service);
        $response = $controller->authenticateApiUserPassword(
            loginUserPasswordRequest('user@example.org', 'senha-correta'),
            Mockery::mock(FirebaseAuthService::class)
        );

        $payload = json_decode($response->getContent(), true) ?? [];
        expect($payload['token'] ?? '')->toBe('sanctum-token-abc')
            ->and($payload['usuario']['id'] ?? '')->toBe('user-1');
    });

    test('senha ERRADA: service lança Exception e controller retorna LogError sem token', function () {
        $service = Mockery::mock(LoginService::class);
        $service->shouldReceive('authenticateApiUserPassword')
            ->once()
            ->andThrow(new Exception('As credenciais fornecidas são inválidas.'));

        $controller = loginControllerWithMockedService($service);
        $response = $controller->authenticateApiUserPassword(
            loginUserPasswordRequest('user@example.org', 'senha-ERRADA'),
            Mockery::mock(FirebaseAuthService::class)
        );

        $payload = json_decode($response->getContent(), true) ?? [];
        expect($payload['error'] ?? '')->toContain('credenciais')
            ->and($payload)->not->toHaveKey('token');
    });

    test('e-mail inexistente: service lança e controller responde LogError sem token', function () {
        $service = Mockery::mock(LoginService::class);
        $service->shouldReceive('authenticateApiUserPassword')
            ->once()
            ->andThrow(new Exception('As credenciais fornecidas são inválidas.'));

        $controller = loginControllerWithMockedService($service);
        $response = $controller->authenticateApiUserPassword(
            loginUserPasswordRequest('inexistente@example.org'),
            Mockery::mock(FirebaseAuthService::class)
        );

        $payload = json_decode($response->getContent(), true) ?? [];
        expect($payload)->not->toHaveKey('token');
    });

    test('o controller não busca Usuario diretamente nem emite token sem passar pelo service', function () {
        $source = file_get_contents(app_path('Http/Controllers/LoginController.php'));
        $start = strpos($source, 'public function authenticateApiUserPassword');
        $end = strpos($source, 'public function', $start + 10);
        $method = substr($source, $start, $end - $start);

        expect($method)->not->toContain('Usuario::where', 'o controller não deve consultar Usuario direto no fluxo user-password')
            ->and($method)->not->toContain('createToken', 'token deve ser emitido apenas pelo LoginService (com Hash::check)')
            ->and($method)->toContain('loginService->authenticateApiUserPassword');
    });
});
