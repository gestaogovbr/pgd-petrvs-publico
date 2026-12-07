<?php

namespace App\Enums;

/**
 * #2499 RN01: situações principais da Entrega no seu ciclo de vida.
 */
enum EntregaSituacao: string
{
    case INCLUIDA = 'INCLUIDO';
    case EM_ANDAMENTO = 'EM_ANDAMENTO';
    case PAUSADA = 'PAUSADA';
    case FINALIZADA = 'FINALIZADA';

    public function label(): string
    {
        return match ($this) {
            self::INCLUIDA => 'Incluída',
            self::EM_ANDAMENTO => 'Em andamento',
            self::PAUSADA => 'Pausada',
            self::FINALIZADA => 'Finalizada',
        };
    }
}
