<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega;

use App\Repository\UnidadeRepository;

/**
 * Regra de dispensa de homologação do Plano de Entregas (#2498 RN34/RN35).
 *
 * RN34: quando a Unidade Executora é imediatamente subordinada à Unidade máxima
 * do órgão, o Plano de Entregas fica dispensado de homologação — ao ser enviado,
 * passa direto de Rascunho para Em Execução.
 */
class PlanoEntregaHomologacaoPolicy
{
    /**
     * Número máximo de níveis na linha ascendente (unidade máxima + executora)
     * para que a unidade executora seja considerada imediatamente subordinada
     * à unidade máxima do órgão.
     */
    private const NIVEIS_MAXIMOS_DISPENSA = 2;

    public function __construct(
        private readonly UnidadeRepository $unidadeRepository,
    ) {}

    /**
     * RN34: a unidade executora é imediatamente subordinada à unidade máxima do
     * órgão quando a linha ascendente (raiz → executora) possui no máximo dois
     * níveis (a própria unidade máxima e a executora).
     */
    public function isDispensadoDeHomologacao(string $unidadeId): bool
    {
        return count($this->unidadeRepository->linhaAscendente($unidadeId)) <= self::NIVEIS_MAXIMOS_DISPENSA;
    }
}
