<?php

declare(strict_types=1);

namespace App\V2\ArvoreInstitucional;

use App\Enums\StatusEnum;

/**
 * Regras de exibição (visibilidade) de esforço no painel lateral / modal de entregas
 * da Árvore Institucional, conforme o status do Plano de Entregas.
 *
 * O cálculo de esforço em si (horas, dias úteis, CHD, executado por período) vive em
 * {@see \App\V2\PlanoTrabalho\Esforco\EsforcoPlanoTrabalhoSqlSupport}.
 */
final class ArvoreInstitucionalEsforcoSupport
{
    /** PEs aguardando homologação (não exibem esforço planejado/executado). */
    private const PE_STATUS_AGUARDANDO_HOMOLOGACAO = [
        StatusEnum::INCLUIDO,
        StatusEnum::HOMOLOGANDO,
    ];

    /** PEs em execução (exibem esforço planejado). */
    private const PE_STATUS_EM_EXECUCAO = [
        StatusEnum::ATIVO,
        StatusEnum::CONCLUIDO,
        StatusEnum::AVALIADO,
    ];

    /** PEs concluídos (exibem esforço executado). */
    private const PE_STATUS_CONCLUIDO = [
        StatusEnum::CONCLUIDO,
        StatusEnum::AVALIADO,
    ];

    /**
     * @return array{mostrar_disponivel: bool, mostrar_planejado: bool, mostrar_executado: bool}
     */
    public static function visibilidadeEsforco(string $peStatus, bool $temPtPactuado, bool $temExecucaoRegistrada): array
    {
        $aguardandoHomologacao = self::statusIn($peStatus, self::PE_STATUS_AGUARDANDO_HOMOLOGACAO);
        $emExecucao = self::statusIn($peStatus, self::PE_STATUS_EM_EXECUCAO);
        $peConcluido = self::statusIn($peStatus, self::PE_STATUS_CONCLUIDO);

        return [
            'mostrar_disponivel' => true,
            'mostrar_planejado' => !$aguardandoHomologacao && $emExecucao && $temPtPactuado,
            'mostrar_executado' => !$aguardandoHomologacao && ($peConcluido || $temExecucaoRegistrada),
        ];
    }

    /**
     * @param list<StatusEnum> $enumList
     */
    private static function statusIn(string $status, array $enumList): bool
    {
        $values = array_map(static fn (StatusEnum $s): string => $s->value, $enumList);

        return in_array($status, $values, true);
    }
}
