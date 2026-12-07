<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega\DTOs;

/**
 * #2431 RN90-95: linha do bloco Histórico da Entrega.
 */
class HistoricoEntregaLinhaDTO
{
    public function __construct(
        public readonly string $acao,
        public readonly ?string $dataHora,
        public readonly ?string $responsavel,
        public readonly string $justificativa,
    ) {}

    /**
     * Mapeia um registro de status_justificativas (situação da entrega) em uma linha
     * de histórico. A ação Iniciar/Continuar (ambas EM_ANDAMENTO) é distinguida pela
     * justificativa registrada pelo ciclo de vida.
     *
     * @param array{codigo: string, justificativa: ?string, data_hora: ?string, responsavel: ?string} $row
     */
    public static function fromStatus(array $row): self
    {
        return new self(
            acao: self::acaoDoStatus($row['codigo'], $row['justificativa']),
            dataHora: $row['data_hora'],
            responsavel: $row['responsavel'],
            justificativa: ($row['justificativa'] ?? '') !== '' ? (string) $row['justificativa'] : 'Não se aplica',
        );
    }

    private static function acaoDoStatus(string $codigo, ?string $justificativa): string
    {
        return match ($codigo) {
            'EM_ANDAMENTO' => str_starts_with((string) $justificativa, 'Entrega retomada') ? 'Continuar' : 'Iniciar',
            'PAUSADA' => 'Pausar',
            'FINALIZADA' => 'Finalizar',
            'INCLUIDO' => 'Incluir',
            default => $codigo,
        };
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'acao' => $this->acao,
            'data_hora' => $this->dataHora,
            'responsavel' => $this->responsavel,
            'justificativa' => $this->justificativa,
        ];
    }
}
