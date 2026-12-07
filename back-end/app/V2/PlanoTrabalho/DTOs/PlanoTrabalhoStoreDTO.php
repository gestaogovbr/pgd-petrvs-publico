<?php

declare(strict_types=1);

namespace App\V2\PlanoTrabalho\DTOs;

class PlanoTrabalhoStoreDTO
{
    public const HORAS_DIARIAS_JORNADA_INTEGRAL_PADRAO = 8.0;

    public function __construct(
        public readonly string $usuarioId,
        public readonly string $unidadeId,
        public readonly string $programaId,
        public readonly string $dataInicio,
        public readonly string $dataFim,
        public readonly string $modalidadePgd,
        public readonly string $criacaoUsuarioId,
        public readonly float $cargaHoraria = self::HORAS_DIARIAS_JORNADA_INTEGRAL_PADRAO,
        public readonly ?string $justificativaModalidade = null,
        public readonly ?string $cloneDe = null,
        public readonly bool $usarContribuicoesChefia = false,
    ) {}

    public function isPlanoCriadoParaSi(): bool
    {
        return $this->usuarioId === $this->criacaoUsuarioId;
    }

    public function isClone(): bool
    {
        return $this->cloneDe !== null;
    }

    public static function fromArray(array $data, string $criacaoUsuarioId): self
    {
        return new self(
            usuarioId: $data['usuario_id'],
            unidadeId: $data['unidade_id'],
            programaId: $data['programa_id'],
            dataInicio: $data['data_inicio'],
            dataFim: $data['data_fim'],
            modalidadePgd: $data['modalidade_pgd'],
            criacaoUsuarioId: $criacaoUsuarioId,
            cargaHoraria: (float) ($data['carga_horaria'] ?? self::HORAS_DIARIAS_JORNADA_INTEGRAL_PADRAO),
            justificativaModalidade: $data['justificativa_modalidade'] ?? null,
            cloneDe: $data['clone_de'] ?? null,
            usarContribuicoesChefia: (bool) ($data['usar_contribuicoes_chefia'] ?? false),
        );
    }

    public function withCargaHoraria(float $cargaHoraria): self
    {
        return new self(
            usuarioId: $this->usuarioId,
            unidadeId: $this->unidadeId,
            programaId: $this->programaId,
            dataInicio: $this->dataInicio,
            dataFim: $this->dataFim,
            modalidadePgd: $this->modalidadePgd,
            criacaoUsuarioId: $this->criacaoUsuarioId,
            cargaHoraria: $cargaHoraria,
            justificativaModalidade: $this->justificativaModalidade,
            cloneDe: $this->cloneDe,
            usarContribuicoesChefia: $this->usarContribuicoesChefia,
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'usuario_id' => $this->usuarioId,
            'unidade_id' => $this->unidadeId,
            'programa_id' => $this->programaId,
            'data_inicio' => $this->dataInicio,
            'data_fim' => $this->dataFim,
            'modalidade_pgd' => $this->modalidadePgd,
            'criacao_usuario_id' => $this->criacaoUsuarioId,
            'carga_horaria' => $this->cargaHoraria,
            'justificativa_modalidade' => $this->justificativaModalidade,
        ];
    }
}
