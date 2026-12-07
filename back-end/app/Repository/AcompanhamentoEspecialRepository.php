<?php

declare(strict_types=1);

namespace App\Repository;

use App\Models\AcompanhamentoEspecialCategoria;
use App\Models\AcompanhamentoEspecialEntrega;
use App\Repository\AcompanhamentoEspecial\Contracts\AcompanhamentoEspecialReadRepositoryContract;
use App\Repository\AcompanhamentoEspecial\Contracts\AcompanhamentoEspecialWriteRepositoryContract;
use Illuminate\Support\Collection;

class AcompanhamentoEspecialRepository
{
    public function __construct(
        private readonly AcompanhamentoEspecialReadRepositoryContract $read,
        private readonly AcompanhamentoEspecialWriteRepositoryContract $write,
    ) {}

    public function findMarcacao(string $usuarioId, string $entregaId): ?AcompanhamentoEspecialEntrega
    {
        return $this->read->findMarcacao($usuarioId, $entregaId);
    }

    public function findCategoria(string $usuarioId, string $categoriaId): ?AcompanhamentoEspecialCategoria
    {
        return $this->read->findCategoria($usuarioId, $categoriaId);
    }

    public function findCategoriaByNome(string $usuarioId, string $nome, ?string $excetoId = null): ?AcompanhamentoEspecialCategoria
    {
        return $this->read->findCategoriaByNome($usuarioId, $nome, $excetoId);
    }

    public function listCategorias(string $usuarioId): Collection
    {
        return $this->read->listCategorias($usuarioId);
    }

    public function coresEmUso(string $usuarioId): array
    {
        return $this->read->coresEmUso($usuarioId);
    }

    public function idsMarcados(string $usuarioId, array $entregaIds): array
    {
        return $this->read->idsMarcados($usuarioId, $entregaIds);
    }

    public function queryEntregasMarcadas(
        string $usuarioId,
        ?string $unidadeId,
        ?string $categoriaId,
        ?array $unidadeIdsAcessiveis,
    ): Collection {
        return $this->read->queryEntregasMarcadas($usuarioId, $unidadeId, $categoriaId, $unidadeIdsAcessiveis);
    }

    public function listUnidadesHierarquia(array $unidadeIds): Collection
    {
        return $this->read->listUnidadesHierarquia($unidadeIds);
    }

    /**
     * @param list<string> $entregaIds
     * @return array<string, list<array{nome: string}>>
     */
    public function participantesPorEntregas(array $entregaIds): array
    {
        return $this->read->participantesPorEntregas($entregaIds);
    }

    public function createMarcacao(array $attributes): AcompanhamentoEspecialEntrega
    {
        return $this->write->createMarcacao($attributes);
    }

    public function updateMarcacao(string $id, array $attributes): ?AcompanhamentoEspecialEntrega
    {
        return $this->write->updateMarcacao($id, $attributes);
    }

    public function createCategoria(array $attributes): AcompanhamentoEspecialCategoria
    {
        return $this->write->createCategoria($attributes);
    }

    public function updateCategoria(string $id, array $attributes): ?AcompanhamentoEspecialCategoria
    {
        return $this->write->updateCategoria($id, $attributes);
    }

    public function deleteCategoria(string $id): bool
    {
        return $this->write->deleteCategoria($id);
    }

    public function dissociarCategoria(string $usuarioId, string $categoriaId): int
    {
        return $this->write->dissociarCategoria($usuarioId, $categoriaId);
    }

    public function deleteMarcacoesDaEntrega(string $entregaId): int
    {
        return $this->write->deleteMarcacoesDaEntrega($entregaId);
    }
}
