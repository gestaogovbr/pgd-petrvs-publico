<?php

use App\Http\Controllers\UnidadeIntegranteController;
use App\Models\Usuario;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Tests\TestCase;

uses(TestCase::class);

function salvarIntegrantesRequest(array $integrantes = []): Request
{
    return Request::create('/', 'POST', [
        'integrantesConsolidados' => $integrantes ?: [
            [
                'unidade_id' => 'unidade-1',
                'usuario_id' => 'user-2',
                'atribuicoes' => ['COLABORADOR'],
                '_metadata' => ['perfil_id' => 'perfil-6'],
            ],
        ],
    ]);
}

function respostaContem(JsonResponse $response, string $trecho): bool
{
    $payload = json_decode($response->getContent(), true) ?? [];
    return str_contains($payload['error'] ?? '', $trecho);
}

describe('UnidadeIntegranteController::salvarIntegrantes — EPE-04 (capability check)', function () {

    test('usuário SEM MOD_UND_INTG_EDT e SEM MOD_USER_ATRIB recebe erro (JSON de erro)', function () {
        $usuario = Mockery::mock(Usuario::class)->makePartial();
        $usuario->id = 'user-1';
        $usuario->shouldReceive('hasPermissionTo')->andReturnFalse();
        \Illuminate\Support\Facades\Auth::setUser($usuario);

        $response = (new UnidadeIntegranteController())->salvarIntegrantes(salvarIntegrantesRequest());

        expect($response->getStatusCode())->toBe(200)
            ->and(respostaContem($response, 'sem permissão para gerenciar integrações'))->toBeTrue();
    });

    test('usuário COM MOD_UND_INTG_EDT passa do capability check (fluxo da tela de unidade)', function () {
        $usuario = Mockery::mock(Usuario::class)->makePartial();
        $usuario->id = 'user-1';
        $usuario->shouldReceive('hasPermissionTo')->with('MOD_UND_INTG_EDT')->andReturnTrue();
        $usuario->shouldReceive('hasPermissionTo')->with('MOD_USER_ATRIB')->andReturnFalse();
        \Illuminate\Support\Facades\Auth::setUser($usuario);

        // unidade inexistente falha depois (findOrFail), mas NUNCA no capability
        $response = (new UnidadeIntegranteController())->salvarIntegrantes(salvarIntegrantesRequest());

        expect(respostaContem($response, 'sem permissão para gerenciar integrações'))->toBeFalse();
    });

    test('usuário COM apenas MOD_USER_ATRIB passa (fluxo da tela de usuário)', function () {
        $usuario = Mockery::mock(Usuario::class)->makePartial();
        $usuario->id = 'user-1';
        $usuario->shouldReceive('hasPermissionTo')->with('MOD_UND_INTG_EDT')->andReturnFalse();
        $usuario->shouldReceive('hasPermissionTo')->with('MOD_USER_ATRIB')->andReturnTrue();
        \Illuminate\Support\Facades\Auth::setUser($usuario);

        $response = (new UnidadeIntegranteController())->salvarIntegrantes(salvarIntegrantesRequest());

        expect(respostaContem($response, 'sem permissão para gerenciar integrações'))->toBeFalse();
    });

    test('usuário não autenticado recebe erro de capability', function () {
        \App\Support\AuthenticatedUsuario::fakeWithAreasDeTrabalho(fn () => null);

        $response = (new UnidadeIntegranteController())->salvarIntegrantes(salvarIntegrantesRequest());

        expect(respostaContem($response, 'sem permissão para gerenciar integrações'))->toBeTrue();
    });
});
