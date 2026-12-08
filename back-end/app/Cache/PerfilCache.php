<?php

declare(strict_types=1);

namespace App\Cache;

use Closure;
use Illuminate\Support\Facades\Cache;

/**
 * Camada de cache de alto nível para a tabela de perfis, que muda raramente.
 * As consultas ao banco ficam no repository e chegam aqui como $loader.
 */
class PerfilCache
{
    private const TTL_SECONDS = 3600;
    private const PREFIX_PERFIL = 'perfil:';
    private const PREFIX_NIVEL = 'perfil-nivel:';
    private const PREFIX_CAPACIDADES = 'perfil-capacidades:';

    /**
     * @param Closure(): (array<string, mixed>|null) $loader Retorna os atributos do perfil
     * @return array<string, mixed>|null
     */
    public static function getPerfil(string $perfilId, Closure $loader): ?array
    {
        return Cache::remember(
            self::PREFIX_PERFIL . $perfilId,
            self::TTL_SECONDS,
            $loader,
        );
    }

    /**
     * @param Closure(): (array<string, mixed>|null) $loader Retorna os atributos do perfil
     * @return array<string, mixed>|null
     */
    public static function getPerfilPorNivel(int $nivel, Closure $loader): ?array
    {
        return Cache::remember(
            self::PREFIX_NIVEL . $nivel,
            self::TTL_SECONDS,
            $loader,
        );
    }

    /**
     * @param Closure(): array<int, string> $loader
     * @return string[] Códigos das capacidades do perfil
     */
    public static function getCodigosCapacidades(string $perfilId, Closure $loader): array
    {
        return Cache::remember(
            self::PREFIX_CAPACIDADES . $perfilId,
            self::TTL_SECONDS,
            $loader,
        );
    }

    public static function forgetPerfil(string $perfilId, ?int $nivel = null): void
    {
        Cache::forget(self::PREFIX_PERFIL . $perfilId);
        Cache::forget(self::PREFIX_CAPACIDADES . $perfilId);

        if ($nivel !== null) {
            Cache::forget(self::PREFIX_NIVEL . $nivel);
        }
    }

    public static function forgetCapacidades(string $perfilId): void
    {
        Cache::forget(self::PREFIX_CAPACIDADES . $perfilId);
    }

    public static function invalidarTudo(): void
    {
        app(CacheInvalidator::class)->invalidateByPrefix([
            self::PREFIX_PERFIL,
            self::PREFIX_NIVEL,
            self::PREFIX_CAPACIDADES,
        ]);
    }
}
