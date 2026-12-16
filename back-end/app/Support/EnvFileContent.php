<?php

declare(strict_types=1);

namespace App\Support;

use InvalidArgumentException;

/**
 * Edita o conteúdo de um arquivo .env em memória, sem acessar o disco.
 *
 * Usado pelo EnvController (painel) para impedir a injeção de novas variáveis
 * no .env por meio de quebras de linha no valor ou de metacaracteres de regex na chave.
 */
final class EnvFileContent
{
    private const CHAVE_VALIDA = '/^[A-Za-z_][A-Za-z0-9_]*$/';
    private const QUEBRA_DE_LINHA = '/[\r\n\0]/';

    /**
     * Atualiza a variável $chave com $valor ou a acrescenta ao final quando não existe.
     *
     * @param string $conteudo Conteúdo atual do .env
     * @param string $chave    Nome da variável: [A-Za-z_][A-Za-z0-9_]*
     * @param string $valor    Valor em uma única linha (sem \r, \n ou \0)
     * @return string Novo conteúdo do .env
     *
     * @throws InvalidArgumentException Quando a chave ou o valor são inválidos
     */
    public static function upsert(string $conteudo, string $chave, string $valor): string
    {
        self::validar($chave, $valor);

        $linha = "{$chave}={$valor}";
        $padrao = '/^' . preg_quote($chave, '/') . '=.*/m';

        if (preg_match($padrao, $conteudo) === 1) {
            return preg_replace_callback($padrao, static fn (): string => $linha, $conteudo);
        }

        return $conteudo . "\n{$linha}\n";
    }

    private static function validar(string $chave, string $valor): void
    {
        if (preg_match(self::CHAVE_VALIDA, $chave) !== 1) {
            throw new InvalidArgumentException('Nome de variável de ambiente inválido.');
        }

        if (preg_match(self::QUEBRA_DE_LINHA, $valor) === 1) {
            throw new InvalidArgumentException('O valor não pode conter quebras de linha.');
        }
    }
}
