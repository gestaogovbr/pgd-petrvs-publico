<?php

declare(strict_types=1);

namespace App\V2\AcompanhamentoEspecial\DTOs;

use JsonSerializable;

final class AcompanhamentoEspecialIndexResultDTO implements JsonSerializable
{
    /**
     * @param list<AcompanhamentoEspecialGrupoDTO> $grupos
     * @param list<AcompanhamentoEspecialFiltroUnidadeDTO> $filtroUnidades
     * @param list<AcompanhamentoEspecialCategoriaDTO> $categorias
     */
    public function __construct(
        public readonly string $agrupamento,
        public readonly array $grupos,
        public readonly array $filtroUnidades,
        public readonly array $categorias,
        public readonly int $totalEntregas,
    ) {}

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return [
            'agrupamento' => $this->agrupamento,
            'grupos' => $this->grupos,
            'filtros' => [
                'unidades' => $this->filtroUnidades,
                'categorias' => $this->categorias,
            ],
            'categorias' => $this->categorias,
            'totalEntregas' => $this->totalEntregas,
        ];
    }
}
