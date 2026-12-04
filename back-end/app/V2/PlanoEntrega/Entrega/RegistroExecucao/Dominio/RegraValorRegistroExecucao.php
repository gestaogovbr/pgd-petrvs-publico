<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega\RegistroExecucao\Dominio;

/** Limites dos Registros de Execução; os máximos seguem a coluna decimal(12,2) do banco. */
final class RegraValorRegistroExecucao
{
    public const CASAS_DECIMAIS = 2;

    public const VALOR_MAXIMO_PADRAO = 999999.99;

    public const VALOR_MAXIMO_PORCENTAGEM = 999.99;

    /** Maior valor que a coluna decimal(12,2) do banco aceita. */
    public const VALOR_MAXIMO_COLUNA = 9999999999.99;

    public const DETALHAMENTO_MAX_CARACTERES = 1000;
}
