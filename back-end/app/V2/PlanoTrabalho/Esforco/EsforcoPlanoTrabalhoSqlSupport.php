<?php

declare(strict_types=1);

namespace App\V2\PlanoTrabalho\Esforco;

use App\Enums\StatusEnum;

/**
 * Suporte de cálculo de esforço do Plano de Trabalho (expressões SQL e regras de
 * agregação). Centraliza a fórmula canônica de esforço — disponível, planejado e
 * executado — ponderada por dias úteis e carga horária diária (CHD) do PT.
 *
 * Consumido por qualquer contexto que exiba esforço de PT (Árvore Institucional,
 * Cadeia de Valor, Planejamento Institucional, Plano de Entregas). O domínio da
 * regra é o Plano de Trabalho; os demais são apenas consumidores.
 */
final class EsforcoPlanoTrabalhoSqlSupport
{
    /** CHD (horas/dia) usada quando o PT não possui carga_horaria informada (= 0). */
    private const CHD_FALLBACK_HORAS = 8;

    /** PTs que contam para esforço planejado (pactuados). */
    private const PT_STATUS_PLANEJADO = [
        StatusEnum::AGUARDANDO_ASSINATURA,
        StatusEnum::ATIVO,
        StatusEnum::CONCLUIDO,
        StatusEnum::AVALIADO,
    ];

    /**
     * Períodos avaliativos (consolidações) cujo esforço executado é contabilizado:
     * a partir de "Aguardando Avaliação" (status CONCLUIDO ou AVALIADO).
     */
    private const PA_STATUS_EXECUCAO_CONTABILIZADA = [
        StatusEnum::CONCLUIDO,
        StatusEnum::AVALIADO,
    ];

    /**
     * Lista de status de PA (consolidações) cujo esforço executado é contabilizado:
     * a partir de "Aguardando Avaliação" (status CONCLUIDO ou AVALIADO).
     *
     * @return list<string>
     */
    public static function paStatusExecucaoContabilizada(): array
    {
        return array_map(static fn (StatusEnum $s): string => $s->value, self::PA_STATUS_EXECUCAO_CONTABILIZADA);
    }

    /**
     * Expressão SQL de dias úteis (segunda a sexta, sem feriados) do período do PT.
     * Equivalente a NETWORKDAYS(pt.data_inicio, pt.data_fim) sem feriados.
     */
    public static function diasPeriodoPtSql(): string
    {
        return self::diasPeriodoSql('pt.data_fim', 'pt.data_inicio');
    }

    /**
     * Expressão SQL de dias úteis (segunda a sexta, sem feriados) entre duas colunas de data.
     */
    public static function diasPeriodoSql(string $dataFim, string $dataInicio): string
    {
        return "(5 * (DATEDIFF({$dataFim}, {$dataInicio}) DIV 7) + SUBSTRING('1234555512344445123333451222234511112345001234550', 7 * WEEKDAY({$dataInicio}) + WEEKDAY({$dataFim}) + 1, 1))";
    }

    /**
     * Expressão SQL da CHD (carga horária diária) do PT, fonte do cálculo de esforço.
     */
    public static function chdPtSql(): string
    {
        $fallback = self::CHD_FALLBACK_HORAS;

        return "COALESCE(NULLIF(pt.carga_horaria, 0), {$fallback})";
    }

    /**
     * Horas de esforço planejado de uma entrega (pte): CHD × dias úteis do PT ×
     * forca_trabalho / 100. Exige os aliases `pte` e `pt` na consulta.
     */
    public static function esforcoPlanejadoHorasSql(): string
    {
        return '(' . self::chdPtSql() . ' * ' . self::diasPeriodoPtSql() . ' * (pte.forca_trabalho / 100.0))';
    }

    /**
     * Horas de esforço executado de uma entrega planejada (pte), somadas por período
     * avaliativo (PA) totalmente preenchido:
     *   Σ_PA ( esforco_executado% / 100 × dias úteis do PA ) × CH diária do PT.
     *
     * O fator por PA (sem CH) vem do join `pte_exec`; a CH é multiplicada aqui pois é
     * constante por PT. Entregas sem execução registrada contribuem com 0.
     */
    public static function esforcoExecutadoHorasSql(): string
    {
        return '(' . self::chdPtSql() . ' * COALESCE(pte_exec.fator_horas, 0))';
    }

