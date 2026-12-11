<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega\DTOs;

/**
 * #2676 RN13-RN17: um Registro de Execução Individual apresentado na modal.
 *
 * Primeira linha do bloco: participante + ID do PT + período do PT + período
 * avaliativo + esforço planejado + esforço realizado. Segunda linha: o conteúdo
 * do registro. O esforço planejado é nulo quando a contribuição foi executada sem
 * uma entrega de planejamento de origem (exibido como "-" no front).
 */
class RegistroExecucaoIndividualLinhaDTO
{
    public function __construct(
        public readonly string $id,
        public readonly string $participante,
        public readonly string $planoTrabalhoId,
        public readonly int $planoTrabalhoNumero,
        public readonly ?string $planoTrabalhoInicio,
        public readonly ?string $planoTrabalhoFim,
        public readonly ?string $periodoInicio,
        public readonly ?string $periodoFim,
        public readonly ?float $esforcoPlanejado,
        public readonly float $esforcoRealizado,
        public readonly ?string $conteudo,
        public readonly ?string $registradoAt,
    ) {}

    /**
     * @param array<string, mixed> $row
     */
    public static function fromArray(array $row): self
    {
        return new self(
            id: (string) $row['id'],
            participante: (string) $row['participante'],
            planoTrabalhoId: (string) $row['plano_trabalho_id'],
            planoTrabalhoNumero: (int) $row['plano_trabalho_numero'],
            planoTrabalhoInicio: $row['pt_data_inicio'] ?? null,
            planoTrabalhoFim: $row['pt_data_fim'] ?? null,
            periodoInicio: $row['periodo_inicio'] ?? null,
            periodoFim: $row['periodo_fim'] ?? null,
            esforcoPlanejado: $row['esforco_planejado'] !== null ? (float) $row['esforco_planejado'] : null,
            esforcoRealizado: (float) $row['esforco_realizado'],
            conteudo: $row['conteudo'] ?? null,
            registradoAt: $row['registrado_at'] ?? null,
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'participante' => $this->participante,
            'plano_trabalho_id' => $this->planoTrabalhoId,
            'plano_trabalho_numero' => $this->planoTrabalhoNumero,
            'plano_trabalho_inicio' => $this->planoTrabalhoInicio,
            'plano_trabalho_fim' => $this->planoTrabalhoFim,
            'periodo_inicio' => $this->periodoInicio,
            'periodo_fim' => $this->periodoFim,
            'esforco_planejado' => $this->esforcoPlanejado,
            'esforco_realizado' => $this->esforcoRealizado,
            'conteudo' => $this->conteudo,
            'registrado_at' => $this->registradoAt,
        ];
    }
}
