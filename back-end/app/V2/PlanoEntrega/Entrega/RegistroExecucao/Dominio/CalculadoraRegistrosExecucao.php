<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega\RegistroExecucao\Dominio;

use App\Exceptions\ValidateException;

/**
 * Recálculo em cadeia dos Registros de Execução: acumulado = soma corrida dos realizados por periodo_fim.
 */
final class CalculadoraRegistrosExecucao
{
    /**
     * @param array<int, RegistroExecucaoDominio> $registros em qualquer ordem
     *
     * @return array<int, array<string, mixed>> ordenados por periodo_fim
     */
    public function recalcular(array $registros): array
    {
        $recalculados = [];
        $acumuladoAnterior = 0.0;

        foreach ($this->ordenarPorPeriodoFim($registros) as $registro) {
            $realizado = $this->resolverRealizado($registro, $acumuladoAnterior);
            $acumulado = $this->arredondar($acumuladoAnterior + $realizado);

            $recalculados[] = $registro->recortar($realizado, $acumulado);
            $acumuladoAnterior = $acumulado;
        }

        return $recalculados;
    }

    /**
     * Soma dos realizados dos outros registros que terminam até o fim do período do registro
     * (ignora o próprio na edição). null quando não há anterior.
     *
     * @param array<int, RegistroExecucaoDominio> $existentes
     */
    public function acumuladoAnterior(RegistroExecucaoDominio $registro, array $existentes): ?float
    {
        $anteriores = array_filter(
            $existentes,
            fn (RegistroExecucaoDominio $outro) => !$this->mesmoRegistro($registro, $outro)
                && $outro->periodoFim <= $registro->periodoFim,
        );

        if ($anteriores === []) {
            return null;
        }

        return $this->arredondar(array_sum(array_map(
            fn (RegistroExecucaoDominio $outro) => (float) $outro->realizadoInformado,
            $anteriores,
        )));
    }

    /**
     * Recorte do registro com o id informado; o registro novo é o único com id null.
     *
     * @param array<int, array<string, mixed>> $recalculados
     *
     * @return array<string, mixed>
     */
    public function recorteDe(array $recalculados, ?string $id): array
    {
        foreach ($recalculados as $recorte) {
            if ($recorte['id'] === $id) {
                return $recorte;
            }
        }

        throw new ValidateException('Não foi possível posicionar o registro na cadeia de execução.');
    }

    /**
     * Mapa id => acumulado dos registros já persistidos, exceto $ignorarId.
     *
     * @param array<int, array<string, mixed>> $recalculados
     *
     * @return array<string, string>
     */
    public function acumuladosPersistidos(array $recalculados, ?string $ignorarId = null): array
    {
        $acumulados = [];

        foreach ($recalculados as $recorte) {
            if ($recorte['id'] === null || $recorte['id'] === $ignorarId) {
                continue;
            }

            $acumulados[$recorte['id']] = (string) $recorte['acumulado'];
        }

        return $acumulados;
    }

    /**
     * @param array<int, array<string, mixed>> $recalculados
     */
    public function acumuladoFinal(array $recalculados): float
    {
        if ($recalculados === []) {
            return 0.0;
        }

        return (float) $recalculados[array_key_last($recalculados)]['acumulado'];
    }

    private function resolverRealizado(RegistroExecucaoDominio $registro, float $acumuladoAnterior): float
    {
        if ($registro->informadoPeloAcumulado()) {
            return $this->arredondar((float) $registro->acumuladoInformado - $acumuladoAnterior);
        }

        return (float) $registro->realizadoInformado;
    }

    private function mesmoRegistro(RegistroExecucaoDominio $registro, RegistroExecucaoDominio $outro): bool
    {
        return $registro->id !== null && $outro->id === $registro->id;
    }

    /**
     * @param array<int, RegistroExecucaoDominio> $registros
     *
     * @return array<int, RegistroExecucaoDominio>
     */
    private function ordenarPorPeriodoFim(array $registros): array
    {
        usort($registros, fn (RegistroExecucaoDominio $a, RegistroExecucaoDominio $b): int =>
            strcmp($a->periodoFim, $b->periodoFim));

        return $registros;
    }

    private function arredondar(float $valor): float
    {
        return round($valor, RegraValorRegistroExecucao::CASAS_DECIMAIS);
    }
}
