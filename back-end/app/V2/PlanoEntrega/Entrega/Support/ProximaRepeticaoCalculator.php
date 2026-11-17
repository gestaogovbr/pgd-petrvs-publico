<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega\Support;

use App\Enums\RepeticaoUnidade;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Data de início da próxima repetição da meta de uma Entrega com repetição periódica.
 * Mesma regra de ciclos do cadastro (RN36/RN37) e da RepeticaoMetaPolicy do front:
 * período = repeticao_valor × dias da unidade (DIA=1, SEMANA=7, MES=30), total de dias
 * inclusivo, ciclo k começa em data_inicio + (k-1) × período.
 *
 *   - hoje antes do início: retorna data_inicio (1º ciclo);
 *   - entrega iniciada: retorna o início do ciclo seguinte ao atual;
 *   - hoje já no último ciclo, ou dados incompletos/inválidos: null.
 */
final class ProximaRepeticaoCalculator
{
    public static function calcular(
        ?string $dataInicio,
        ?string $dataFim,
        ?int $repeticaoValor,
        ?RepeticaoUnidade $repeticaoUnidade,
        CarbonInterface $hoje,
    ): ?CarbonImmutable {
        if ($dataInicio === null || $dataFim === null || $repeticaoValor === null || $repeticaoUnidade === null) {
            return null;
        }

        if ($repeticaoValor <= 0) {
            return null;
        }

        $inicio = CarbonImmutable::parse($dataInicio)->startOfDay();
        $fim = CarbonImmutable::parse($dataFim)->startOfDay();

        if ($fim->lessThan($inicio)) {
            return null;
        }

        $diasPorPeriodo = $repeticaoValor * $repeticaoUnidade->diasPorUnidade();
        $diasTotais = (int) $fim->diffInDays($inicio) + 1; // RN37: inclusivo
        $numeroPeriodos = intdiv($diasTotais, $diasPorPeriodo);

        $hojeInicio = CarbonImmutable::instance($hoje)->startOfDay();

        if ($hojeInicio->lessThan($inicio)) {
            return $inicio;
        }

        // Hoje está no ciclo intdiv(diasDecorridos, período) + 1; a próxima repetição
        // é o início do ciclo seguinte, se existir.
        $diasDecorridos = (int) $hojeInicio->diffInDays($inicio);
        $proximoCiclo = intdiv($diasDecorridos, $diasPorPeriodo) + 1;

        if ($proximoCiclo <= $numeroPeriodos - 1) {
            return $inicio->addDays($proximoCiclo * $diasPorPeriodo);
        }

        return null;
    }
}
