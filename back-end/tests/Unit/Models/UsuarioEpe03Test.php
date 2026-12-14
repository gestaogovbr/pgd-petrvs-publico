<?php

use App\Http\Controllers\UsuarioController;
use App\Models\Usuario;
use App\Exceptions\ServerException;
use Illuminate\Http\Request;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function () {
    $this->controller = Mockery::mock(UsuarioController::class)
        ->makePartial()
        ->shouldAllowMockingProtectedMethods();
});

afterEach(function () {
    Mockery::close();
});

function updateJsonRequest(string $id, string $field, $data = ['chave' => 'valor']): Request
{
    return Request::create('/', 'POST', ['id' => $id, 'field' => $field, 'data' => $data]);
}

describe('UsuarioController::checkPermissions UPDATEJSON — EPE-03 (escopo)', function () {

    test('config do PRÓPRIO usuário é permitido sem MOD_USER_EDT (preferências)', function () {
        $usuario = Mockery::mock(Usuario::class)->makePartial();
        $usuario->id = 'user-1';
        $usuario->shouldReceive('hasPermissionTo')->with('MOD_USER_EDT')->andReturnFalse();

        $request = updateJsonRequest('user-1', 'config');

        $this->controller->checkPermissions('UPDATEJSON', $request, null, null, $usuario);

        expect(true)->toBeTrue();
    });

    test('notificacoes do PRÓPRIO usuário é permitido sem MOD_USER_EDT', function () {
        $usuario = Mockery::mock(Usuario::class)->makePartial();
        $usuario->id = 'user-1';
        $usuario->shouldReceive('hasPermissionTo')->with('MOD_USER_EDT')->andReturnFalse();

        $request = updateJsonRequest('user-1', 'notificacoes');

        $this->controller->checkPermissions('UPDATEJSON', $request, null, null, $usuario);

        expect(true)->toBeTrue();
    });

    test('config de TERCEIROS sem MOD_USER_EDT lança ServerException', function () {
        $usuario = Mockery::mock(Usuario::class)->makePartial();
        $usuario->id = 'user-1';
        $usuario->shouldReceive('hasPermissionTo')->with('MOD_USER_EDT')->andReturnFalse();

        $request = updateJsonRequest('user-2', 'config');

        $this->controller->checkPermissions('UPDATEJSON', $request, null, null, $usuario);

        expect(true)->toBeFalse('era esperado ServerException');
    })->throws(ServerException::class, 'Edição não realizada');

    test('config de TERCEIROS COM MOD_USER_EDT é permitido (gestão de usuários)', function () {
        $usuario = Mockery::mock(Usuario::class)->makePartial();
        $usuario->id = 'user-1';
        $usuario->shouldReceive('hasPermissionTo')->with('MOD_USER_EDT')->andReturnTrue();

        $request = updateJsonRequest('user-2', 'config');

        $this->controller->checkPermissions('UPDATEJSON', $request, null, null, $usuario);

        expect(true)->toBeTrue();
    });

    test('perfil_id via update-json é SEMPRE rejeitado (EPE-03: data=null zera o perfil da conta alvo)', function () {
        $usuario = Mockery::mock(Usuario::class)->makePartial();
        $usuario->id = 'user-1';
        $usuario->shouldReceive('hasPermissionTo')->with('MOD_USER_EDT')->andReturnTrue();

        $request = updateJsonRequest('user-2', 'perfil_id', null);

        $this->controller->checkPermissions('UPDATEJSON', $request, null, null, $usuario);

        expect(true)->toBeFalse('era esperado ServerException');
    })->throws(ServerException::class, 'update-json');

    test('texto_complementar_plano (campo de gestão) sem MOD_USER_EDT lança ServerException', function () {
        $usuario = Mockery::mock(Usuario::class)->makePartial();
        $usuario->id = 'user-1';
        $usuario->shouldReceive('hasPermissionTo')->with('MOD_USER_EDT')->andReturnFalse();

        $request = updateJsonRequest('user-1', 'texto_complementar_plano');

        $this->controller->checkPermissions('UPDATEJSON', $request, null, null, $usuario);

        expect(true)->toBeFalse('era esperado ServerException');
    })->throws(ServerException::class, 'Edição não realizada');

    test('perfil_id não está mais no updatable (não passa pelo filtro do ControllerBase::update)', function () {
        $controller = new ReflectionClass(UsuarioController::class);
        $updatable = $controller->getDefaultProperties()['updatable'] ?? [];

        expect($updatable)->not->toContain('perfil_id');
        expect($updatable)->toContain('config');
        expect($updatable)->toContain('notificacoes');
        expect($updatable)->toContain('texto_complementar_plano');
    });
});
