<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\DTOs;

/**
 * Dados do Plano de Entregas que existiam na v1 e não são tratados pelas telas v2
 * (Planejamento Institucional, Cadeia de Valor, plano superior e criador).
 * Exibidos somente para planos criados na v1.
 */
class PlanoEntregaLegadoDTO
{
    public function __construct(
        public readonly ?string $planejamentoNome,
        public readonly ?string $cadeiaValorNome,
        public readonly ?int $planoSuperiorNumero,
        public readonly ?string $planoSuperiorNome,
        public readonly ?string $criadorNome,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'planejamento_nome' => $this->planejamentoNome,
            'cadeia_valor_nome' => $this->cadeiaValorNome,
            'plano_superior_numero' => $this->planoSuperiorNumero,
            'plano_superior_nome' => $this->planoSuperiorNome,
            'criador_nome' => $this->criadorNome,
        ];
    }
}
