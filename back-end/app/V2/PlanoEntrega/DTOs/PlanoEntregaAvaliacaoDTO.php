<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\DTOs;

/**
 * #2461 RN64/RN65: dados da avaliação do Plano de Entregas exibidos no bloco
 * Avaliação da Tela Específica (nota atribuída, descrição, justificativa,
 * data e avaliador).
 */
class PlanoEntregaAvaliacaoDTO
{
    public function __construct(
        public readonly ?string $nota,
        public readonly ?string $notaDescricao,
        public readonly ?string $justificativa,
        public readonly ?string $dataAvaliacao,
        public readonly ?string $avaliador,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'nota' => $this->nota,
            'nota_descricao' => $this->notaDescricao,
            'justificativa' => $this->justificativa,
            'data_avaliacao' => $this->dataAvaliacao,
            'avaliador' => $this->avaliador,
        ];
    }
}
