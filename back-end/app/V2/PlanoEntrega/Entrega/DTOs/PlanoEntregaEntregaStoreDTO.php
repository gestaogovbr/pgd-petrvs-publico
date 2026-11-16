<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega\DTOs;

use App\Enums\RepeticaoUnidade;
use App\Enums\TipoMeta;
use App\Models\PlanoEntregaEntrega;
use Carbon\Carbon;

class PlanoEntregaEntregaStoreDTO
{
    public function __construct(
        public readonly string $planoEntregaId,
        public readonly string $descricaoEntrega,
        public readonly string $descricao,
        public readonly string $dataInicio,
        public readonly string $dataFim,
        public readonly bool $iniciarAutomaticamente,
        public readonly TipoMeta $tipoMeta,
        public readonly float $metaValor,
        public readonly float $progressoInicio,
        public readonly string $descricaoMeta,
        public readonly bool $repeticaoAtiva,
        public readonly ?int $repeticaoValor,
        public readonly ?RepeticaoUnidade $repeticaoUnidade,
        public readonly string $demandanteId,
        public readonly string $destinatario,
    ) {}

    public static function fromArray(array $data, string $planoEntregaId): self
    {
        return new self(
            planoEntregaId: $planoEntregaId,
            descricaoEntrega: $data['descricao_entrega'],
            descricao: $data['descricao'],
            dataInicio: $data['data_inicio'],
            dataFim: $data['data_fim'],
            iniciarAutomaticamente: (bool) ($data['iniciar_automaticamente'] ?? false),
            tipoMeta: TipoMeta::from($data['tipo_meta']),
            metaValor: (float) $data['meta_valor'],
            progressoInicio: (float) $data['progresso_inicio'],
            descricaoMeta: $data['descricao_meta'],
            repeticaoAtiva: (bool) ($data['repeticao_ativa'] ?? false),
            repeticaoValor: isset($data['repeticao_valor']) ? (int) $data['repeticao_valor'] : null,
            repeticaoUnidade: isset($data['repeticao_unidade']) ? RepeticaoUnidade::from($data['repeticao_unidade']) : null,
            demandanteId: $data['demandante_id'],
            destinatario: $data['destinatario'],
        );
    }

    /** @return array<string, mixed> */
    public function toModelArray(): array
    {
        $chave = $this->tipoMeta->chaveValor();

        return [
            'plano_entrega_id' => $this->planoEntregaId,
            'descricao_entrega' => $this->descricaoEntrega,
            'descricao' => $this->descricao,
            'data_inicio' => Carbon::parse($this->dataInicio)->format('Y-m-d'),
            'data_fim' => Carbon::parse($this->dataFim)->format('Y-m-d'),
            'iniciar_automaticamente' => $this->iniciarAutomaticamente,
            'meta' => [$chave => $this->metaValor],
            'realizado' => [$chave => 0],
            'progresso_inicio' => [$chave => $this->progressoInicio],
            'descricao_meta' => $this->descricaoMeta,
            'repeticao_ativa' => $this->repeticaoAtiva,
            'repeticao_valor' => $this->repeticaoAtiva ? $this->repeticaoValor : null,
            'repeticao_unidade' => $this->repeticaoAtiva ? $this->repeticaoUnidade?->value : null,
            'unidade_id' => $this->demandanteId,
            'destinatario' => $this->destinatario,
            'situacao' => \App\Enums\EntregaSituacao::INCLUIDA->value,
        ];
    }

    /**
     * Reconstrói o payload de cadastro a partir de um registro persistido, para
     * reaplicar as regras do store sobre os dados já salvos (ex.: envio para
     * homologação). Preserva valores ausentes como null para que as regras
     * `required` do formulário sejam acionadas. O tipo da meta é inferido da
     * sub-chave do JSON `meta` (RN24-B).
     *
     * @return array<string, mixed>
     */
    public static function dadosParaValidacao(PlanoEntregaEntrega $entrega): array
    {
        $meta = self::jsonParaArray($entrega->meta);
        $progressoInicio = self::jsonParaArray($entrega->progresso_inicio);
        $tipoMeta = array_key_exists('porcentagem', $meta) ? TipoMeta::PORCENTAGEM : TipoMeta::QUANTIDADE;
        $chave = $tipoMeta->chaveValor();

        return [
            'descricao' => $entrega->descricao,
            'descricao_entrega' => $entrega->descricao_entrega,
            'data_inicio' => $entrega->data_inicio,
            'data_fim' => $entrega->data_fim,
            'iniciar_automaticamente' => (bool) $entrega->iniciar_automaticamente,
            'tipo_meta' => $tipoMeta->value,
            'meta_valor' => $meta[$chave] ?? null,
            'progresso_inicio' => $progressoInicio[$chave] ?? null,
            'descricao_meta' => $entrega->descricao_meta,
            'repeticao_ativa' => (bool) $entrega->repeticao_ativa,
            'repeticao_valor' => $entrega->repeticao_valor,
            'repeticao_unidade' => $entrega->repeticao_unidade,
            'demandante_id' => $entrega->unidade_id,
            'destinatario' => $entrega->destinatario,
        ];
    }

    /**
     * Normaliza o valor de uma coluna JSON (meta/progresso) para array associativo.
     * O cast AsJson devolve stdClass (json_decode sem associative).
     *
     * @return array<string, mixed>
     */
    private static function jsonParaArray(mixed $json): array
    {
        if (is_array($json)) {
            return $json;
        }

        if (is_object($json)) {
            return (array) $json;
        }

        if (is_string($json) && $json !== '') {
            $decoded = json_decode($json, true);

            return is_array($decoded) ? $decoded : [];
        }

        return [];
    }
}
