<?php

use App\Http\Controllers\QueueController;
use App\Models\PainelUsuario;
use App\Exceptions\ServerException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

uses(TestCase::class);

function resetQueuesRequest(): Request
{
    return Request::create('/config/resetqueues', 'GET');
}

function painelUser(int $nivel): PainelUsuario
{
    $user = Mockery::mock(PainelUsuario::class)->makePartial();
    $user->nivel = $nivel;
    return $user;
}

describe('QueueController::resetQueues — BE-002 (capability de nível do painel)', function () {

    test('usuário do painel com nivel != 1 lança ServerException e não executa nada', function () {
        Auth::guard('painel')->setUser(painelUser(2));

        // horizon:pause etc. são exec() — se executarem, falham em ambiente
        // sem horizon; garante que nem chegam lá observando a exceção
        $controller = new QueueController();
        $response = $controller->resetQueues(resetQueuesRequest());

        $payload = json_decode($response->getContent(), true) ?? [];
        expect($payload['error'] ?? '')->toContain('Usuário não tem permissão');
    });

    test('usuário não autenticado no guard painel lança ServerException', function () {
        // sem setUser: guard 'painel' não tem usuário autenticado no teste
        Auth::guard('painel')->forgetUser();

        $controller = new QueueController();
        $response = $controller->resetQueues(resetQueuesRequest());

        $payload = json_decode($response->getContent(), true) ?? [];
        expect($payload['error'] ?? '')->toContain('Usuário não tem permissão');
    });

    test('usuário do painel com nivel 1 passa do capability check (executa fluxo)', function () {
        Auth::guard('painel')->setUser(painelUser(1));

        $controller = new QueueController();
        $response = $controller->resetQueues(resetQueuesRequest());

        // Exec() falha no ambiente de teste sem horizon, mas o erro NÃO é
        // de permissão — prova que o capability check passou
        $payload = json_decode($response->getContent(), true) ?? [];
        expect($payload['error'] ?? '')->not->toContain('Usuário não tem permissão');
    });
});

describe('Rota resetqueues — BE-002 (middleware panel)', function () {

    test('a rota config/resetqueues está registrada com middleware api+panel', function () {
        $route = collect(\Illuminate\Support\Facades\Route::getRoutes()->getRoutes())
            ->first(fn ($r) => $r->uri() === 'config/resetqueues');

        expect($route)->not->toBeNull('rota config/resetqueues deve existir');

        $middleware = $route->gatherMiddleware();
        expect($middleware)->toContain('panel')
            ->and($middleware)->toContain('api');
    });
});
