<?php

use App\Enums\ParticipaPgd;
use App\Enums\PerfilEnum;
use App\Models\Perfil;
use App\Models\Usuario;
use App\Support\VisibilidadePerfilDesenvolvedor;
use Tests\TestCase;

uses(TestCase::class);

function usuarioComNivel(?int $nivel): Usuario
{
    $usuario = new Usuario();
    if ($nivel === null) {
        return $usuario;
    }

    $perfil = new Perfil();
    $perfil->nivel = $nivel;
    $usuario->setRelation('perfil', $perfil);

    return $usuario;
}

test('master e desenvolvedor enxergam usuários de perfil desenvolvedor', function () {
    expect(VisibilidadePerfilDesenvolvedor::podeVer(usuarioComNivel(PerfilEnum::DESENVOLVEDOR->value)))->toBeTrue()
        ->and(VisibilidadePerfilDesenvolvedor::podeVer(usuarioComNivel(PerfilEnum::ADMINISTRADOR_MASTER->value)))->toBeTrue();
});

test('demais perfis e visitante sem perfil não enxergam usuários de perfil desenvolvedor', function () {
    expect(VisibilidadePerfilDesenvolvedor::podeVer(usuarioComNivel(PerfilEnum::ADMINISTRADOR_NEGOCIAL->value)))->toBeFalse()
        ->and(VisibilidadePerfilDesenvolvedor::podeVer(usuarioComNivel(PerfilEnum::UNIDADE->value)))->toBeFalse()
        ->and(VisibilidadePerfilDesenvolvedor::podeVer(usuarioComNivel(PerfilEnum::PARTICIPANTE->value)))->toBeFalse()
        ->and(VisibilidadePerfilDesenvolvedor::podeVer(usuarioComNivel(null)))->toBeFalse()
        ->and(VisibilidadePerfilDesenvolvedor::podeVer(null))->toBeFalse();
});

test('identifica somente o perfil desenvolvedor', function () {
    expect(VisibilidadePerfilDesenvolvedor::ehDesenvolvedor(usuarioComNivel(PerfilEnum::DESENVOLVEDOR->value)))->toBeTrue()
        ->and(VisibilidadePerfilDesenvolvedor::ehDesenvolvedor(usuarioComNivel(PerfilEnum::ADMINISTRADOR_MASTER->value)))->toBeFalse()
        ->and(VisibilidadePerfilDesenvolvedor::ehDesenvolvedor(null))->toBeFalse();
});

test('oculta desenvolvedor que não participa do PGD', function () {
    $desenvolvedor = usuarioComNivel(PerfilEnum::DESENVOLVEDOR->value);
    $desenvolvedor->participa_pgd = ParticipaPgd::NAO->value;
    $participante = usuarioComNivel(PerfilEnum::DESENVOLVEDOR->value);
    $participante->participa_pgd = ParticipaPgd::SIM->value;

    expect(VisibilidadePerfilDesenvolvedor::deveOcultar($desenvolvedor))->toBeTrue()
        ->and(VisibilidadePerfilDesenvolvedor::deveOcultar($participante))->toBeFalse();
});

test('sql de exclusão preserva desenvolvedor participante do PGD', function () {
    $sql = VisibilidadePerfilDesenvolvedor::sqlExclusao('u');

    expect($sql)->toContain('perfil_oculto.nivel = ' . PerfilEnum::DESENVOLVEDOR->value)
        ->and($sql)->toContain('u.perfil_id')
        ->and($sql)->toContain("u.participa_pgd = '" . ParticipaPgd::SIM->value . "'");
});
