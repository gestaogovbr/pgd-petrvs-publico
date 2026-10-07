<?php

declare(strict_types=1);

namespace App\V2\AcompanhamentoEspecial\DTOs;

use App\V2\RelatorioEntrega\Support\RelatorioEntregaMetaHelper;
use App\V2\RelatorioEntrega\Support\RelatorioEntregaSituacaoHelper;
use App\V2\RelatorioEntrega\Support\RelatorioEntregaTipoMetaHelper;
use JsonSerializable;

final class AcompanhamentoEspecialEntregaRowDTO implements JsonSerializable
{
    public const TIPO_INDICADOR_PORCENTAGEM = 'PORCENTAGEM';

    public const TIPO_INDICADOR_QUALITATIVO = 'QUALITATIVO';

    /**
     * @param list<array<string, mixed>> $etiquetas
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
        public readonly string $destinatario,
        public readonly array $etiquetas,
        public readonly ?string $data_inicio,
        public readonly ?string $data_fim,
        public readonly string $meta_planejado,
        public readonly string $meta_alcancado,
        public readonly string $meta_tipo,
        public readonly string $situacao,
        public readonly string $plano_id,
        public readonly string $plano_numero,
        public readonly string $plano_nome,
        public readonly string $plano_rotulo,
        public readonly ?string $categoria_id,
        public readonly ?string $categoria_nome,
        public readonly ?string $categoria_cor,
    ) {}

    public static function fromQueryRow(object $row, string $dataConsulta): self
    {
        $tipoIndicador = is_string($row->tipo_indicador ?? null) ? $row->tipo_indicador : null;
        $temRegistroExecucao = ((int) ($row->qtd_registros_execucao ?? 0)) > 0;
        $metaPlanejado = self::valorMeta($row, 'progresso_meta', 'cadastro_meta', $tipoIndicador, $temRegistroExecucao);
        $metaAlcancado = self::valorMeta($row, 'progresso_realizado', 'cadastro_realizado', $tipoIndicador, $temRegistroExecucao);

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
            destinatario: (string) ($row->destinatario ?? ''),
            etiquetas: self::decodeEtiquetas($row->etiquetas ?? null),
            data_inicio: self::nullableString($row->data_inicio ?? null),
            data_fim: self::nullableString($row->data_fim ?? null),
            meta_planejado: self::formatMeta($metaPlanejado, $tipoIndicador),
            meta_alcancado: self::formatMeta($metaAlcancado, $tipoIndicador),
            meta_tipo: RelatorioEntregaTipoMetaHelper::label($tipoIndicador),
            situacao: RelatorioEntregaSituacaoHelper::calcular(
                self::nullableString($row->data_inicio ?? null),
                self::nullableString($row->data_fim ?? null),
                $dataConsulta,
            ),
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
            'destinatario' => $this->destinatario,
            'etiquetas' => $this->etiquetas,
            'data_inicio' => $this->data_inicio,
            'data_fim' => $this->data_fim,
            'meta_planejado' => $this->meta_planejado,
            'meta_alcancado' => $this->meta_alcancado,
            'meta_tipo' => $this->meta_tipo,
            'situacao' => $this->situacao,
            'plano_id' => $this->plano_id,
            'plano_numero' => $this->plano_numero,
            'plano_nome' => $this->plano_nome,
            'plano_rotulo' => $this->plano_rotulo,
            'categoria_id' => $this->categoria_id,
            'categoria_nome' => $this->categoria_nome,
            'categoria_cor' => $this->categoria_cor,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function decodeEtiquetas(mixed $value): array
    {
        if (is_array($value)) {
            /** @var list<array<string, mixed>> */
            return array_values($value);
        }
        if (! is_string($value) || $value === '') {
            return [];
        }
        $decoded = json_decode($value, true);

        return is_array($decoded) ? array_values($decoded) : [];
    }

    /**
     * Com registro de execução usa o progresso mais recente; sem registro, o valor do cadastro.
     */
    private static function valorMeta(
        object $row,
        string $campoProgresso,
        string $campoCadastro,
        ?string $tipoIndicador,
        bool $temRegistroExecucao,
    ): float {
        $json = $temRegistroExecucao
            ? ($row->{$campoProgresso} ?? null)
            : ($row->{$campoCadastro} ?? null);

        return RelatorioEntregaMetaHelper::valorNumericoAbsoluto($json, $tipoIndicador) ?? 0.0;
    }

    private static function formatMeta(float $valor, ?string $tipoIndicador): string
    {
        if ($tipoIndicador === self::TIPO_INDICADOR_PORCENTAGEM) {
            return rtrim(rtrim(number_format($valor, 2, ',', '.'), '0'), ',') . ' %';
        }

        if ($tipoIndicador === self::TIPO_INDICADOR_QUALITATIVO) {
            return $valor == 0.0 ? '-' : (string) $valor;
        }

        return rtrim(rtrim(number_format($valor, 2, ',', '.'), '0'), ',');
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
