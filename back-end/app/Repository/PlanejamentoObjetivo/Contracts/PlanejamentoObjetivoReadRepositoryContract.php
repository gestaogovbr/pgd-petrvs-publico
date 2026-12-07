<?php

declare(strict_types=1);

namespace App\Repository\PlanejamentoObjetivo\Contracts;

use App\Models\PlanejamentoObjetivo;
use Illuminate\Database\Eloquent\Model;

/**
 * @see \App\Repository\PlanejamentoObjetivo\Eloquent\EloquentPlanejamentoObjetivoReadRepository
 */
interface PlanejamentoObjetivoReadRepositoryContract
{
    /** @return PlanejamentoObjetivo|null */
    public function find(string|int $id): ?Model;

    /** @return list<string> */
    public function coletarIdsFechamento(string $objetivoId): array;

    /**
     * #2495 RN24-29: itens do nível imediatamente subsequente (navegação de vínculos).
     * $objetivoPaiId null = objetivos raiz do planejamento. Marca tem_filhos.
     *
     * @return list<array{id: string, nome: string, tem_filhos: bool}>
     */
    public function listarPorNivel(string $planejamentoId, ?string $objetivoPaiId): array;

    /**
     * #2495 RN48: encadeamento hierárquico (planejamento + ancestrais + próprio) por id.
     *
     * @param list<string> $objetivoIds
     * @return array<string, array{cadeia: list<string>, nome: string}>
     */
    public function dadosEncadeamento(array $objetivoIds): array;

    /**
     * #2495 RN21/RN29: dentre os ids informados, quais não existem.
     *
     * @param list<string> $objetivoIds
     * @return list<string>
     */
    public function idsInexistentes(array $objetivoIds): array;

    /**
     * Ids do objetivo e de todos os itens hierarquicamente subordinados (inclui o próprio).
     *
     * @return list<string>
     */
    public function coletarIdsSubordinados(string $objetivoId): array;

    /**
     * @param  list<string>  $ids
     * @return array<string, string>
     */
    public function lookupNomes(array $ids): array;

    public function buscarDadosGeraisPainel(string $objetivoId): ?\stdClass;
}
