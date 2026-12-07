<?php

declare(strict_types=1);

namespace App\V2\AcompanhamentoEspecial\DTOs;

use App\V2\AcompanhamentoEspecial\AcompanhamentoEspecialConstantes;

final class AcompanhamentoEspecialIndexDTO
{
    /**
     * @param list<array{0: string, 1: string}> $orderBy
     * @param array<string, string> $gridFilters
     */
    public function __construct(
        public readonly string $usuarioId,
        public readonly string $agrupamento,
        public readonly ?string $unidadeId,
        public readonly ?string $categoriaId,
        public readonly array $orderBy,
        public readonly array $gridFilters,
    ) {}

    /**
     * @param array<string, mixed> $validated
     */
    public static function fromValidatedRequest(array $validated, string $usuarioId): self
    {
        $agrupamento = (string) ($validated['agrupamento'] ?? AcompanhamentoEspecialConstantes::AGRUPAMENTO_UNIDADE);
        if (! in_array($agrupamento, [
            AcompanhamentoEspecialConstantes::AGRUPAMENTO_UNIDADE,
            AcompanhamentoEspecialConstantes::AGRUPAMENTO_CATEGORIA,
        ], true)) {
            $agrupamento = AcompanhamentoEspecialConstantes::AGRUPAMENTO_UNIDADE;
        }

        $categoriaId = isset($validated['categoria_id']) ? (string) $validated['categoria_id'] : null;
        if ($categoriaId === '') {
            $categoriaId = null;
        }

        $unidadeId = isset($validated['unidade_id']) ? (string) $validated['unidade_id'] : null;
        if ($unidadeId === '') {
            $unidadeId = null;
        }

        return new self(
            usuarioId: $usuarioId,
            agrupamento: $agrupamento,
            unidadeId: $unidadeId,
            categoriaId: $categoriaId,
            orderBy: self::parseOrderBy($validated),
            gridFilters: self::parseGridFilters($validated),
        );
    }

    /**
     * @param array<string, mixed> $validated
     * @return list<array{0: string, 1: string}>
     */
    private static function parseOrderBy(array $validated): array
    {
        $column = trim((string) ($validated['order_by'] ?? ''));
        $dir = strtolower(trim((string) ($validated['order_dir'] ?? 'asc'))) === 'desc' ? 'desc' : 'asc';

        if ($column === '') {
            return [['entregaNome', 'asc']];
        }

        return [[$column, $dir]];
    }

    /**
     * @param array<string, mixed> $validated
     * @return array<string, string>
     */
    private static function parseGridFilters(array $validated): array
    {
        $raw = $validated['filters'] ?? [];
        if (! is_array($raw)) {
            return [];
        }

        $filters = [];
        foreach (AcompanhamentoEspecialConstantes::COLUNAS_FILTRO_GRID as $coluna) {
            if (! array_key_exists($coluna, $raw)) {
                continue;
            }
            $valor = trim((string) $raw[$coluna]);
            if ($valor === '') {
                continue;
            }
            $filters[$coluna] = $valor;
        }

        return $filters;
    }
}
