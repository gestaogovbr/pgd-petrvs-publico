<?php

declare(strict_types=1);

namespace App\V2\RelatorioEntrega\Support;

use App\V2\PlanoEntrega\Entrega\Support\MetaValorHelper;

final class RelatorioEntregaMetaHelper
{
    /**
     * Extrai valor numérico absoluto da meta ou realizado conforme tipo de indicador.
     */
    public static function valorNumericoAbsoluto(mixed $jsonValue, ?string $tipoIndicador): float
    {
        $data = self::normalizarJsonMeta($jsonValue);

        return MetaValorHelper::valorAbsoluto($data, $tipoIndicador);
    }

    /**
     * Valor absoluto da meta/realizado do registro de execução mais recente.
     */
    public static function valorAbsolutoRegistroExecucao(
        mixed $jsonValue,
        ?string $tipoIndicador,
        bool $temRegistroExecucao,
    ): float {
        if (! $temRegistroExecucao) {
            return 0.0;
        }

        return self::valorNumericoAbsoluto($jsonValue, $tipoIndicador);
    }

    /**
     * Planejado/Alcançado do relatório: progresso mais recente; sem registro, meta do cadastro.
     */
    public static function valorMetaRelatorio(
        mixed $progressoJson,
        mixed $cadastroJson,
        ?string $tipoIndicador,
        bool $temRegistroExecucao,
    ): float {
        if ($temRegistroExecucao) {
            return self::valorNumericoAbsoluto($progressoJson, $tipoIndicador);
        }

        return self::valorNumericoAbsoluto($cadastroJson, $tipoIndicador);
    }

    /**
     * Alcançado = valor absoluto do realizado no registro de execução; 0 sem registro.
     */
    public static function valorAlcancado(mixed $realizadoJson, ?string $tipoIndicador, bool $temRegistroExecucao): float
    {
        return self::valorAbsolutoRegistroExecucao($realizadoJson, $tipoIndicador, $temRegistroExecucao);
    }

    /**
     * RN19.2 — Percentual de Alcance = (Valor Planejado / Valor Realizado) x 100.
     */
    public static function valorPercentualAlcance(float $planejado, float $realizado): float
    {
        if ($realizado <= 0.0) {
            return 0.0;
        }

        return round($planejado / $realizado * 100.0, 2);
    }

    /** @return array<string, mixed>|null */
    private static function normalizarJsonMeta(mixed $jsonValue): ?array
    {
        if ($jsonValue === null || $jsonValue === '') {
            return null;
        }

        $data = is_string($jsonValue) ? json_decode($jsonValue, true) : $jsonValue;

        if (is_string($data)) {
            $data = json_decode($data, true);
        }

        if (is_object($data)) {
            $data = (array) $data;
        }

        return is_array($data) ? $data : null;
    }
}
