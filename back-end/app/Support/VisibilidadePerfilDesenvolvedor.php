<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\ParticipaPgd;
use App\Enums\PerfilEnum;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;

/**
 * Perfil Desenvolvedor que não participa do PGD fica fora das contagens.
 * Em listagens e selects, esse mesmo grupo só aparece para Perfil Desenvolvedor
 * ou Perfil Administrador Master. Quem participa do PGD permanece visível e contabilizado.
 */
class VisibilidadePerfilDesenvolvedor
{
    public static function podeVer(?Usuario $viewer): bool
    {
        $nivel = $viewer?->perfil?->nivel;
        if ($nivel === null) {
            return false;
        }

        return in_array((int) $nivel, [
            PerfilEnum::DESENVOLVEDOR->value,
            PerfilEnum::ADMINISTRADOR_MASTER->value,
        ], true);
    }

    public static function ehDesenvolvedor(?Usuario $usuario): bool
    {
        $nivel = $usuario?->perfil?->nivel;
        if ($nivel === null) {
            return false;
        }

        return (int) $nivel === PerfilEnum::DESENVOLVEDOR->value;
    }

    public static function deveOcultar(?Usuario $usuario): bool
    {
        return self::ehDesenvolvedor($usuario) && !self::participaDoPgd($usuario);
    }

    public static function participaDoPgd(?Usuario $usuario): bool
    {
        return $usuario?->participa_pgd === ParticipaPgd::SIM->value;
    }

    /**
     * @param Builder<Usuario> $query
     * @return Builder<Usuario>
     */
    public static function aplicarEmListagem(Builder $query, ?Usuario $viewer): Builder
    {
        if (self::podeVer($viewer)) {
            return $query;
        }

        return $query->semPerfilDesenvolvedor();
    }

    /**
     * Fragmento SQL para consultas que não passam pelo Eloquent.
     * O alias precisa ser um identificador já presente na query.
     */
    public static function sqlExclusao(string $usuarioAlias = 'u'): string
    {
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $usuarioAlias)) {
            throw new InvalidArgumentException('Alias de usuário inválido para exclusão de perfil desenvolvedor.');
        }

        $nivel = PerfilEnum::DESENVOLVEDOR->value;
        $participa = ParticipaPgd::SIM->value;

        return <<<SQL
            AND (
                {$usuarioAlias}.participa_pgd = '{$participa}'
                OR NOT EXISTS (
                    SELECT 1
                    FROM perfis perfil_oculto
                    WHERE perfil_oculto.id = {$usuarioAlias}.perfil_id
                      AND perfil_oculto.nivel = {$nivel}
                      AND perfil_oculto.deleted_at IS NULL
                )
            )
        SQL;
    }
}
