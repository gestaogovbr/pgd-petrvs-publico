<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega\Support;

/**
 * Extrai o valor numérico absoluto de um `meta`/`realizado` conforme o
 * `tipo_indicador` da Entrega (QUANTIDADE, VALOR, PORCENTAGEM).
 *
 * Entregas criadas na v2 são sempre QUANTIDADE; planos legados (v1) podem ser de
 * outros tipos, por isso a chave do JSON varia (quantitativo/valor/porcentagem).
 */
final class MetaValorHelper
{
    /** tipo_indicador do catálogo sem valor numérico. */
    public const TIPO_QUALITATIVO = 'QUALITATIVO';

    /**
     * @param array<string, mixed>|null $dados conteúdo do JSON meta/realizado já decodificado
     */
    public static function valorAbsoluto(?array $dados, ?string $tipoIndicador): float
    {
        if ($dados === null) {
            return 0.0;
        }

        return (float) ($dados[self::chaveValor($tipoIndicador)] ?? 0);
    }

    /** Chave do JSON meta/realizado correspondente ao tipo_indicador. */
    public static function chaveValor(?string $tipoIndicador): string
    {
        return match ($tipoIndicador) {
            'PORCENTAGEM' => 'porcentagem',
            'VALOR' => 'valor',
            default => 'quantitativo', // QUANTIDADE (padrão v2)
        };
    }
}
