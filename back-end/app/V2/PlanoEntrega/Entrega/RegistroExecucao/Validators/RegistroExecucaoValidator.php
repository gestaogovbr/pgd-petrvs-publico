<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega\RegistroExecucao\Validators;

use App\Enums\TipoMeta;
use App\Exceptions\ValidateException;
use App\Models\PlanoEntrega;
use App\Models\PlanoEntregaEntrega;
use App\V2\PlanoEntrega\Entrega\RegistroExecucao\Dominio\CalculadoraRegistrosExecucao;
use App\V2\PlanoEntrega\Entrega\RegistroExecucao\Dominio\OperacaoRegistroExecucao;
use App\V2\PlanoEntrega\Entrega\RegistroExecucao\Dominio\RegistroExecucaoDominio;
use App\V2\PlanoEntrega\Entrega\RegistroExecucao\RegistroExecucaoStatusPolicy;

/**
 * Regras de negócio da inclusão e da edição de Registros de Execução; na edição o próprio registro é ignorado.
 */
class RegistroExecucaoValidator
{
    public const MSG_SOBREPOSICAO = 'Já existe registro cadastrado para este período.';

    public function __construct(
        private readonly RegistroExecucaoStatusPolicy $statusPolicy,
        private readonly RegistroExecucaoValorValidator $valorValidator,
        private readonly CalculadoraRegistrosExecucao $calculadora,
    ) {}

    public function validarStatus(PlanoEntrega $plano, PlanoEntregaEntrega $entrega, OperacaoRegistroExecucao $operacao): void
    {
        if (!$this->statusPolicy->planoEmExecucao($plano)) {
            throw new ValidateException('Só é possível registrar execução quando o Plano de Entregas está Em Execução.');
        }

        if ($this->statusPolicy->entregaFinalizada($entrega)) {
            throw new ValidateException(sprintf(
                'Não é possível %s Registros de Execução em uma Entrega Finalizada.',
                $operacao->value,
            ));
        }
    }

    /**
     * @param array<int, RegistroExecucaoDominio> $existentes
     * @param string $dataInicioEntrega Y-m-d
     * @param string|null $dataFimEntrega Y-m-d; null = sem limite de fim
     */
    public function validarRegistro(
        RegistroExecucaoDominio $registro,
        array $existentes,
        string $dataInicioEntrega,
        ?string $dataFimEntrega,
        ?TipoMeta $tipoMeta,
    ): void {
        $this->validarPrazo($registro, $dataInicioEntrega, $dataFimEntrega);
        $this->validarSobreposicao($registro, $existentes);

        $this->valorValidator->validar(
            $registro,
            $tipoMeta,
            $this->calculadora->acumuladoAnterior($registro, $existentes),
        );
    }

    private function validarPrazo(RegistroExecucaoDominio $registro, string $dataInicioEntrega, ?string $dataFimEntrega): void
    {
        if ($registro->periodoInicio < $dataInicioEntrega || ($dataFimEntrega !== null && $registro->periodoFim > $dataFimEntrega)) {
            throw new ValidateException('O período do registro deve estar dentro do período da Entrega.');
        }

        if ($registro->periodoInicio > $registro->periodoFim) {
            throw new ValidateException('A data de início do período não pode ser posterior à data de fim.');
        }
    }

    /**
     * @param array<int, RegistroExecucaoDominio> $existentes
     */
    private function validarSobreposicao(RegistroExecucaoDominio $registro, array $existentes): void
    {
        foreach ($existentes as $outro) {
            if ($registro->id !== null && $outro->id === $registro->id) {
                continue;
            }

            if ($registro->periodoInicio <= $outro->periodoFim && $outro->periodoInicio <= $registro->periodoFim) {
                throw new ValidateException(self::MSG_SOBREPOSICAO);
            }
        }
    }
}
