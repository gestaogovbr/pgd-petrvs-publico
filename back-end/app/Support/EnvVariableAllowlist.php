<?php

declare(strict_types=1);

namespace App\Support;

final class EnvVariableAllowlist
{
    /**
     * Variáveis operacionais não sensíveis que o painel pode ler e alterar.
     * Segredos (APP_KEY, DB_*, MAIL_*, etc.) nunca devem constar aqui.
     *
     * @var list<string>
     */
    private const PERMITIDAS = ['CENTRAL_DOMAINS'];

    public static function permite(string $nome): bool
    {
        return in_array($nome, self::PERMITIDAS, true);
    }

    /**
     * @return list<string>
     */
    public static function nomes(): array
    {
        return self::PERMITIDAS;
    }
}
