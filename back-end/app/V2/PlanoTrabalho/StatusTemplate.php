<?php

declare(strict_types=1);

namespace App\V2\PlanoTrabalho;

use App\Enums\StatusEnum;
use App\Models\PlanoTrabalho;
use App\V2\StatusService;

/**
 * Transições de status do Plano de Trabalho, semânticas por caso de negócio.
 *
 * Cada método nomeia o evento que ocorre e embute a justificativa, delegando a
 * gravação (histórico + atualização do status) ao StatusService. Mantém um único
 * padrão de transição de status entre os módulos (PT, PE, Entrega).
 */
class StatusTemplate
{
    public static function concluirPTPorAvaliacoes(PlanoTrabalho $planoTrabalho): void
    {
        self::statusService()->atualizaStatus(
            $planoTrabalho,
            StatusEnum::CONCLUIDO->value,
            'Plano de Trabalho concluído: todos os períodos avaliativos foram avaliados.',
        );
    }

    public static function reabrirPTPorAvaliacoes(PlanoTrabalho $planoTrabalho): void
    {
        self::statusService()->atualizaStatus(
            $planoTrabalho,
            StatusEnum::ATIVO->value,
            'Plano de Trabalho reaberto: um período avaliativo deixou de estar avaliado.',
        );
    }

    public static function concluirPTPorDispensa(PlanoTrabalho $planoTrabalho, string $afastamentoId): void
    {
        self::statusService()->atualizaStatus(
            $planoTrabalho,
            StatusEnum::CONCLUIDO->value,
            "Plano de Trabalho concluído: a ocorrência {$afastamentoId} dispensou os períodos avaliativos."
        );
    }

    public static function reabrirPTConcluidoPorDispensa(PlanoTrabalho $planoTrabalho, string $afastamentoId): void
    {
        self::statusService()->atualizaStatus(
            $planoTrabalho,
            StatusEnum::ATIVO->value,
            "Plano de Trabalho reativado: os períodos dispensados pela ocorrência {$afastamentoId} deixaram de sê-lo, devido à sua edição ou remoção do sistema."
        );
    }

    private static function statusService(): StatusService
    {
        return app(StatusService::class);
    }
}
