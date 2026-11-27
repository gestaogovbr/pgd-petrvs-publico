<?php

declare(strict_types=1);

namespace App\V2\AcompanhamentoEspecial\DTOs;

use App\Enums\EntregaSituacao;
use JsonSerializable;

/**
 * Linha da tabela de Entregas do Acompanhamento Especial (RN43):
 * mesma estrutura da Tela Específica do PE, acrescida de Plano e Categoria.
 *
 * `unidade_id` é a unidade executora do Plano de Entrega (agrupamento por Unidade),
 * não a unidade demandante da entrega (`demandanteHierarquia`).
 */
final class AcompanhamentoEspecialEntregaRowDTO implements JsonSerializable
{
    /**
     * @param list<array{nome: string}> $participantes
     */
    public function __construct(
        public readonly string $id,
        public readonly string $entregaNome,
        public readonly string $unidade_id,
        public readonly string $unidadeNome,
        public readonly string $unidadeSigla,
        public readonly ?string $unidadePaiId,
        public readonly string $unidadePath,
        public readonly bool $unidadeInstituidora,
        public readonly string $demandanteHierarquia,
        public readonly ?string $data_inicio,
        public readonly ?string $data_fim,
        public readonly string $tipo_meta,
        public readonly float $meta_valor,
        public readonly float $progresso_inicio,
        public readonly float $valor_atingido,
        public readonly float $esforco_planejado,
        public readonly float $esforco_realizado,
        public readonly bool $repeticao_ativa,
        public readonly bool $vinculo_planejamento,
        public readonly bool $vinculo_cadeia_valor,
        public readonly bool $vinculo_entrega_superior,
        public readonly bool $vinculo_entrega_subordinada,
        public readonly ?string $ponto_focal_nome,
        public readonly string $situacao,
        public readonly string $situacao_label,
        public readonly ?string $situacao_complementar,
        public readonly array $participantes,
        public readonly string $plano_id,
        public readonly string $plano_numero,
        public readonly string $plano_nome,
        public readonly string $plano_rotulo,
        public readonly ?string $categoria_id,
        public readonly ?string $categoria_nome,
        public readonly ?string $categoria_cor,
    ) {}

