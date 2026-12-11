<?php

declare(strict_types=1);

namespace App\Traits;

/**
 * Para uso em models Eloquent com SoftDeletes.
 *
 * @method static void saved(\Closure|string $callback)
 * @method static void deleted(\Closure|string $callback)
 * @method static void restored(\Closure|string $callback)
 */
trait InvalidatesPerfilCache
{
    public static function bootInvalidatesPerfilCache(): void
    {
        $invalidar = fn ($instancia) => $instancia->invalidarCachePerfil();

        static::saved($invalidar);
        static::deleted($invalidar);
        static::restored($invalidar);
    }

    abstract public function invalidarCachePerfil(): void;
}
