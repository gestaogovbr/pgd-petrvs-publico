<?php

declare(strict_types=1);

namespace App\Support;

final class PlainText
{
    /**
     * Remove tags HTML/PHP e caracteres NUL de um texto informado pelo usuário.
     * Aplica-se a campos que devem ser exibidos apenas como texto.
     */
    public static function sanitize(string $texto): string
    {
        return trim(strip_tags(str_replace("\0", '', $texto)));
    }
}
