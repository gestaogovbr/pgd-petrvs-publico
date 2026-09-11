<?php

declare(strict_types=1);

namespace App\Repository\AcompanhamentoEspecial\Contracts;

use App\Models\AcompanhamentoEspecialCategoria;
use App\Models\AcompanhamentoEspecialEntrega;

interface AcompanhamentoEspecialWriteRepositoryContract
{
    /**
     * @param array<string, mixed> $attributes
     */
    public function createMarcacao(array $attributes): AcompanhamentoEspecialEntrega;

    /**
     * @param array<string, mixed> $attributes
     */
    public function updateMarcacao(string $id, array $attributes): ?AcompanhamentoEspecialEntrega;

    /**
     * @param array<string, mixed> $attributes
     */
    public function createCategoria(array $attributes): AcompanhamentoEspecialCategoria;

    /**
     * @param array<string, mixed> $attributes
     */
    public function updateCategoria(string $id, array $attributes): ?AcompanhamentoEspecialCategoria;

    public function deleteCategoria(string $id): bool;

    public function dissociarCategoria(string $usuarioId, string $categoriaId): int;

    public function deleteMarcacoesDaEntrega(string $entregaId): int;
}