    /**
     * @param list<array{nome: string}> $participantes
     */
    public static function fromQueryRow(object $row, array $participantes = [], ?string $situacaoComplementar = null): self
    {
        $tipoIndicador = (($row->tipo_indicador ?? null) === 'PORCENTAGEM') ? 'PORCENTAGEM' : 'QUANTIDADE';
        $chave = $tipoIndicador === 'PORCENTAGEM' ? 'porcentagem' : 'quantitativo';

        $meta = self::decodeJson($row->meta ?? null);
        $realizado = self::decodeJson($row->realizado ?? null);
        $progressoInicioJson = self::decodeJson($row->progresso_inicio ?? null);

        $situacao = self::resolverSituacao($row->situacao ?? null);

        return new self(
            id: (string) ($row->id ?? ''),
            entregaNome: (string) ($row->entrega_nome ?? ''),
            unidade_id: (string) ($row->unidade_id ?? $row->plano_unidade_id ?? ''),
            unidadeNome: (string) ($row->unidade_nome ?? ''),
            unidadeSigla: (string) ($row->unidade_sigla ?? ''),
            unidadePaiId: self::nullableString($row->unidade_pai_id ?? null),
            unidadePath: (string) ($row->unidade_path ?? ''),
            unidadeInstituidora: ((int) ($row->unidade_instituidora ?? 0)) === 1,
            demandanteHierarquia: (string) ($row->demandante_hierarquia ?? ''),
            data_inicio: self::nullableString($row->data_inicio ?? null),
            data_fim: self::nullableString($row->data_fim ?? null),
            tipo_meta: $tipoIndicador,
            meta_valor: self::valorNumerico($meta, $chave),
            progresso_inicio: self::valorNumerico($progressoInicioJson, $chave),
            valor_atingido: self::valorNumerico($realizado, $chave),
            esforco_planejado: round((float) ($row->esforco_planejado ?? 0), 1),
            esforco_realizado: round((float) ($row->esforco_realizado ?? 0), 1),
            repeticao_ativa: (bool) ($row->repeticao_ativa ?? false),
            vinculo_planejamento: (bool) ($row->vinculo_planejamento ?? false),
            vinculo_cadeia_valor: (bool) ($row->vinculo_cadeia_valor ?? false),
            vinculo_entrega_superior: (bool) ($row->vinculo_entrega_superior ?? false),
            vinculo_entrega_subordinada: (bool) ($row->vinculo_entrega_subordinada ?? false),
            ponto_focal_nome: self::nullableString($row->ponto_focal_nome ?? null),
            situacao: $situacao->value,
            situacao_label: $situacao->label(),
            situacao_complementar: $situacaoComplementar,
            participantes: $participantes,
            plano_id: (string) ($row->plano_id ?? ''),
            plano_numero: (string) ($row->plano_numero ?? ''),
            plano_nome: (string) ($row->plano_nome ?? ''),
            plano_rotulo: self::formatPlanoRotulo(
                (string) ($row->plano_nome ?? ''),
                (string) ($row->plano_numero ?? ''),
            ),
            categoria_id: self::nullableString($row->categoria_id ?? null),
            categoria_nome: self::nullableString($row->categoria_nome ?? null),
            categoria_cor: self::nullableString($row->categoria_cor ?? null),
        );
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return [
            'id' => $this->id,
            'entregaNome' => $this->entregaNome,
            'unidade_id' => $this->unidade_id,
            'unidadeNome' => $this->unidadeNome,
            'unidadeSigla' => $this->unidadeSigla,
            'demandanteHierarquia' => $this->demandanteHierarquia,
            'data_inicio' => $this->data_inicio,
            'data_fim' => $this->data_fim,
            'tipo_meta' => $this->tipo_meta,
            'meta_valor' => $this->meta_valor,
            'progresso_inicio' => $this->progresso_inicio,
            'valor_atingido' => $this->valor_atingido,
            'esforco_planejado' => $this->esforco_planejado,
            'esforco_realizado' => $this->esforco_realizado,
            'repeticao_ativa' => $this->repeticao_ativa,
            'vinculo_planejamento' => $this->vinculo_planejamento,
            'vinculo_cadeia_valor' => $this->vinculo_cadeia_valor,
            'vinculo_entrega_superior' => $this->vinculo_entrega_superior,
            'vinculo_entrega_subordinada' => $this->vinculo_entrega_subordinada,
            'ponto_focal_nome' => $this->ponto_focal_nome,
            'situacao' => $this->situacao,
            'situacao_label' => $this->situacao_label,
            'situacao_complementar' => $this->situacao_complementar,
            'participantes' => $this->participantes,
            'plano_id' => $this->plano_id,
            'plano_numero' => $this->plano_numero,
            'plano_nome' => $this->plano_nome,
            'plano_rotulo' => $this->plano_rotulo,
            'categoria_id' => $this->categoria_id,
            'categoria_nome' => $this->categoria_nome,
            'categoria_cor' => $this->categoria_cor,
        ];
    }

    /** @return array<string, mixed> */
    private static function decodeJson(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }
        if (is_string($value) && $value !== '') {
            $decoded = json_decode($value, true);

            return is_array($decoded) ? $decoded : [];
        }

        return [];
    }

    /** @param array<string, mixed> $json */
    private static function valorNumerico(array $json, string $chave): float
    {
        return (float) ($json[$chave] ?? $json['quantitativo'] ?? $json['porcentagem'] ?? 0);
    }

    private static function resolverSituacao(mixed $valor): EntregaSituacao
    {
        if (is_string($valor) && $valor !== '') {
            $situacao = EntregaSituacao::tryFrom($valor);
            if ($situacao !== null) {
                return $situacao;
            }
        }

        return EntregaSituacao::INCLUIDA;
    }

    private static function formatPlanoRotulo(string $nome, string $numero): string
    {
        $nome = trim($nome);
        $numero = trim($numero);
        if ($numero !== '' && $nome !== '') {
            return $numero . ' — ' . $nome;
        }

        return $numero !== '' ? $numero : ($nome !== '' ? $nome : '-');
    }

    private static function nullableString(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return (string) $value;
    }
}
