<?php

namespace App\Enums;

/**
 * Tipos de meta cadastráveis no fluxo v2 (RN24-A).
 *
 * Funciona como allow-list: apenas QUANTIDADE e PORCENTAGEM podem ser cadastrados.
 * Os valores correspondem ao `tipo_indicador` da Entrega do catálogo, mantendo a
 * fonte da verdade do tipo no catálogo (como na v1), mas restrita a estes dois.
 */
enum TipoMeta: string
{
    case QUANTIDADE = 'QUANTIDADE';
    case PORCENTAGEM = 'PORCENTAGEM';

    public function label(): string
    {
        return match ($this) {
            self::QUANTIDADE => 'Quantidade',
            self::PORCENTAGEM => 'Percentual',
        };
    }

    /**
     * Sub-chave do JSON `meta`/`realizado` correspondente ao tipo (RN24-B).
     */
    public function chaveValor(): string
    {
        return match ($this) {
            self::QUANTIDADE => 'quantitativo',
            self::PORCENTAGEM => 'porcentagem',
        };
    }
}
