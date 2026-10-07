<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Avaliacao;

use App\Models\Avaliacao;
use App\Repository\AvaliacaoRepository;
use App\Repository\PlanoEntregaRepository;
use App\V2\PlanoEntrega\Avaliacao\DTOs\PlanoEntregaAvaliacaoStoreDTO;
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
}
