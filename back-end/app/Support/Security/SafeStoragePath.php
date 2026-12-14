<?php

namespace App\Support\Security;

use App\Exceptions\DataInvalidException;

/**
 * Valida caminhos e nomes de arquivo recebidos do cliente nos endpoints
 * genéricos de upload/remoção de arquivos (ControllerBase/ServiceBase).
 *
 * Impede: travessia de diretório, caminhos absolutos, gravação no disco
 * público servido pelo Apache (storage:link → /storage) e extensões que o
 * servidor web pode executar ou interpretar como conteúdo ativo.
 */
final class SafeStoragePath
{
    public const PUBLIC_DIRECTORY = 'public';

    public const BLOCKED_EXTENSIONS = [
        'php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'phar', 'pht', 'phps',
        'cgi', 'pl', 'py', 'sh', 'asp', 'aspx', 'jsp',
        'htaccess', 'htpasswd', 'html', 'htm', 'xhtml', 'shtml', 'svg', 'svgz', 'js', 'mjs', 'xml',
    ];

    /**
     * @throws DataInvalidException
     */
    public static function assertPath(mixed $path): string
    {
        if (!is_string($path) || $path === '' || str_contains($path, "\0")) {
            throw new DataInvalidException('Caminho de arquivo inválido.');
        }

        $normalized = str_replace('\\', '/', $path);
        $segments = array_values(array_filter(explode('/', $normalized), fn ($segment) => $segment !== '' && $segment !== '.'));

        if (str_starts_with($normalized, '/') || in_array('..', $segments, true)) {
            throw new DataInvalidException('Caminho de arquivo inválido.');
        }

        if (isset($segments[0]) && strtolower($segments[0]) === self::PUBLIC_DIRECTORY) {
            throw new DataInvalidException('Caminho de arquivo não permitido.');
        }

        return $path;
    }

    /**
     * @throws DataInvalidException
     */
    public static function assertFileName(mixed $name): string
    {
        if (
            !is_string($name) || $name === '' || str_contains($name, "\0")
            || $name !== basename(str_replace('\\', '/', $name))
            || $name === '.' || $name === '..' || str_starts_with($name, '.')
        ) {
            throw new DataInvalidException('Nome de arquivo inválido.');
        }

        self::assertExtensionAllowed($name);

        return $name;
    }

    /**
     * @throws DataInvalidException
     */
    public static function assertFilePath(mixed $file): string
    {
        self::assertPath($file);
        self::assertExtensionAllowed(basename(str_replace('\\', '/', $file)));

        return $file;
    }

    /**
     * Verifica todas as extensões do nome (ex.: "a.php.jpg" é bloqueado),
     * pois o Apache pode associar handlers a extensões intermediárias.
     *
     * @throws DataInvalidException
     */
    private static function assertExtensionAllowed(string $name): void
    {
        $parts = array_slice(explode('.', strtolower(rtrim($name, ". "))), 1);
        if (count(array_intersect($parts, self::BLOCKED_EXTENSIONS)) > 0) {
            throw new DataInvalidException('Tipo de arquivo não permitido.');
        }
    }
}
