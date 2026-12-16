<?php

use App\Models\Perfil;
use App\Models\Usuario;
use App\Repository\PerfilRepository;
use App\Services\UsuarioService;
use Illuminate\Support\Facades\Auth;
use Mockery\LegacyMockInterface;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function () {
    // PerfilRepository mockado: find() e findByNivel() devolvem perfis in-memory (sem banco)
    $this->perfilRepository = Mockery::mock(PerfilRepository::class);
    $this->app->instance(PerfilRepository::class, $this->perfilRepository);

    $this->perfilColaborador = new Perfil(['nivel' => 6]);
    $this->perfilColaborador->id = 'perfil-colaborador';
    $this->perfilAdminMaster = new Perfil(['nivel' => 1]);
    $this->perfilAdminMaster->id = 'perfil-admin-master';
    $this->perfilDesenvolvedor = new Perfil(['nivel' => 0]);
    $this->perfilDesenvolvedor->id = 'perfil-desenvolvedor';
    $this->perfilConsulta = new Perfil(['nivel' => 7]);
    $this->perfilConsulta->id = 'perfil-consulta';

    $this->perfilRepository->shouldReceive('find')
        ->andReturnUsing(fn ($id) => match ($id) {
            'perfil-colaborador' => $this->perfilColaborador,
            'perfil-admin-master' => $this->perfilAdminMaster,
            'perfil-desenvolvedor' => $this->perfilDesenvolvedor,
            'perfil-consulta' => $this->perfilConsulta,
            default => null,
        });

    $this->perfilRepository->shouldReceive('findByNivel')
        ->with(0)
        ->andReturn($this->perfilDesenvolvedor);

    // Service com getById/getByIdHash bypassados (validarPerfil só consulta
    // perfilAtual quando data['id'] está presente; os testes de auto-promoção
    // não passam id)
    $this->service = Mockery::mock(UsuarioService::class, [])->makePartial()
        ->shouldAllowMockingProtectedMethods();
    $this->service->shouldReceive('getById')->andReturn(null);
});

afterEach(function () {
    Auth::logout();
    Mockery::close();
});

describe('validarPerfil — EPE-01 (exceção do nível 6 removida)', function () {

    test('colaborador (nivel 6) NÃO consegue atribuir Admin Master (nivel 1) a si', function () {
        $usuario = Mockery::mock(Usuario::class)->makePartial();
        $usuario->perfil = $this->perfilColaborador;
        $usuario->shouldReceive('hasPermissionTo')->andReturn(true);
        Auth::setUser($usuario);

        $this->service->validarPerfil([
            'perfil_id' => 'perfil-admin-master',
        ]);

        expect(true)->toBeFalse('era esperado ServerException impedindo a auto-promoção');
    })->throws(App\Exceptions\ServerException::class, 'superior ao do usuário logado');

    test('colaborador consegue atribuir perfil de MESMO nível ou inferior (6/7) — fluxo legítimo continua', function () {
        $usuario = Mockery::mock(Usuario::class)->makePartial();
        $usuario->perfil = $this->perfilColaborador;
        Auth::setUser($usuario);

        $this->service->validarPerfil(['perfil_id' => 'perfil-consulta']);

        expect($this->perfilConsulta->nivel)->toBe(7);
    });

    test('administrador (nivel 1) também é bloqueado de atribuir Desenvolvedor (nivel 0)', function () {
        $usuario = Mockery::mock(Usuario::class)->makePartial();
        $usuario->perfil = $this->perfilAdminMaster;
        Auth::setUser($usuario);

        // isLoggedUserADeveloper() consulta o perfil do autenticado
        $this->service->shouldReceive('isLoggedUserADeveloper')->andReturn(false);

        $this->service->validarPerfil([
            'perfil_id' => 'perfil-desenvolvedor',
        ]);

        expect(true)->toBeFalse('era esperado ServerException impedindo nivel 1 -> 0');
    })->throws(App\Exceptions\ServerException::class);

    test('sem perfil_id no payload, validação retorna sem erro', function () {
        $usuario = Mockery::mock(Usuario::class)->makePartial();
        $usuario->perfil = $this->perfilColaborador;
        Auth::setUser($usuario);

        $this->service->validarPerfil([]);

        expect(true)->toBeTrue();
    });
});

describe('UsuarioController::checkPermissions — EPE-01 (case UPDATE/UPDATEJSON)', function () {

    test('UPDATE exige MOD_USER_EDT: sem a capacidade lança ServerException', function () {
        $usuario = Mockery::mock(Usuario::class)->makePartial();
        $usuario->shouldReceive('hasPermissionTo')->with('MOD_USER_EDT')->andReturnFalse();

        $controller = Mockery::mock(App\Http\Controllers\UsuarioController::class)
            ->makePartial()
            ->shouldAllowMockingProtectedMethods();

        $controller->checkPermissions('UPDATE', request(), null, null, $usuario);

        expect(true)->toBeFalse('era esperado ServerException por falta de MOD_USER_EDT');
    })->throws(App\Exceptions\ServerException::class, 'Edição não realizada');

    test('UPDATEJSON exige MOD_USER_EDT: sem a capacidade lança ServerException', function () {
        $usuario = Mockery::mock(Usuario::class)->makePartial();
        $usuario->shouldReceive('hasPermissionTo')->with('MOD_USER_EDT')->andReturnFalse();

        $controller = Mockery::mock(App\Http\Controllers\UsuarioController::class)
            ->makePartial()
            ->shouldAllowMockingProtectedMethods();

        $controller->checkPermissions('UPDATEJSON', request(), null, null, $usuario);

        expect(true)->toBeFalse('era esperado ServerException por falta de MOD_USER_EDT');
    })->throws(App\Exceptions\ServerException::class, 'Edição não realizada');

    test('UPDATE com MOD_USER_EDT passa sem exceção', function () {
        $usuario = Mockery::mock(Usuario::class)->makePartial();
        $usuario->shouldReceive('hasPermissionTo')->with('MOD_USER_EDT')->andReturnTrue();

        $controller = Mockery::mock(App\Http\Controllers\UsuarioController::class)
            ->makePartial()
            ->shouldAllowMockingProtectedMethods();

        $controller->checkPermissions('UPDATE', request(), null, null, $usuario);

        expect(true)->toBeTrue();
    });
});
