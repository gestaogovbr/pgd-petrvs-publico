<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega;

use App\Enums\EntregaSituacao;
use Carbon\CarbonInterface;

/**
 * Máquina de estados da situação da Entrega (#2499).
 *
 * Situações principais (RN01): Incluída, Em andamento, Pausada, Finalizada.
 * Situações complementares (RN02, RN05-RN07) são DERIVADAS das datas previstas
 * e não substituem a situação principal:
 *  - Início atrasado: Incluída + hoje > data prevista de início (RN05)
 *  - Finalização atrasada: Em andamento + hoje > data prevista de fim (RN06)
 *  - Não se aplicam a Pausada/Finalizada (RN07)
 *
 * Transições válidas:
 *  Incluída → Em andamento (Iniciar, RN43-45)
 *  Em andamento → Pausada (Pausar, RN47-50)
 *  Em andamento/Pausada → Finalizada (Finalizar, RN54-58)
 *  Pausada → Em andamento (Continuar, RN51-52)
 *  Finalizada → Em andamento|Pausada (Cancelar finalização, RN60-64)
 */
class PlanoEntregaEntregaSituacaoPolicy
{
    public const COMPLEMENTAR_INICIO_ATRASADO = 'Início atrasado';

    public const COMPLEMENTAR_FINALIZACAO_ATRASADA = 'Finalização atrasada';

    public function label(EntregaSituacao $situacao): string
    {
        return $situacao->label();
    }

    public function podeIniciar(EntregaSituacao $situacao): bool
    {
        return $situacao === EntregaSituacao::INCLUIDA;
    }

    public function podePausar(EntregaSituacao $situacao): bool
    {
        return $situacao === EntregaSituacao::EM_ANDAMENTO;
    }

    public function podeContinuar(EntregaSituacao $situacao): bool
    {
        return $situacao === EntregaSituacao::PAUSADA;
    }

    public function podeFinalizar(EntregaSituacao $situacao): bool
    {
        return in_array($situacao, [EntregaSituacao::EM_ANDAMENTO, EntregaSituacao::PAUSADA], true);
    }

    public function podeCancelarFinalizacao(EntregaSituacao $situacao): bool
    {
        return $situacao === EntregaSituacao::FINALIZADA;
    }

    /**
     * A Entrega pode ser excluída quando estiver Incluída, Em andamento ou Pausada.
     * Nos status Em andamento e Pausada, a ausência de contribuição em Plano de
     * Trabalho é verificada à parte (ver exigeAusenciaContribuicao).
     */
    public function podeExcluir(EntregaSituacao $situacao): bool
    {
        return in_array($situacao, [
            EntregaSituacao::INCLUIDA,
            EntregaSituacao::EM_ANDAMENTO,
            EntregaSituacao::PAUSADA,
        ], true);
    }

    /**
     * Indica se a exclusão exige ausência de contribuição vinculada em Plano de
     * Trabalho. Aplica-se apenas às situações Em andamento e Pausada.
     */
    public function exigeAusenciaContribuicaoParaExcluir(EntregaSituacao $situacao): bool
    {
        return in_array($situacao, [
            EntregaSituacao::EM_ANDAMENTO,
            EntregaSituacao::PAUSADA,
        ], true);
    }

    /**
     * #2499 RN02/RN05-RN07: situação complementar derivada das datas previstas.
     * Retorna null quando nenhuma condição complementar se aplica.
     */
    public function situacaoComplementar(
        EntregaSituacao $situacao,
        ?string $dataInicio,
        ?string $dataFim,
        CarbonInterface $hoje,
    ): ?string {
        $hojeStr = $hoje->format('Y-m-d');

        if ($situacao === EntregaSituacao::INCLUIDA && $dataInicio !== null && $dataInicio !== '') {
            return $hojeStr > substr($dataInicio, 0, 10) ? self::COMPLEMENTAR_INICIO_ATRASADO : null;
        }

        if ($situacao === EntregaSituacao::EM_ANDAMENTO && $dataFim !== null && $dataFim !== '') {
            return $hojeStr > substr($dataFim, 0, 10) ? self::COMPLEMENTAR_FINALIZACAO_ATRASADA : null;
        }

        return null;
    }
}
