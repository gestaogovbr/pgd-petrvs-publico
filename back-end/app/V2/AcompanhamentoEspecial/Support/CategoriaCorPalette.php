<?php

declare(strict_types=1);

namespace App\V2\AcompanhamentoEspecial\Support;

use App\V2\AcompanhamentoEspecial\AcompanhamentoEspecialConstantes;

final class CategoriaCorPalette
{
    /**
     * @param list<string> $coresEmUso
     */
    public static function proxima(array $coresEmUso): string
    {
        $emUso = array_map('strtoupper', $coresEmUso);
        foreach (AcompanhamentoEspecialConstantes::PALETA_CORES as $cor) {
            if (! in_array(strtoupper($cor), $emUso, true)) {
                return $cor;
            }
        }

        $indice = count($coresEmUso) % count(AcompanhamentoEspecialConstantes::PALETA_CORES);

        return AcompanhamentoEspecialConstantes::PALETA_CORES[$indice];
    }
}
