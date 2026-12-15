<?php

namespace App\Support\Security;

use App\Exceptions\DataInvalidException;

/**
 * Valida nomes de campos recebidos do cliente antes de serem interpolados em
 * expressões SQL cruas (DB::raw) pelo construtor genérico de consultas.
 *
 * Aceita apenas identificadores simples, opcionalmente encadeados por ponto
 * (ex.: "nome", "unidade.sigla", "plano_trabalho.usuario.nome").
 */
final class SafeQueryIdentifier
{
    public const PATTERN = '/^[A-Za-z_][A-Za-z0-9_]*(\.[A-Za-z_][A-Za-z0-9_]*)*$/';

    public static function isValid(mixed $identifier): bool
    {
        return is_string($identifier) && preg_match(self::PATTERN, $identifier) === 1;
    }

    /**
     * @throws DataInvalidException
     */
    public static function assert(mixed $identifier): string
    {
        if (!self::isValid($identifier)) {
            throw new DataInvalidException('Campo de consulta inválido.');
        }

        return $identifier;
    }
}
