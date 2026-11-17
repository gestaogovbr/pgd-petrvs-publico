<?php

declare(strict_types=1);

namespace App\Repository\CadeiaValor\Contracts;

use App\Models\CadeiaValor;
use App\Models\CadeiaValorProcesso;
use App\V2\PlanoEntrega\Entrega\Vinculo\DTOs\PeriodoEntregaQueryDTO;
use Illuminate\Database\Eloquent\Collection;

interface CadeiaValorReadRepositoryContract
{
    public function findCadeiaValor(string $id): ?CadeiaValor;

    /**
     * #2495 RN30: lista as Cadeias de Valor (id, nome), ordenadas.
     * Quando o período da Entrega é informado no DTO, lista apenas as Cadeias
     * com pelo menos 1 dia em comum com esse período.
     */
    public function listarCadeias(PeriodoEntregaQueryDTO $periodo): array;

    /**
     * #2495 RN31-35: processos do nível imediatamente subsequente (navegação de vínculos).
     * $processoPaiId null = processos raiz da cadeia. Marca tem_filhos.
     *
     * @return list<array{id: string, nome: string, tem_filhos: bool}>
     */
    public function listarProcessosPorNivel(string $cadeiaValorId, ?string $processoPaiId): array;

    /**
     * #2495 RN48: encadeamento hierárquico (cadeia + ancestrais + próprio) por id de processo.
     *
     * @param list<string> $processoIds
     * @return array<string, array{cadeia: list<string>, nome: string}>
     */
    public function dadosEncadeamentoProcessos(array $processoIds): array;

    /**
     * #2495 RN21/RN35: dentre os ids de processo informados, quais não existem.
     *
     * @param list<string> $processoIds
     * @return list<string>
     */
    public function processosInexistentes(array $processoIds): array;

    public function findProcesso(string $processoId, string $cadeiaValorId): ?CadeiaValorProcesso;

    /** @return Collection<int, CadeiaValorProcesso> */
    public function listarProcessosPorCadeia(string $cadeiaValorId): Collection;

    /**
     * @param list<string> $processoIds
     * @return list<\stdClass> Colunas: processo_origem_id, processo_id, processo_nome, cadeia_valor_id, cadeia_valor_nome
     */
    public function buscarVinculosCrossCadeia(array $processoIds, string $cadeiaValorIdAtual): array;

    /**
     * @param list<string> $processoIds
     * @return array<string, int> Mapa processo_id → contagem
     */
    public function contarVinculosPorProcesso(array $processoIds): array;

    /**
     * Retorna dados gerais do processo para o painel: nome, tipo de elemento e nível.
     *
     * @return \stdClass{processo_id: string, processo_nome: string, tipo_elemento_nome: string, nivel: int}
     */
    public function buscarDadosGeraisPainel(string $processoId, string $cadeiaValorId): \stdClass;

    /**
     * Retorna IDs do processo informado + todos os descendentes recursivamente.
     *
     * @return list<string>
     */
    public function coletarIdsFilhosRecursivo(string $processoId): array;

}
