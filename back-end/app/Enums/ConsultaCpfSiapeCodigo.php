<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Códigos estáveis da consulta de CPF no SIAPE (RN13).
 * O front usa o mesmo valor para distinguir "não localizado" de falha técnica.
 */
enum ConsultaCpfSiapeCodigo: string
{
    case NAO_LOCALIZADO = 'NAO_LOCALIZADO';
    case FALHA_COMUNICACAO = 'FALHA_COMUNICACAO';
}
