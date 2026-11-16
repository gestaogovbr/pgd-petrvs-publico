<?php

namespace App\Enums;

enum RepeticaoUnidade: string
{
    case DIA = 'DIA';
    case SEMANA = 'SEMANA';
    case MES = 'MES';

    public function diasPorUnidade(): int
    {
        return match ($this) {
            self::DIA => 1,
            self::SEMANA => 7,
            self::MES => 30,
        };
    }
}
