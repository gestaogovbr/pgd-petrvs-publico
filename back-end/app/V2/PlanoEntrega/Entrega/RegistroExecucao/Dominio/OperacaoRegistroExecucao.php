<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega\RegistroExecucao\Dominio;

/**
 * Operação sobre um Registro de Execução (v2); o valor compõe a mensagem de erro de status.
 */
enum OperacaoRegistroExecucao: string
{
    case INCLUIR = 'incluir';
    case EDITAR = 'editar';
    case EXCLUIR = 'excluir';
}
