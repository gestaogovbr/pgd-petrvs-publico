<?php

declare(strict_types=1);

namespace App\Models\Concerns;

/**
 * Implementação padrão de HasStatusHistory::getStatusColumn() para models cuja
 * coluna de status é `status`. Models com coluna diferente (ex.: a Entrega usa
 * `situacao`) sobrescrevem o método em vez de usar este trait.
 */
trait DefaultStatusColumn
{
    public function getStatusColumn(): string
    {
        return 'status';
    }
}