    /**
     * JOIN agregado do esforço executado por entrega planejada. Considera apenas PAs
     * (consolidações) a partir de "Aguardando Avaliação" — status CONCLUIDO ou AVALIADO.
     * O filtro por registrado_at é redundante nesse estado (a conclusão do PA exige
     * todas as contribuições registradas), mantido como salvaguarda.
     * Para cada PA elegível, soma esforco_executado% × dias úteis do PA; multiplicar
     * por CH diária (feito fora) resulta nas horas executadas.
     * Expõe o alias `pte_exec` com a coluna `fator_horas`.
     *
     * Desempenho: a tabela derivada tem GROUP BY, então o otimizador não empurra a
     * condição do ON para dentro dela — sem escopo, ela agrega TODAS as contribuições
     * do tenant a cada chamada. Informe `$escopoPteIdsSql` (subconsulta que retorna os
     * ids de planos_trabalhos_entregas relevantes; ver escopoPtePor*Sql) para limitar a
     * agregação. Atenção: os bindings do escopo entram na posição deste JOIN na consulta.
     */
    public static function esforcoExecutadoPteJoinSql(string $escopoPteIdsSql = ''): string
    {
        $diasPeriodoPa = self::diasPeriodoSql('ptc.data_fim', 'ptc.data_inicio');
        $statusElegivel = self::enumListToSqlIn(self::PA_STATUS_EXECUCAO_CONTABILIZADA);
        $escopo = $escopoPteIdsSql !== ''
            ? "AND ptcc.plano_trabalho_entrega_id IN ({$escopoPteIdsSql})"
            : '';

        return "LEFT JOIN (
            SELECT
                ptcc.plano_trabalho_entrega_id,
                SUM((ptcc.esforco_executado / 100.0) * {$diasPeriodoPa}) AS fator_horas
            FROM planos_trabalhos_consolidacoes_contribuicoes ptcc
            INNER JOIN planos_trabalhos_consolidacoes ptc
                ON ptc.id = ptcc.plano_trabalho_consolidacao_id AND ptc.deleted_at IS NULL
            WHERE ptcc.deleted_at IS NULL
              AND ptcc.registrado_at IS NOT NULL
              AND ptc.status IN ({$statusElegivel})
              {$escopo}
            GROUP BY ptcc.plano_trabalho_entrega_id
        ) pte_exec ON pte_exec.plano_trabalho_entrega_id = pte.id";
    }

    /**
     * Escopo para {@see esforcoExecutadoPteJoinSql}: entregas de PT vinculadas às
     * entregas dos Planos de Entregas informados. Consome `$quantidadePlanos` bindings.
     */
    public static function escopoPtePorPlanosEntregaSql(int $quantidadePlanos): string
    {
        $placeholders = implode(', ', array_fill(0, max(1, $quantidadePlanos), '?'));

        return "SELECT pte_esc.id
            FROM planos_trabalhos_entregas pte_esc
            INNER JOIN planos_entregas_entregas pee_esc ON pee_esc.id = pte_esc.plano_entrega_entrega_id
            WHERE pee_esc.plano_entrega_id IN ({$placeholders})";
    }

    /**
     * Escopo para {@see esforcoExecutadoPteJoinSql}: entregas de PT vinculadas a uma
     * Entrega do Plano de Entregas. Consome 1 binding (plano_entrega_entrega_id).
     */
    public static function escopoPtePorEntregaSql(): string
    {
        return 'SELECT pte_esc.id FROM planos_trabalhos_entregas pte_esc WHERE pte_esc.plano_entrega_entrega_id = ?';
    }

    public static function ptStatusPlanejadoIn(): string
    {
        return self::enumListToSqlIn(self::PT_STATUS_PLANEJADO);
    }

    public static function percentual(float $parte, float $total): float
    {
        if ($total <= 0) {
            return 0.0;
        }

        return round(($parte / $total) * 100, 2);
    }

    /**
     * @param list<StatusEnum> $enumList
     */
    private static function enumListToSqlIn(array $enumList): string
    {
        $values = array_map(static fn (StatusEnum $s): string => $s->value, $enumList);

        return "'" . implode("','", $values) . "'";
    }
}
