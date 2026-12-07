<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Contribuicao\Enums;

/**
 * RN25: escopo de acesso do usuário logado à matriz de contribuições de um
 * Plano de Entregas. COMPLETO: chefia (recursiva) da unidade — lê e edita
 * tudo. PROPRIA_COLUNA: participante da unidade — lê e edita apenas as
 * células da própria coluna.
 */
enum ContribuicaoEscopoEnum: string
{
    case COMPLETO = 'COMPLETO';
    case PROPRIA_COLUNA = 'PROPRIA_COLUNA';
}
