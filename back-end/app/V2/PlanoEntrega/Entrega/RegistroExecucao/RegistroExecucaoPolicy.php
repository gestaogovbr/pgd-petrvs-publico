<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega\RegistroExecucao;

use App\Enums\EntregaSituacao;
use App\Models\PlanoEntregaEntrega;
use App\Models\PlanoEntregaEntregaProgresso;
use App\V2\PlanoEntrega\Entrega\Support\MetaValorHelper;
use Carbon\Carbon;

/**
 * Regras de negócio dos Registros de Execução relativas ao Valor Atingido, à
 * identificação do último registro e ao ciclo de vida da Entrega.
 *
 * - Meta cumulativa (repeticao_ativa = false): o Valor Atingido só pode aumentar
 *   (RN17); em registro retroativo, deve ficar entre os vizinhos por data (RN25).
 * - Repetição da Meta (repeticao_ativa = true): o Valor Atingido é livre (RN18).
 * - O último registro é identificado pela data/hora efetiva (created_at), não pela
 *   data informada em "Registro referente a..." (RN46).
 * - Enquanto a Entrega estiver Finalizada, inclusão/edição ficam bloqueadas
 *   (RN51); ao cancelar a finalização, volta a valer a regra da situação
 *   restaurada (RN52).
 *
 * O valor absoluto do `realizado` é lido conforme o `tipo_indicador` da Entrega
 * (QUANTIDADE na v2; PORCENTAGEM/VALOR em planos legados v1).
 */
class RegistroExecucaoPolicy
{
    /** RN50-52: inclusão/edição bloqueadas quando a Entrega está Finalizada. */
    public function permiteRegistro(PlanoEntregaEntrega $entrega): bool
    {
        return $entrega->situacao !== EntregaSituacao::FINALIZADA;
    }

    /**
     * RN17/RN18/RN25: valida o Valor Atingido informado em uma inclusão.
     *
     * @param array<int, PlanoEntregaEntregaProgresso> $registros registros existentes da Entrega
     */
    public function valorAtingidoValidoParaInclusao(
        PlanoEntregaEntrega $entrega,
        float $valorAtingido,
        string $dataReferencia,
        array $registros,
        string $tipoIndicador,
    ): bool {
        if ((bool) $entrega->repeticao_ativa) {
            return true; // RN18: Repetição da Meta permite qualquer valor
        }

        if ($this->isRetroativo($dataReferencia, $registros)) {
            return $this->valorRetroativoValido($valorAtingido, $dataReferencia, $registros, $tipoIndicador, $entrega); // RN25
        }

        // Meta cumulativa: o Valor Atingido deve ser >= ao valor anterior (vizinho
        // anterior por data de referência) ou ao progresso inicial quando não houver
        // registro anterior. A igualdade é governada pela regra de Detalhamento (RN14/RN31).
        return $valorAtingido >= $this->valorAnteriorOuInicial($entrega, $dataReferencia, $registros, $tipoIndicador);
    }

    /**
     * Valor de referência "anterior": valor do vizinho anterior por data de referência
     * ou, na ausência deste, o progresso inicial da Entrega (mesma unidade da meta).
     *
     * @param array<int, PlanoEntregaEntregaProgresso> $registros
     */
    public function valorAnteriorOuInicial(
        PlanoEntregaEntrega $entrega,
        string $dataReferencia,
        array $registros,
        string $tipoIndicador,
    ): float {
        $anterior = $this->vizinhoAnterior($dataReferencia, $registros);

        if ($anterior !== null) {
            return $this->valorDoRegistro($anterior, $tipoIndicador);
        }

        return $this->progressoInicial($entrega, $tipoIndicador);
    }

    /** Progresso acumulado ao início do plano, na unidade da meta (0 quando ausente). */
    public function progressoInicial(PlanoEntregaEntrega $entrega, string $tipoIndicador): float
    {
        return MetaValorHelper::valorAbsoluto((array) ($entrega->progresso_inicio ?? []), $tipoIndicador);
    }

    /**
     * RN44-46: o Valor Atingido só pode ser editado no último registro (por created_at).
     *
     * @param array<int, PlanoEntregaEntregaProgresso> $registros
     */
    public function podeEditarValor(PlanoEntregaEntregaProgresso $registro, array $registros): bool
    {
        $ultimo = $this->ultimoRegistroPorCriacao($registros);

        return $ultimo !== null && $ultimo->id === $registro->id;
    }

    /**
     * Valor absoluto do registro mais recente por data de referência (RN15).
     *
     * @param array<int, PlanoEntregaEntregaProgresso> $registros
     */
    public function valorAtingidoAtual(array $registros, string $tipoIndicador): float
    {
        $maisRecente = $this->registroMaisRecentePorReferencia($registros);

        return $maisRecente !== null ? $this->valorDoRegistro($maisRecente, $tipoIndicador) : 0.0; // RN16
    }

    /**
     * RN14/RN31: valor de referência para decidir se o Valor Atingido "foi alterado".
     * Em registro retroativo, compara-se com o vizinho anterior por data de referência;
     * caso contrário, com o valor corrente (último por data). Retorna null quando não há
     * referência (nenhum registro, ou retroativo sem vizinho anterior).
     *
     * @param array<int, PlanoEntregaEntregaProgresso> $registros
     */
    public function valorReferenciaParaAlteracao(string $dataReferencia, array $registros, string $tipoIndicador): ?float
    {
        if ($registros === []) {
            return null;
        }

        if ($this->isRetroativo($dataReferencia, $registros)) {
            $anterior = $this->vizinhoAnterior($dataReferencia, $registros);

            return $anterior !== null ? $this->valorDoRegistro($anterior, $tipoIndicador) : null;
        }

        return $this->valorAtingidoAtual($registros, $tipoIndicador);
    }

