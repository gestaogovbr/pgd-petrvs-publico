<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\DTOs;

class PlanoEntregaIndicadoresDTO
{
    public function __construct(
        public readonly int $quantidadeEntregas,
        public readonly float $esforcoPlanejado,
        public readonly float $esforcoRealizado,
        public readonly int $quantidadePlanosTrabalhoVinculados,
        public readonly int $quantidadeParticipantes,
        public readonly int $entregasVinculadasPlanejamento,
        public readonly int $entregasVinculadasCadeiaValor,
        public readonly int $entregasVinculadasOutras = 0,
        public readonly int $entregasSemVinculacao = 0,
    ) {}

    public static function vazio(): self
    {
        return new self(
            quantidadeEntregas: 0,
            esforcoPlanejado: 0.0,
            esforcoRealizado: 0.0,
            quantidadePlanosTrabalhoVinculados: 0,
            quantidadeParticipantes: 0,
            entregasVinculadasPlanejamento: 0,
            entregasVinculadasCadeiaValor: 0,
            entregasVinculadasOutras: 0,
            entregasSemVinculacao: 0,
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'quantidade_entregas' => $this->quantidadeEntregas,
            'esforco_planejado' => $this->esforcoPlanejado,
            'esforco_realizado' => $this->esforcoRealizado,
            'quantidade_planos_trabalho_vinculados' => $this->quantidadePlanosTrabalhoVinculados,
            'quantidade_participantes' => $this->quantidadeParticipantes,
            'entregas_vinculadas_planejamento' => $this->entregasVinculadasPlanejamento,
            'entregas_vinculadas_cadeia_valor' => $this->entregasVinculadasCadeiaValor,
            'entregas_vinculadas_outras' => $this->entregasVinculadasOutras,
            'entregas_sem_vinculacao' => $this->entregasSemVinculacao,
        ];
    }
}
