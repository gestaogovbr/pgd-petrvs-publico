<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega;

use App\Enums\PlanoEntregaStatus;

/**
 * Máquina de estados do Plano de Entregas (ciclo-de-vida.md RN95-RN97).
 *
 * Mapeamento entre os rótulos da especificação e os valores persistidos (enum):
 * Rascunho=INCLUIDO, Aguardando Homologação=HOMOLOGANDO, Em execução=ATIVO,
 * Aguardando Avaliação=CONCLUIDO, Avaliado=AVALIADO. Suspenso/Cancelado são
 * mantidos apenas em planos legados (RN98-RN100).
 */
class PlanoEntregaStatusPolicy
{
    /**
     * Transições válidas entre status principais.
     *
     * @var array<string, list<string>>
     */
    private const TRANSICOES = [
        'INCLUIDO' => ['HOMOLOGANDO', 'ATIVO'],
        'HOMOLOGANDO' => ['INCLUIDO', 'ATIVO'],
        'ATIVO' => ['CONCLUIDO'],
        'CONCLUIDO' => ['ATIVO', 'AVALIADO'],
        'AVALIADO' => ['CONCLUIDO'],
    ];

    /**
     * Rótulos de exibição dos status.
     *
     * @var array<string, string>
     */
    private const LABELS = [
        'INCLUIDO' => 'Rascunho',
        'HOMOLOGANDO' => 'Aguardando Homologação',
        'ATIVO' => 'Em Execução',
        'CONCLUIDO' => 'Aguardando Avaliação',
        'AVALIADO' => 'Avaliado',
        'SUSPENSO' => 'Suspenso',
        'CANCELADO' => 'Cancelado',
    ];

    public function podeTransicionar(string $de, string $para): bool
    {
        return in_array($para, self::TRANSICOES[$de] ?? [], true);
    }

    public function label(string $status): string
    {
        return self::LABELS[$status] ?? $status;
    }

    public function isRascunho(string $status): bool
    {
        return $status === PlanoEntregaStatus::INCLUIDO->value;
    }

    public function isAguardandoHomologacao(string $status): bool
    {
        return $status === PlanoEntregaStatus::HOMOLOGANDO->value;
    }

    public function isEmExecucao(string $status): bool
    {
        return $status === PlanoEntregaStatus::ATIVO->value;
    }

    /** Aguardando Avaliação corresponde ao status persistido CONCLUIDO. */
    public function isAguardandoAvaliacao(string $status): bool
    {
        return $status === PlanoEntregaStatus::CONCLUIDO->value;
    }

    public function isAvaliado(string $status): bool
    {
        return $status === PlanoEntregaStatus::AVALIADO->value;
    }
}