    /**
     * Registro cuja data de referência é a mais recente (RN08/RN15/RN39).
     *
     * @param array<int, PlanoEntregaEntregaProgresso> $registros
     */
    public function registroMaisRecentePorReferencia(array $registros): ?PlanoEntregaEntregaProgresso
    {
        $maisRecente = null;

        foreach ($registros as $registro) {
            if ($maisRecente === null || $this->dataReferencia($registro)->gt($this->dataReferencia($maisRecente))) {
                $maisRecente = $registro;
            }
        }

        return $maisRecente;
    }

    /**
     * Já existe um registro com a mesma data de referência (mesmo dia)?
     * Usado para impedir dois Registros de Execução no mesmo dia (inclusão).
     *
     * @param array<int, PlanoEntregaEntregaProgresso> $registros
     */
    public function existeRegistroNaData(string $dataReferencia, array $registros): bool
    {
        $data = $this->paraDia($dataReferencia);

        foreach ($registros as $registro) {
            if ($this->dataReferencia($registro)->eq($data)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Último registro por data/hora efetiva de criação (RN46).
     *
     * @param array<int, PlanoEntregaEntregaProgresso> $registros
     */
    public function ultimoRegistroPorCriacao(array $registros): ?PlanoEntregaEntregaProgresso
    {
        $ultimo = null;

        foreach ($registros as $registro) {
            if ($ultimo === null || $this->criadoEm($registro)->gt($this->criadoEm($ultimo))) {
                $ultimo = $registro;
            }
        }

        return $ultimo;
    }

    /**
     * @param array<int, PlanoEntregaEntregaProgresso> $registros
     */
    private function isRetroativo(string $dataReferencia, array $registros): bool
    {
        $data = $this->paraDia($dataReferencia);

        foreach ($registros as $registro) {
            if ($this->dataReferencia($registro)->gt($data)) {
                return true; // existe registro com referência posterior à data informada (RN24)
            }
        }

        return false;
    }

    /**
     * RN25: em registro retroativo (meta cumulativa), o Valor Atingido deve ficar
     * ENTRE o registro imediatamente anterior e o imediatamente posterior por data
     * de referência: anterior <= valor < proximo (limite inferior inclusivo, alinhado
     * à RN17 que permite igualar o último; a igualdade sem detalhamento é barrada pela
     * regra RN14/RN31 no validator). Quando não houver vizinho de um dos lados, apenas
     * o limite existente é aplicado.
     *
     * @param array<int, PlanoEntregaEntregaProgresso> $registros
     */
    private function valorRetroativoValido(float $valorAtingido, string $dataReferencia, array $registros, string $tipoIndicador, ?PlanoEntregaEntrega $entrega = null): bool
    {
        $anterior = $this->vizinhoAnterior($dataReferencia, $registros);
        $proximo = $this->vizinhoPosterior($dataReferencia, $registros);

        $limiteInferior = $anterior !== null
            ? $this->valorDoRegistro($anterior, $tipoIndicador)
            : ($entrega !== null ? $this->progressoInicial($entrega, $tipoIndicador) : null);

        if ($limiteInferior !== null && $valorAtingido < $limiteInferior) {
            return false; // não pode ser menor que o valor anterior / progresso inicial (cumulativa)
        }

        if ($proximo !== null && $valorAtingido >= $this->valorDoRegistro($proximo, $tipoIndicador)) {
            return false; // deve ser menor que o registrado depois da data
        }

        return true;
    }

    /**
     * Registro com a maior data de referência entre os que são <= dataReferencia.
     *
     * @param array<int, PlanoEntregaEntregaProgresso> $registros
     */
    private function vizinhoAnterior(string $dataReferencia, array $registros): ?PlanoEntregaEntregaProgresso
    {
        $data = $this->paraDia($dataReferencia);
        $anterior = null;

        foreach ($registros as $registro) {
            $ref = $this->dataReferencia($registro);
            if ($ref->gt($data)) {
                continue;
            }

            if ($anterior === null || $ref->gt($this->dataReferencia($anterior))) {
                $anterior = $registro;
            }
        }

        return $anterior;
    }

    /**
     * Registro com a menor data de referência entre os que são > dataReferencia.
     *
     * @param array<int, PlanoEntregaEntregaProgresso> $registros
     */
    private function vizinhoPosterior(string $dataReferencia, array $registros): ?PlanoEntregaEntregaProgresso
    {
        $data = $this->paraDia($dataReferencia);
        $proximo = null;

        foreach ($registros as $registro) {
            $ref = $this->dataReferencia($registro);
            if ($ref->lte($data)) {
                continue;
            }

            if ($proximo === null || $ref->lt($this->dataReferencia($proximo))) {
                $proximo = $registro;
            }
        }

        return $proximo;
    }

    private function valorDoRegistro(PlanoEntregaEntregaProgresso $registro, string $tipoIndicador): float
    {
        return MetaValorHelper::valorAbsoluto((array) ($registro->realizado ?? []), $tipoIndicador);
    }

    /** Data de referência ("Registro referente a...") do registro, como dia (ignora a hora). */
    private function dataReferencia(PlanoEntregaEntregaProgresso $registro): Carbon
    {
        return $this->paraDia((string) $registro->data_progresso);
    }

    /** Data/hora efetiva de criação do registro (RN46). */
    private function criadoEm(PlanoEntregaEntregaProgresso $registro): Carbon
    {
        return Carbon::parse((string) $registro->created_at);
    }

    /** Converte uma data (string) para o início do dia, para comparações por dia. */
    private function paraDia(string $data): Carbon
    {
        return Carbon::parse($data)->startOfDay();
    }
}
