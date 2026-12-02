<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Avaliacao\Validators;

use App\Exceptions\NotFoundException;
use App\Exceptions\ValidateException;
use App\Models\PlanoEntrega;
use App\Models\TipoAvaliacaoNota;
use App\V2\PlanoEntrega\Avaliacao\DTOs\PlanoEntregaAvaliacaoStoreDTO;
use App\V2\PlanoEntrega\PlanoEntregaStatusPolicy;

/**
 * #2461 RN64/RN65: regras de negócio para avaliar o Plano de Entregas.
 * - o plano deve estar Aguardando Avaliação (CONCLUIDO);
 * - a nota deve pertencer à escala do regramento (programa) do plano;
 * - justificativa obrigatória quando a nota exigir (justifica).
 */
class PlanoEntregaAvaliacaoStoreValidator
{
    public function __construct(
        private readonly PlanoEntregaStatusPolicy $statusPolicy,
    ) {}

    public function validar(PlanoEntrega $plano): void
    {
        if (!$this->statusPolicy->isAguardandoAvaliacao($plano->status)) {
            throw new ValidateException('O Plano de Entregas precisa estar Aguardando Avaliação para ser avaliado.');
        }
    }

    public function validarNota(PlanoEntrega $plano, PlanoEntregaAvaliacaoStoreDTO $dto): TipoAvaliacaoNota
    {
        $nota = TipoAvaliacaoNota::find($dto->tipoAvaliacaoNotaId);

        if ($nota === null) {
            throw new NotFoundException('Nota de avaliação não encontrada.');
        }

        $programa = $plano->relationLoaded('programa')
            ? $plano->programa
            : $plano->load('programa')->programa;

        if ($nota->tipo_avaliacao_id !== $programa->tipo_avaliacao_plano_entrega_id) {
            throw new ValidateException('A nota de avaliação não pertence à escala do regramento deste Plano de Entregas.');
        }

        // Art. 22, IV (IN): justificativa obrigatória exclusivamente nos casos de
        // descumprimento — notas que não aprovam (ex.: Inadequado, Não executado).
        if (!$nota->aprova && empty($dto->justificativa)) {
            throw new ValidateException('A justificativa é obrigatória para esta nota de avaliação.');
        }

        return $nota;
    }
}
