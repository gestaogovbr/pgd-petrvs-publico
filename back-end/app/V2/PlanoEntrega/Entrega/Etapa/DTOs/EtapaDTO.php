<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega\Etapa\DTOs;

use Illuminate\Support\Str;

/**
 * #2431 RN42-44: uma Etapa da Entrega (item de to-do list).
 *
 * - id: identidade estável (permite edição/reordenação/exclusão — RN43). Gerado
 *   quando ausente (etapa nova criada no front).
 * - texto: descrição, máximo de 150 caracteres (RN42).
 * - checked: indica se a etapa está concluída. A conclusão é apenas marcação e não
 *   altera meta/valor/alcance/situação da Entrega (RN44).
 */
class EtapaDTO
{
    public function __construct(
        public readonly string $id,
        public readonly string $texto,
        public readonly bool $checked,
    ) {}

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        $id = trim((string) ($data['id'] ?? ''));

        return new self(
            id: $id === '' ? (string) Str::uuid() : $id,
            texto: trim((string) ($data['texto'] ?? '')),
            checked: (bool) ($data['checked'] ?? false),
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'texto' => $this->texto,
            'checked' => $this->checked,
        ];
    }
}
