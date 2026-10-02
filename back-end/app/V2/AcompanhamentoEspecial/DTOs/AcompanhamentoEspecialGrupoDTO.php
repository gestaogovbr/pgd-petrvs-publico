<?php

declare(strict_types=1);

namespace App\V2\AcompanhamentoEspecial\DTOs;

use JsonSerializable;

final class AcompanhamentoEspecialGrupoDTO implements JsonSerializable
{
    /**
     * @param list<AcompanhamentoEspecialEntregaRowDTO> $entregas
     * @param list<AcompanhamentoEspecialGrupoDTO> $children
     */
    public function __construct(
        public readonly string $id,
        public readonly string $nome,
        public readonly string $tipo,
        public readonly ?string $cor,
        public readonly array $entregas,
        public readonly array $children,
    ) {}

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return [
            'id' => $this->id,
            'nome' => $this->nome,
            'tipo' => $this->tipo,
            'cor' => $this->cor,
            'entregas' => $this->entregas,
            'children' => $this->children,
        ];
    }
}
