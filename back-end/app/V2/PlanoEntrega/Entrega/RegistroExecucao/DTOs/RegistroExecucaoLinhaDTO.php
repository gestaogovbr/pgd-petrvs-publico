<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega\RegistroExecucao\DTOs;

/** Linha do Histórico dos Registros de Execução. */
class RegistroExecucaoLinhaDTO
{
    public function __construct(
        public readonly string $id,
        public readonly string $periodoInicio,
        public readonly string $periodoFim,
        public readonly float $realizadoPeriodo,
        public readonly float $acumulado,
        public readonly ?string $detalhamento,
        public readonly ?string $registradoEm,
        public readonly ?string $responsavel,
        /** Mesmo valor para editar e excluir: ambos exigem gestão e status vigentes. */
        public readonly bool $podeGerir,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'periodo_inicio' => $this->periodoInicio,
            'periodo_fim' => $this->periodoFim,
            'realizado_periodo' => $this->realizadoPeriodo,
            'acumulado' => $this->acumulado,
            'detalhamento' => $this->detalhamento,
            'registrado_em' => $this->registradoEm,
            'responsavel' => $this->responsavel,
            'pode_gerir' => $this->podeGerir,
        ];
    }
}
