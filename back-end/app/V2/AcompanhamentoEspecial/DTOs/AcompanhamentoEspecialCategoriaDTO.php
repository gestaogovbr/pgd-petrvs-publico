<?php

declare(strict_types=1);

namespace App\V2\AcompanhamentoEspecial\DTOs;

use JsonSerializable;

final class AcompanhamentoEspecialCategoriaDTO implements JsonSerializable
{
    public function __construct(
        public readonly string $id,
        public readonly string $nome,
        public readonly string $cor,
    ) {}

    /** @return array<string, string> */
    public function jsonSerialize(): array
    {
        return [
            'id' => $this->id,
            'nome' => $this->nome,
            'cor' => $this->cor,
        ];
    }
}
