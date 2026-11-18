<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega\DTOs;

/**
 * Dados da Entrega que existiam na v1 e não são tratados pelas telas v2.
 * Exibidos somente para entregas de planos criados na v1.
 */
class EntregaLegadoDTO
{
    /**
     * @param list<array{nome: string, tipo: ?string}> $produtos
     * @param list<array{texto: string, data_comentario: ?string, autor: ?string}> $comentarios
     */
    public function __construct(
        /** Tipo de indicador (VALOR/QUALITATIVO) não suportado pela v2: só nesse caso o catálogo e a meta original são relevantes. */
        public readonly bool $formatoMetaLegado,
        public readonly ?string $catalogoNome,
        public readonly ?string $tipoIndicador,
        public readonly ?string $metaOriginal,
        public readonly ?string $progressoInicioOriginal,
        public readonly ?string $realizadoOriginal,
        public readonly ?float $progressoEsperado,
        public readonly ?float $progressoRealizado,
        public readonly bool $homologado,
        public readonly ?string $entregaSuperiorNome,
        public readonly ?string $entregaSuperiorUnidadeSigla,
        public readonly ?int $entregaSuperiorPlanoNumero,
        public readonly ?string $entregaSuperiorPlanoNome,
        public readonly array $produtos,
        public readonly array $comentarios,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'formato_meta_legado' => $this->formatoMetaLegado,
            'catalogo_nome' => $this->catalogoNome,
            'tipo_indicador' => $this->tipoIndicador,
            'meta_original' => $this->metaOriginal,
            'progresso_inicio_original' => $this->progressoInicioOriginal,
            'realizado_original' => $this->realizadoOriginal,
            'progresso_esperado' => $this->progressoEsperado,
            'progresso_realizado' => $this->progressoRealizado,
            'homologado' => $this->homologado,
            'entrega_superior_nome' => $this->entregaSuperiorNome,
            'entrega_superior_unidade_sigla' => $this->entregaSuperiorUnidadeSigla,
            'entrega_superior_plano_numero' => $this->entregaSuperiorPlanoNumero,
            'entrega_superior_plano_nome' => $this->entregaSuperiorPlanoNome,
            'produtos' => $this->produtos,
            'comentarios' => $this->comentarios,
        ];
    }
}
