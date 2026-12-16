<?php

namespace App\Support\Security;

/**
 * Monta a lista de origens CORS a partir de variáveis de ambiente.
 *
 * Como a API usa `supports_credentials = true`, o curinga "*" faria o
 * fruitcake/php-cors refletir qualquer Origin com credenciais. Por isso o
 * curinga é sempre descartado: só origens explicitamente listadas valem.
 */
final class CorsOrigins
{
    public const WILDCARD = '*';
    public const SEPARATOR = ',';

    /** Ambientes em que, sem configuração, o front de desenvolvimento é liberado. */
    public const LOCAL_ENVIRONMENTS = ['local'];

    /** Origens liberadas por padrão em ambiente local (back-end e ng serve). */
    public const LOCAL_DEFAULT_ORIGINS = ['http://localhost', 'http://localhost:4200'];

    /**
     * Origens exatas. Se a lista estiver vazia, usa a origem de APP_URL e,
     * em ambiente local, também LOCAL_DEFAULT_ORIGINS.
     *
     * @return list<string>
     */
    public static function origins(?string $configured, ?string $appUrl, ?string $environment = null): array
    {
        $origins = array_map(fn (string $origin) => self::normalize($origin), self::split($configured));

        if (count($origins) === 0) {
            $appOrigin = self::originFromUrl($appUrl);
            $origins = $appOrigin === null ? [] : [$appOrigin];

            if (in_array($environment, self::LOCAL_ENVIRONMENTS, true)) {
                $origins = [...$origins, ...self::LOCAL_DEFAULT_ORIGINS];
            }
        }

        return array_values(array_unique(array_filter(
            $origins,
            fn (string $origin) => $origin !== '' && $origin !== self::WILDCARD
        )));
    }

    /**
     * Padrões (regex) de origens, ex.: '#^chrome-extension://[a-p]{32}$#'.
     *
     * @return list<string>
     */
    public static function patterns(?string $configured): array
    {
        return array_values(array_filter(
            self::split($configured),
            fn (string $pattern) => self::isValidRegex($pattern)
        ));
    }

    private static function isValidRegex(string $pattern): bool
    {
        set_error_handler(static fn () => true);
        try {
            return preg_match($pattern, '') !== false;
        } finally {
            restore_error_handler();
        }
    }

    /**
     * @return list<string>
     */
    private static function split(?string $value): array
    {
        if ($value === null || trim($value) === '') {
            return [];
        }

        return array_values(array_filter(
            array_map('trim', explode(self::SEPARATOR, $value)),
            fn (string $item) => $item !== ''
        ));
    }

    private static function normalize(string $origin): string
    {
        return rtrim($origin, '/');
    }

    private static function originFromUrl(?string $url): ?string
    {
        if ($url === null || trim($url) === '') {
            return null;
        }

        $parts = parse_url(trim($url));
        if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return null;
        }

        $port = isset($parts['port']) ? ':' . $parts['port'] : '';

        return strtolower($parts['scheme']) . '://' . strtolower($parts['host']) . $port;
    }
}
