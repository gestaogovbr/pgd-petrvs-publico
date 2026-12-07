<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Contribuicao\DTOs;

use App\V2\PlanoEntrega\Contribuicao\Enums\ContribuicaoEscopoEnum;

/**
 * RN25: resultado da autorização de gestão da matriz de contribuições —
 * o plano carregado e o escopo de acesso do usuário logado.
 */
class ContribuicaoEscopoDTO
{
    public function __construct(
        public readonly object $plano,
        public readonly ContribuicaoEscopoEnum $escopo,
    ) {}

    public static function montar(object $plano, ContribuicaoEscopoEnum $escopo): self
    {
        return new self($plano, $escopo);
    }

    public function ehCompleto(): bool
    {
        return $this->escopo === ContribuicaoEscopoEnum::COMPLETO;
    }

    public function ehPropriaColuna(): bool
    {
        return $this->escopo === ContribuicaoEscopoEnum::PROPRIA_COLUNA;
    }
}
