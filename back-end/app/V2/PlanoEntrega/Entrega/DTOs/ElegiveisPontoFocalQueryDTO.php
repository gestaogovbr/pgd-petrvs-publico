<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega\DTOs;

/**
 * #2431/#2461: filtros de consulta dos usuários elegíveis a Ponto Focal de uma
 * entrega. Agrupa os identificadores e os parâmetros de busca/paginação para
 * evitar longas listas de argumentos ao trafegar entre controller, service e
 * repository.
 */
class ElegiveisPontoFocalQueryDTO
{
    private const PER_PAGE_PADRAO = 20;
    private const PER_PAGE_MAXIMO = 100;

    public function __construct(
        public readonly string $planoEntregaId,
        public readonly string $entregaId,
        public readonly ?string $search,
        public readonly int $page,
        public readonly int $perPage,
    ) {}

    /** @param array<string, mixed> $data */
    public static function fromRequest(array $data, string $planoEntregaId, string $entregaId): self
    {
        $search = isset($data['search']) ? trim((string) $data['search']) : null;
        $page = max(1, (int) ($data['page'] ?? 1));
        $perPage = (int) ($data['per_page'] ?? self::PER_PAGE_PADRAO);
        $perPage = min(max(1, $perPage), self::PER_PAGE_MAXIMO);

        return new self(
            planoEntregaId: $planoEntregaId,
            entregaId: $entregaId,
            search: ($search === null || $search === '') ? null : $search,
            page: $page,
            perPage: $perPage,
        );
    }
}
