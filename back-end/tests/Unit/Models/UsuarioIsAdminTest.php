<?php

use App\Models\Usuario;
use Tests\TestCase;

uses(TestCase::class);

describe('Usuario::is_admin (EPE-02)', function () {

    test('is_admin não é preenchível via mass assignment', function () {
        $usuario = new Usuario();

        $usuario->fill([
            'nome' => 'Usuario',
            'email' => 'usuario@example.org',
            'is_admin' => true,
        ]);

        expect($usuario->is_admin)->toBeNull('fill() não deve aplicar is_admin (fora do $fillable)');
        expect($usuario->getFillable())->not->toContain('is_admin');
    });

    test('newInstance (usado pelo repository create) também ignora is_admin', function () {
        $model = new Usuario();

        $instance = $model->newInstance([
            'nome' => 'Usuario',
            'is_admin' => true,
        ]);

        expect($instance->is_admin)->toBeNull('newInstance+fill não deve aplicar is_admin');
    });

    test('setAdminFlag define a flag de administração de forma autorizada', function () {
        $usuario = Mockery::mock(Usuario::class)->makePartial();
        $usuario->shouldReceive('save')->times(2)->andReturnTrue();

        $usuario->setAdminFlag(true);

        expect($usuario->is_admin)->toBeTrue();

        $usuario->setAdminFlag(false);

        expect($usuario->is_admin)->toBeFalse();
    });

    test('canImpersonate reflete a flag setada via setAdminFlag', function () {
        $usuario = Mockery::mock(Usuario::class)->makePartial();
        $usuario->shouldReceive('save')->once()->andReturnTrue();

        expect($usuario->canImpersonate())->toBeFalse();

        $usuario->setAdminFlag(true);

        expect($usuario->canImpersonate())->toBeTrue();
    });

    test('UsuarioAdminSeeder continua compatível: atribuição direta de propriedade funciona', function () {
        $usuario = new Usuario();

        // path server-side confiável (assignment direto ignora fillable)
        $usuario->is_admin = true;

        expect($usuario->is_admin)->toBeTrue();
        expect($usuario->canImpersonate())->toBeTrue();
    });
});
