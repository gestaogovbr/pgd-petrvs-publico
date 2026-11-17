<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega\Vinculo\DTOs;

/**
 * #2495 RN24/RN30: período da Entrega transportado às queries de navegação de
 * vínculos, para listar apenas os Planejamentos Institucionais e as Cadeias de
 * Valor com pelo menos 1 dia em comum com esse período. Campos nulos significam
 * ausência de limite. Novos filtros de listagem devem ser acrescentados como
 * campos deste DTO (não como novos argumentos dos métodos dos repositórios).
 */
final class PeriodoEntregaQueryDTO
{
    public function __construct(
        public readonly ?string $dataInicio = null,
        public readonly ?string $dataFim = null,
    ) {}
}
