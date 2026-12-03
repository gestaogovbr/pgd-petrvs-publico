<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega\RegistroExecucao\Dominio;

/**
 * Registro de Execução sem HTTP nem Eloquent. O valor vem pelo realizado OU pelo acumulado.
 */
final class RegistroExecucaoDominio
{
    public const DATA_FORMATO = 'Y-m-d';

    public function __construct(
        public readonly ?string $id,
        public readonly string $periodoInicio,
        public readonly string $periodoFim,
        public readonly ?float $realizadoInformado,
        public readonly ?float $acumuladoInformado,
        public readonly ?string $detalhamento = null,
    ) {}

    public function informadoPeloRealizado(): bool
    {
        return $this->realizadoInformado !== null;
    }

    public function informadoPeloAcumulado(): bool
    {
        return $this->acumuladoInformado !== null;
    }

    public function temDetalhamento(): bool
    {
        return $this->detalhamento !== null && trim($this->detalhamento) !== '';
    }

    /**
     * @return array<string, mixed>
     */
    public function recortar(float $realizadoPeriodo, float $acumulado): array
    {
        return [
            'id' => $this->id,
            'periodo_inicio' => $this->periodoInicio,
            'periodo_fim' => $this->periodoFim,
            'realizado_periodo' => $realizadoPeriodo,
            'acumulado' => $acumulado,
            'detalhamento' => $this->detalhamento,
        ];
    }
}
