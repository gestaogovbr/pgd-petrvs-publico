<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega\RegistroExecucao\Validators;

use App\Enums\TipoMeta;
use App\Exceptions\ValidateException;
use App\V2\PlanoEntrega\Entrega\RegistroExecucao\Dominio\RegistroExecucaoDominio;
use App\V2\PlanoEntrega\Entrega\RegistroExecucao\Dominio\RegraValorRegistroExecucao;

/**
 * Valor do registro novo ou editado; os posteriores são recalculados, mas não revalidados.
 * A cadeia pode conter negativos legados (importados pelo migrador); registros
 * cadastrados/editados nesta versão jamais podem ser negativos.
 */
final class RegistroExecucaoValorValidator
{
    public const MSG_ACUMULADO_MENOR = 'O valor inserido deve ser maior que o anterior.';
    public const MSG_NEGATIVO = 'O valor inserido não pode ser negativo.';

    public function validar(
        RegistroExecucaoDominio $registro,
        ?TipoMeta $tipoMeta,
        ?float $acumuladoAnterior,
    ): void {
        $this->validarEntradaUnica($registro);

        $valor = (float) ($registro->realizadoInformado ?? $registro->acumuladoInformado);

        $this->validarCasasDecimais($valor);
        $this->validarLimite($valor, $tipoMeta);
        $this->validarEntradaNaoNegativa($registro, $valor);
        $this->validarCadeiaAcumulado($registro, $acumuladoAnterior);

        $realizado = $this->resolverRealizado($registro, $acumuladoAnterior ?? 0.0);

        $this->validarNaoNegativo($realizado);
        $this->validarDetalhamento($registro, $realizado);
    }

    private function validarEntradaUnica(RegistroExecucaoDominio $registro): void
    {
        if ($registro->informadoPeloRealizado() === $registro->informadoPeloAcumulado()) {
            throw new ValidateException('Informe o valor do registro pelo realizado do período ou pelo acumulado, mas não pelos dois.');
        }
    }

    private function validarCasasDecimais(float $valor): void
    {
        if (round($valor, RegraValorRegistroExecucao::CASAS_DECIMAIS) !== $valor) {
            throw new ValidateException(sprintf(
                'O valor inserido deve ter no máximo %d casas decimais.',
                RegraValorRegistroExecucao::CASAS_DECIMAIS,
            ));
        }
    }

    private function validarLimite(float $valor, ?TipoMeta $tipoMeta): void
    {
        $limite = $tipoMeta === TipoMeta::PORCENTAGEM
            ? RegraValorRegistroExecucao::VALOR_MAXIMO_PORCENTAGEM
            : RegraValorRegistroExecucao::VALOR_MAXIMO_PADRAO;

        if (abs($valor) > $limite) {
            throw new ValidateException(sprintf(
                'O valor inserido não pode ser maior que %s.',
                number_format($limite, RegraValorRegistroExecucao::CASAS_DECIMAIS, ',', '.'),
            ));
        }
    }

    private function validarCadeiaAcumulado(RegistroExecucaoDominio $registro, ?float $acumuladoAnterior): void
    {
        if (!$registro->informadoPeloAcumulado() || $acumuladoAnterior === null) {
            return;
        }

        if ((float) $registro->acumuladoInformado < $acumuladoAnterior) {
            throw new ValidateException(self::MSG_ACUMULADO_MENOR);
        }
    }

    /**
     * O valor informado nesta versão jamais pode ser negativo, tanto pelo
     * realizado do período quanto pelo acumulado.
     */
    private function validarEntradaNaoNegativa(RegistroExecucaoDominio $registro, float $valor): void
    {
        if ($valor < 0.0) {
            throw new ValidateException(self::MSG_NEGATIVO);
        }
    }

    private function validarNaoNegativo(float $realizado): void
    {
        if ($realizado < 0.0) {
            throw new ValidateException(self::MSG_NEGATIVO);
        }
    }

    private function validarDetalhamento(RegistroExecucaoDominio $registro, float $realizado): void
    {
        if ($realizado == 0.0 && !$registro->temDetalhamento()) {
            throw new ValidateException('O Detalhamento da Execução é obrigatório quando o realizado do período é 0.');
        }

        if ($registro->temDetalhamento() && mb_strlen((string) $registro->detalhamento) > RegraValorRegistroExecucao::DETALHAMENTO_MAX_CARACTERES) {
            throw new ValidateException(sprintf(
                'O Detalhamento da Execução não pode ter mais que %d caracteres.',
                RegraValorRegistroExecucao::DETALHAMENTO_MAX_CARACTERES,
            ));
        }
    }

    private function resolverRealizado(RegistroExecucaoDominio $registro, float $acumuladoAnterior): float
    {
        if ($registro->informadoPeloAcumulado()) {
            return round((float) $registro->acumuladoInformado - $acumuladoAnterior, RegraValorRegistroExecucao::CASAS_DECIMAIS);
        }

        return (float) $registro->realizadoInformado;
    }
}
