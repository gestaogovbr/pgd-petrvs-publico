<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega\RegistroExecucao\Validators;

use App\Exceptions\ValidateException;
use App\Models\PlanoEntregaEntrega;
use App\Models\PlanoEntregaEntregaProgresso;
use App\V2\PlanoEntrega\Entrega\RegistroExecucao\DTOs\RegistroExecucaoStoreDTO;
use App\V2\PlanoEntrega\Entrega\RegistroExecucao\RegistroExecucaoPolicy;

/**
 * Regras de negócio para inclusão de um Registro de Execução.
 *
 * RN14/RN31: ao menos um entre Valor Atingido e Detalhamento deve ser informado;
 *            sem Detalhamento, o Valor Atingido deve ser diferente do valor de
 *            referência (registro só é válido se agrega informação).
 * RN17/RN18/RN25: restrições do Valor Atingido conforme meta cumulativa/repetição.
 * RN50-51: bloqueia inclusão quando a Entrega está Finalizada.
 */
class RegistroExecucaoStoreValidator
{
    public function __construct(
        private readonly RegistroExecucaoPolicy $policy,
    ) {}

    /**
     * @param array<int, PlanoEntregaEntregaProgresso> $registros registros existentes da Entrega
     */
    public function validar(RegistroExecucaoStoreDTO $dto, PlanoEntregaEntrega $entrega, array $registros, string $tipoIndicador): void
    {
        if (!$this->policy->permiteRegistro($entrega)) {
            throw new ValidateException('Não é possível incluir Registros de Execução em uma Entrega Finalizada.');
        }

        if ($this->policy->existeRegistroNaData($dto->dataReferencia, $registros)) {
            throw new ValidateException('Já existe um Registro de Execução para a data informada.');
        }

        if (!$this->policy->valorAtingidoValidoParaInclusao($entrega, $dto->valorAtingido, $dto->dataReferencia, $registros, $tipoIndicador)) {
            throw new ValidateException($this->mensagemValorInvalido($entrega));
        }

        // RN14/RN31: um registro sem Detalhamento só é válido se o Valor Atingido
        // efetivamente mudou em relação ao valor de referência (último por data, ou
        // vizinho anterior se retroativo). Com Detalhamento, valores iguais são aceitos.
        if (!$dto->temDetalhamento()) {
            $referencia = $this->policy->valorReferenciaParaAlteracao($dto->dataReferencia, $registros, $tipoIndicador);

            if ($referencia !== null && $dto->valorAtingido === $referencia) {
                throw new ValidateException('Sem Detalhamento da Execução, o Valor Atingido deve ser diferente do valor já registrado.');
            }
        }
    }

    private function mensagemValorInvalido(PlanoEntregaEntrega $entrega): string
    {
        if ((bool) $entrega->repeticao_ativa) {
            return 'O Valor Atingido informado é inválido para esta Entrega.';
        }

        return 'Para metas cumulativas, o Valor Atingido deve ser maior ou igual ao Valor anterior '
            . '(último registro antes da data de referência ou o progresso inicial); '
            . 'em registros retroativos, deve ficar entre o valor registrado antes e depois da data informada.';
    }
}
