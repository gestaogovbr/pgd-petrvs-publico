<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega\Vinculo\DTOs;

use App\V2\PlanoEntrega\Entrega\Vinculo\TipoVinculo;

/**
 * #2495 RN17/RN24-42: parâmetros da navegação progressiva da coluna "Incluir Vínculo".
 *
 * - $tipo: tipo de vínculo selecionado.
 * - $parentId: elemento selecionado no nível atual; null significa "nível inicial".
 *   Semântica por tipo:
 *     PLANEJAMENTO     → parentId = planejamento_objetivo_id (ou null = lista de Planejamentos)
 *     CADEIA_VALOR     → parentId = cadeia_processo_id       (ou null = lista de Cadeias de Valor)
 *     ENTREGA_*        → ver $nivel + $unidadeId/$planoEntregaId
 * - Para ENTREGA_*: a navegação é Unidade → Plano de Entregas → Entrega. O nível é
 *   derivado de quais ids já foram informados.
 * - $dataInicio, $dataFim e $planoUnidadeId: dados anexados pelo VinculoService
 *   via withEntrega() antes da navegação (RN24/RN30/RN37/RN38). $planoUnidadeId é
 *   a unidade à qual o Plano de Entregas pertence (`planos_entregas.unidade_id`),
 *   não o demandante da entrega.
 */
class VinculoNavegacaoQueryDTO
{
    public function __construct(
        public readonly string $planoEntregaId,
        public readonly string $entregaId,
        public readonly TipoVinculo $tipo,
        public readonly ?string $planejamentoId,
        public readonly ?string $parentId,
        public readonly ?string $unidadeSelecionadaId,
        public readonly ?string $planoEntregaSelecionadoId,
        public readonly ?string $dataInicio = null,
        public readonly ?string $dataFim = null,
        public readonly ?string $planoUnidadeId = null,
    ) {}

    /**
     * RN24/RN30/RN37/RN38: anexa imutavelmente ao DTO o período da Entrega
     * carregada e a unidade do Plano de Entregas ao qual ela pertence.
     */
    public function withEntrega(?string $dataInicio, ?string $dataFim, string $planoUnidadeId): self
    {
        return new self(
            planoEntregaId: $this->planoEntregaId,
            entregaId: $this->entregaId,
            tipo: $this->tipo,
            planejamentoId: $this->planejamentoId,
            parentId: $this->parentId,
            unidadeSelecionadaId: $this->unidadeSelecionadaId,
            planoEntregaSelecionadoId: $this->planoEntregaSelecionadoId,
            dataInicio: $dataInicio,
            dataFim: $dataFim,
            planoUnidadeId: $planoUnidadeId,
        );
    }

    /** @param array<string, mixed> $data */
    public static function fromRequest(array $data, string $planoEntregaId, string $entregaId): self
    {
        return new self(
            planoEntregaId: $planoEntregaId,
            entregaId: $entregaId,
            tipo: TipoVinculo::from((string) ($data['tipo'] ?? '')),
            planejamentoId: self::nullableString($data['planejamento_id'] ?? null),
            parentId: self::nullableString($data['parent_id'] ?? null),
            unidadeSelecionadaId: self::nullableString($data['unidade_id'] ?? null),
            planoEntregaSelecionadoId: self::nullableString($data['plano_entrega_selecionado_id'] ?? null),
        );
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
