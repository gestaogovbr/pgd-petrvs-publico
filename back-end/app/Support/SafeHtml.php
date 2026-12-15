<?php

declare(strict_types=1);

namespace App\Support;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

final class SafeHtml
{
    private const LINK_SCHEMES = ['http', 'https', 'mailto'];
    private const MEDIA_SCHEMES = ['http', 'https'];

    private static ?HtmlSanitizer $sanitizer = null;

    /**
     * Mantém apenas marcação HTML segura (allowlist do Symfony HtmlSanitizer):
     * remove scripts, manipuladores de evento (onerror, onclick...), estilos,
     * iframes/objetos e esquemas perigosos (javascript:, data: em links).
     */
    public static function sanitize(string $html): string
    {
        return trim(self::sanitizer()->sanitize(str_replace("\0", '', $html)));
    }

    private static function sanitizer(): HtmlSanitizer
    {
        return self::$sanitizer ??= new HtmlSanitizer(
            (new HtmlSanitizerConfig())
                ->allowSafeElements()
                ->allowLinkSchemes(self::LINK_SCHEMES)
                ->allowMediaSchemes(self::MEDIA_SCHEMES)
                ->allowRelativeLinks(false)
                ->allowRelativeMedias(false)
                ->forceAttribute('a', 'rel', 'noopener noreferrer')
                ->forceAttribute('a', 'target', '_blank')
        );
    }
}
