<?php

declare(strict_types=1);

namespace App\Repository\AcompanhamentoEspecial\Contracts;

use App\Models\AcompanhamentoEspecialCategoria;
use App\Models\AcompanhamentoEspecialEntrega;
use Illuminate\Support\Collection;
use stdClass;

interface AcompanhamentoEspecialReadRepositoryContract
{
    public function findMarcacao(string $usuarioId, string $entregaId): ?AcompanhamentoEspecialEntrega;

    public function findCategoria(string $usuarioId, string $categoriaId): ?AcompanhamentoEspecialCategoria;

    public function findCategoriaByNome(string $usuarioId, string $nome, ?string $excetoId = null): ?AcompanhamentoEspecialCategoria;

    /**
     * @return Collection<int, AcompanhamentoEspecialCategoria>
     */
    public function listCategorias(string $usuarioId): Collection;

    /**
     * @return list<string>
     */
    public function coresEmUso(string $usuarioId): array;

    /**
     * @param list<string> $entregaIds
     * @return list<string>
     */
    public function idsMarcados(string $usuarioId, array $entregaIds): array;

    /**
     * @param list<string>|null $unidadeIdsAcessiveis
     * @return Collection<int, stdClass>
     */
    public function queryEntregasMarcadas(
        string $usuarioId,
        ?string $unidadeId,
        ?string $categoriaId,
        ?array $unidadeIdsAcessiveis,
    ): Collection;

    /**
     * @param list<string> $unidadeIds
     * @return Collection<int, stdClass>
     */
    public function listUnidadesHierarquia(array $unidadeIds): Collection;

    /**
     * Participantes com contribuição por entrega marcada.
     *
     * @param list<string> $entregaIds
     * @return array<string, list<array{nome: string}>>
     */
    public function participantesPorEntregas(array $entregaIds): array;
}
