<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega\RegistroExecucao\Validators;

use App\Exceptions\ValidateException;
use App\Models\PlanoEntregaEntrega;
use App\Models\PlanoEntregaEntregaProgresso;
use App\V2\PlanoEntrega\Entrega\RegistroExecucao\DTOs\RegistroExecucaoUpdateDTO;
use App\V2\PlanoEntrega\Entrega\RegistroExecucao\RegistroExecucaoPolicy;
use App\V2\PlanoEntrega\Entrega\Support\MetaValorHelper;

/**
 * Regras de negócio para edição de um Registro de Execução.
 *
 * O DTO representa o ESTADO FINAL do registro (valor + detalhamento).
 *
 * RN14/RN31: o registro final deve agregar informação — ter Detalhamento OU um
 *            Valor Atingido diferente do valor de referência.
 * RN43: Detalhamento editável em qualquer registro.
 * RN44-46: o Valor Atingido só pode MUDAR no último registro (por created_at).
 * RN17/RN18/RN25: restrições do Valor Atingido conforme meta cumulativa/repetição.
 * RN50-51: bloqueia edição quando a Entrega está Finalizada.
 */
class RegistroExecucaoUpdateValidator
{
    public function __construct(
        private readonly RegistroExecucaoPolicy $policy,
    ) {}

    /**
     * @param array<int, PlanoEntregaEntregaProgresso> $registros registros existentes da Entrega
     */
    public function validar(
        RegistroExecucaoUpdateDTO $dto,
        PlanoEntregaEntrega $entrega,
        PlanoEntregaEntregaProgresso $registro,
        array $registros,
        string $tipoIndicador,
    ): void {
        if (!$this->policy->permiteRegistro($entrega)) {
            throw new ValidateException('Não é possível editar Registros de Execução em uma Entrega Finalizada.');
        }

        $dataReferencia = substr((string) $registro->data_progresso, 0, 10);
        $demais = array_values(array_filter($registros, fn (PlanoEntregaEntregaProgresso $r) => $r->id !== $registro->id));

        $this->validarRegistroAgregaInformacao($dto, $dataReferencia, $demais, $tipoIndicador);

        if ($this->valorMudou($dto, $registro, $tipoIndicador)) {
            $this->validarMudancaDeValor($dto, $entrega, $registro, $dataReferencia, $demais, $tipoIndicador);
        }
    }

    /**
     * RN14/RN31: sem Detalhamento, o Valor Atingido final deve ser diferente do valor
     * de referência (vizinho anterior por data, ou último por data). Sem valor e sem
     * detalhamento, o registro é inválido.
     *
     * @param array<int, PlanoEntregaEntregaProgresso> $demais
     */
    private function validarRegistroAgregaInformacao(RegistroExecucaoUpdateDTO $dto, string $dataReferencia, array $demais, string $tipoIndicador): void
    {
        if (!$dto->temValorAtingido() && !$dto->temDetalhamento()) {
            throw new ValidateException('Informe o Valor Atingido e/ou o Detalhamento da Execução.');
        }

        if ($dto->temDetalhamento()) {
            return; // com detalhamento, o registro já agrega informação
        }

        $referencia = $this->policy->valorReferenciaParaAlteracao($dataReferencia, $demais, $tipoIndicador);

        if ($referencia !== null && $dto->temValorAtingido() && (float) $dto->valorAtingido === $referencia) {
            throw new ValidateException('Sem Detalhamento da Execução, o Valor Atingido deve ser diferente do valor já registrado.');
        }
    }

    /**
     * RN44-46 + RN17/RN18/RN25: se o Valor Atingido mudou, o registro deve ser o
     * último e o novo valor deve ser válido para a Entrega.
     *
     * @param array<int, PlanoEntregaEntregaProgresso> $demais
     */
    private function validarMudancaDeValor(
        RegistroExecucaoUpdateDTO $dto,
        PlanoEntregaEntrega $entrega,
        PlanoEntregaEntregaProgresso $registro,
        string $dataReferencia,
        array $demais,
        string $tipoIndicador,
    ): void {
        $todos = array_merge($demais, [$registro]);

        if (!$this->policy->podeEditarValor($registro, $todos)) {
            throw new ValidateException('O Valor Atingido só pode ser alterado no último Registro de Execução realizado.');
        }

        if (!$this->policy->valorAtingidoValidoParaInclusao($entrega, (float) $dto->valorAtingido, $dataReferencia, $demais, $tipoIndicador)) {
            throw new ValidateException('O Valor Atingido informado é inválido para esta Entrega.');
        }
    }

    private function valorMudou(RegistroExecucaoUpdateDTO $dto, PlanoEntregaEntregaProgresso $registro, string $tipoIndicador): bool
    {
        $valorAtual = MetaValorHelper::valorAbsoluto((array) ($registro->realizado ?? []), $tipoIndicador);

        return (float) ($dto->valorAtingido ?? 0) !== $valorAtual;
    }
}
