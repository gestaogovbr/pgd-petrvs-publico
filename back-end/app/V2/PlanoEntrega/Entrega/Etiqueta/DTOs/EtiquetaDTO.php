<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega\Etiqueta\DTOs;

/**
 * #2431 RN41: uma etiqueta no shape { key, value, color, icon }.
 *
 * A `key` é gerada no front-end (md5 do valor normalizado) e usada como identidade
 * para deduplicação no catálogo da unidade e na entrega. O back-end trata a etiqueta
 * como dado puro (não gera a key).
 */
class EtiquetaDTO
{
    public function __construct(
        public readonly string $key,
        public readonly string $value,
        public readonly ?string $color,
        public readonly ?string $icon,
    ) {}

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            key: trim((string) ($data['key'] ?? '')),
            value: trim((string) ($data['value'] ?? '')),
            color: self::nullableString($data['color'] ?? null),
            icon: self::nullableString($data['icon'] ?? null),
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'value' => $this->value,
            'color' => $this->color,
            'icon' => $this->icon,
        ];
    }

    private static function nullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
