<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Contribuicao\DTOs;

/**
 * Payload de salvamento das contribuições de um Plano de Entregas (RN11/RN18):
 * a matriz informada substitui integralmente a anterior.
 */
class ContribuicaoStoreDTO
{
    /** @param array<int, ContribuicaoCelulaDTO> $celulas */
    public function __construct(
        public readonly string $planoEntregaId,
        public readonly array $celulas,
    ) {}

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data, string $planoEntregaId): self
    {
        $celulas = array_map(
            fn (array $celula) => ContribuicaoCelulaDTO::fromArray($celula),
            $data['contribuicoes'] ?? [],
        );

        return new self($planoEntregaId, $celulas);
    }

    /**
     * RN15: apenas células com percentual > 0 são persistidas.
     *
     * @return array<int, array{plano_entrega_entrega_id: string, usuario_id: string, percentual: float}>
     */
    public function linhasPersistiveis(): array
    {
        return array_values(array_map(
            fn (ContribuicaoCelulaDTO $celula) => $celula->toRow(),
            array_filter($this->celulas, fn (ContribuicaoCelulaDTO $celula) => $celula->temContribuicao()),
        ));
    }
}
