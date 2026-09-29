<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega\RegistroExecucao\DTOs;

/**
 * Linha do Histórico dos Registros de Execução (timeline — RN37-40).
 *
 */
class RegistroExecucaoLinhaDTO
{
    public function __construct(
        public readonly string $id,
        public readonly string $dataReferencia,
        public readonly float $valorAtingido,
        public readonly float $percentualAlcance,
        public readonly string $detalhamento,
        public readonly ?string $registradoEm,
        public readonly ?string $responsavel,
        public readonly bool $podeEditarValor,
        public readonly bool $podeEditarDetalhamento,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'data_referencia' => $this->dataReferencia,
            'valor_atingido' => $this->valorAtingido,
            'percentual_alcance' => $this->percentualAlcance,
            'detalhamento' => $this->detalhamento,
            'registrado_em' => $this->registradoEm,
            'responsavel' => $this->responsavel,
            'pode_editar_valor' => $this->podeEditarValor,
            'pode_editar_detalhamento' => $this->podeEditarDetalhamento,
        ];
    }
}
