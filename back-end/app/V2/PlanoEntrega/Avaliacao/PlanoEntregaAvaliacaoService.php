<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Avaliacao;

use App\Models\Avaliacao;
use App\Models\PlanoEntrega;
use App\Repository\AvaliacaoRepository;
use App\Repository\PlanoEntregaRepository;
use App\V2\PlanoEntrega\Avaliacao\DTOs\PlanoEntregaAvaliacaoCancelamentoDTO;
use App\V2\PlanoEntrega\Avaliacao\DTOs\PlanoEntregaAvaliacaoStoreDTO;
use App\V2\PlanoEntrega\Avaliacao\Validators\PlanoEntregaAvaliacaoCancelamentoValidator;
use App\V2\PlanoEntrega\Avaliacao\Validators\PlanoEntregaAvaliacaoStoreValidator;
use App\V2\PlanoEntrega\StatusTemplate;
use App\V2\PlanoEntrega\Validators\PlanoEntregaLifecycleAuthorizationValidator;
use Illuminate\Support\Facades\DB;

/**
 * #2461 RN64/RN65: avaliação do Plano de Entregas pela chefia do nível
 * hierárquico superior. Persiste o registro em `avaliacoes`, vincula a avaliação
 * vigente ao plano (avaliacao_id) e transiciona Aguardando Avaliação → Avaliado.
 */
class PlanoEntregaAvaliacaoService
{
    public function __construct(
        private readonly PlanoEntregaLifecycleAuthorizationValidator $authValidator,
        private readonly PlanoEntregaAvaliacaoStoreValidator $storeValidator,
        private readonly PlanoEntregaAvaliacaoCancelamentoValidator $cancelamentoValidator,
        private readonly AvaliacaoRepository $avaliacaoRepository,
        private readonly PlanoEntregaRepository $planoEntregaRepository,
    ) {}

    public function avaliar(PlanoEntregaAvaliacaoStoreDTO $dto): Avaliacao
    {
        $plano = $this->authValidator->autorizarAvaliacao($dto->planoEntregaId, $dto->avaliadorId);
        $this->storeValidator->validar($plano);
        $nota = $this->storeValidator->validarNota($plano, $dto);
        $dto = $dto->withNota($nota);

        return DB::transaction(function () use ($dto, $plano) {
            $avaliacao = $this->avaliacaoRepository->create($dto->toPersistArray());

            $this->planoEntregaRepository->update($plano->id, ['avaliacao_id' => $avaliacao->id]);

            StatusTemplate::avaliado($plano);

            return $avaliacao;
        });
    }

    /**
     * #2498 RN63-68: cancela a avaliação vigente (exclusivo do Administrador Master).
     * Invalida a avaliação preservando-a no histórico como Cancelada (justificativa,
     * usuário, data), desvincula do plano e retorna o status para Aguardando Avaliação.
     */
    public function cancelarAvaliacao(PlanoEntregaAvaliacaoCancelamentoDTO $dto): PlanoEntrega
    {
        $plano = $this->cancelamentoValidator->autorizar($dto->planoEntregaId);
        $this->cancelamentoValidator->validar($plano);

        return DB::transaction(function () use ($dto, $plano) {
            if ($plano->avaliacao_id !== null) {
                // RN68.II-IV: preserva a avaliação no histórico marcada como Cancelada.
                $this->avaliacaoRepository->update($plano->avaliacao_id, [
                    'cancelada_em' => now(),
                    'cancelada_por_id' => $dto->usuarioId,
                    'justificativa_cancelamento' => $dto->justificativa,
                ]);
            }

            // RN68.I: desvincula a avaliação cancelada e retorna a Aguardando Avaliação.
            $this->planoEntregaRepository->update($plano->id, ['avaliacao_id' => null]);

            StatusTemplate::avaliacaoCancelada($plano, $dto->justificativa);

            return $plano;
        });
    }
}
