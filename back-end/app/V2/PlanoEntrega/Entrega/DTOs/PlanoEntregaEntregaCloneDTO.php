<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega\DTOs;

use App\Enums\EntregaSituacao;
use App\Models\PlanoEntregaEntrega;

/**
 * #2498 RN85/RN86/RN87/RN87-A: dados de uma Entrega a serem copiados na clonagem
 * de um Plano de Entregas.
 *
 * Copia (RN87): metas, repetição da meta, etiquetas, checklist (resetado), vínculos
 * (objetivos/processos e entregas vinculadas), descrições, destinatário, ponto focal,
 * unidade, catálogo de entrega e a hierarquia (entregas vinculadas, remapeadas no
 * service via planos_entregas_entregas_vinculos).
 *
 * NÃO copia (RN85/RN86): datas (data_inicio/data_fim), e tudo derivado de vínculo de
 * Planos de Trabalho — realizado, progresso_inicio/esperado/realizado, homologado,
 * situacao (nasce INCLUIDA), iniciada_em, finalizada_em, situacao_anterior_finalizacao.
 */
class PlanoEntregaEntregaCloneDTO
{
    /**
     * @param array<string, mixed>|null $meta
     * @param array<int, mixed>|null $etiquetas
     * @param array<int, array<string, mixed>>|null $checklist
     * @param array<int, string> $objetivosIds planejamento_objetivo_id dos vínculos de planejamento
     * @param array<int, string> $processosIds cadeia_processo_id dos vínculos de cadeia de valor
     * @param array<int, string> $vinculadasIds ids das entregas vinculadas (hierarquia) desta entrega
     */
    public function __construct(
        public readonly ?string $entregaIdOriginal,
        public readonly string $unidadeId,
        public readonly ?string $entregaId,
        public readonly ?string $pontoFocalId,
        public readonly string $descricao,
        public readonly ?string $descricaoEntrega,
        public readonly ?string $descricaoMeta,
        public readonly ?string $destinatario,
        public readonly bool $iniciarAutomaticamente,
        public readonly ?array $meta,
        public readonly ?array $etiquetas,
        public readonly ?array $checklist,
        public readonly bool $repeticaoAtiva,
        public readonly ?int $repeticaoValor,
        public readonly ?string $repeticaoUnidade,
        public readonly array $objetivosIds,
        public readonly array $processosIds,
        public readonly array $vinculadasIds = [],
    ) {}

    public static function fromEntrega(PlanoEntregaEntrega $entrega): self
    {
        return new self(
            entregaIdOriginal: $entrega->id,
            unidadeId: $entrega->unidade_id,
            entregaId: $entrega->entrega_id,
            pontoFocalId: $entrega->ponto_focal_id,
            descricao: $entrega->descricao,
            descricaoEntrega: $entrega->descricao_entrega,
            descricaoMeta: $entrega->descricao_meta,
            destinatario: $entrega->destinatario,
            iniciarAutomaticamente: (bool) $entrega->iniciar_automaticamente,
            meta: self::toArrayOrNull($entrega->meta),
            etiquetas: self::toArrayOrNull($entrega->etiquetas),
            checklist: self::resetarChecklist(self::toArrayOrNull($entrega->checklist)),
            repeticaoAtiva: (bool) $entrega->repeticao_ativa,
            repeticaoValor: $entrega->repeticao_valor !== null ? (int) $entrega->repeticao_valor : null,
            repeticaoUnidade: $entrega->repeticao_unidade,
            objetivosIds: $entrega->relationLoaded('objetivos')
                ? $entrega->objetivos->pluck('planejamento_objetivo_id')->all()
                : [],
            processosIds: $entrega->relationLoaded('processos')
                ? $entrega->processos->pluck('cadeia_processo_id')->all()
                : [],
            vinculadasIds: $entrega->relationLoaded('vinculosEntregas')
                ? $entrega->vinculosEntregas
                    ->whereNull('deleted_at')
                    ->pluck('entrega_vinculada_id')
                    ->map(static fn ($id): string => (string) $id)
                    ->all()
                : [],
        );
    }

    /**
     * Atributos para persistir a nova Entrega (sem o vínculo com o plano, que é
     * adicionado pelo repository). As datas são informadas pelo chamador (RN85/RN88):
     * data_inicio herda a data de início do novo PE; data_fim fica nula.
     *
     * @return array<string, mixed>
     */
    public function toArray(string $dataInicioPlano): array
    {
        return [
            'unidade_id' => $this->unidadeId,
            'entrega_id' => $this->entregaId,
            'ponto_focal_id' => $this->pontoFocalId,
            'descricao' => $this->descricao,
            'descricao_entrega' => $this->descricaoEntrega,
            'descricao_meta' => $this->descricaoMeta,
            'destinatario' => $this->destinatario,
            'iniciar_automaticamente' => $this->iniciarAutomaticamente,
            'meta' => $this->meta,
            'etiquetas' => $this->etiquetas,
            'checklist' => $this->checklist,
            'repeticao_ativa' => $this->repeticaoAtiva,
            'repeticao_valor' => $this->repeticaoValor,
            'repeticao_unidade' => $this->repeticaoUnidade,
            // #2498 RN85/RN88: datas não copiadas; data_inicio (NOT NULL) herda a do novo PE.
            'data_inicio' => $dataInicioPlano,
            'data_fim' => null,
            // #2498 RN86: situação nasce INCLUIDA; demais derivados de PT não copiados.
            'situacao' => EntregaSituacao::INCLUIDA->value,
            'homologado' => false,
        ];
    }

    /**
     * #2498 RN87-A: zera a marcação de realização de cada item do checklist (checked = false).
     *
     * @param array<int, array<string, mixed>>|null $checklist
     * @return array<int, array<string, mixed>>|null
     */
    private static function resetarChecklist(?array $checklist): ?array
    {
        if ($checklist === null) {
            return null;
        }

        return array_map(static function (mixed $item): mixed {
            if (is_array($item) && array_key_exists('checked', $item)) {
                $item['checked'] = false;

                return $item;
            }

            if (is_object($item) && property_exists($item, 'checked')) {
                $item->checked = false;
            }

            return $item;
        }, $checklist);
    }

    /**
     * @param mixed $value
     * @return array<mixed>|null
     */
    private static function toArrayOrNull(mixed $value): ?array
    {
        if (is_array($value)) {
            return $value;
        }

        // AsJson pode devolver stdClass; normaliza para array preservando a estrutura.
        if (is_object($value)) {
            return json_decode((string) json_encode($value), true);
        }

        return null;
    }
}
