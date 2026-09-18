<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega;

use App\Enums\PlanoEntregaStatus;
use App\Exceptions\ValidateException;
use App\Models\PlanoEntrega;
use App\Repository\PlanoEntregaRepository;
use App\Repository\UnidadeRepository;
use App\V2\PlanoEntrega\DTOs\PlanoEntregaUpdateDTO;
use App\V2\PlanoEntrega\Validators\PlanoEntregaLifecycleAuthorizationValidator;
use App\V2\PlanoEntrega\Validators\PlanoEntregaUpdateValidator;
use App\V2\StatusService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Ações de ciclo de vida do Plano de Entregas (ciclo-de-vida.md).
 *
 * Cada ação: autoriza (validator) → valida guard de status/requisitos →
 * aplica a transição via StatusService (registra histórico) em transação.
 */
class PlanoEntregaLifecycleService
{
    public function __construct(
        private readonly PlanoEntregaRepository $planoEntregaRepository,
        private readonly UnidadeRepository $unidadeRepository,
        private readonly PlanoEntregaLifecycleAuthorizationValidator $authorizationValidator,
        private readonly PlanoEntregaStatusPolicy $statusPolicy,
        private readonly StatusService $statusService,
        private readonly PlanoEntregaUpdateValidator $updateValidator,
    ) {}

    /**
     * RN14-RN22: edita o plano (Rascunho ou Em Execução) sem alterar o status (RN17).
     */
    public function editar(PlanoEntregaUpdateDTO $dto): PlanoEntrega
    {
        $plano = $this->authorizationValidator->autorizarGestao(
            $dto->id,
            (string) Auth::id(),
            'Usuário sem atribuição de gestão na unidade executora do plano de entregas.',
        );

        $this->updateValidator->validar($dto, $plano);

        $atualizado = $this->planoEntregaRepository->update($dto->id, $dto->toArray());

        return $atualizado ?? $plano;
    }

    /**
     * RN29-RN36: envia para homologação. Quando a unidade executora é imediatamente
     * subordinada à unidade máxima do órgão, o plano é dispensado de homologação e
     * passa direto para Em execução (ATIVO).
     */
    public function enviarHomologacao(string $planoEntregaId): PlanoEntrega
    {
        $plano = $this->authorizationValidator->autorizarGestao(
            $planoEntregaId,
            (string) Auth::id(),
            'Usuário sem atribuição de chefia na unidade executora do plano de entregas.',
        );

        if (!$this->statusPolicy->isRascunho($plano->status)) {
            throw new ValidateException('O envio para homologação só é permitido para planos em Rascunho.');
        }

        if ($this->contarEntregas($plano->id) === 0) {
            throw new ValidateException('O Plano de Entregas deve possuir ao menos uma Entrega para ser enviado para homologação.');
        }

        $dispensado = $this->isImediatamenteSubordinadaAUnidadeMaxima($plano->unidade_id);
        $novoStatus = $dispensado ? PlanoEntregaStatus::ATIVO->value : PlanoEntregaStatus::HOMOLOGANDO->value;
        $justificativa = $dispensado
            ? 'Plano dispensado de homologação; enviado diretamente para execução.'
            : 'Plano enviado para homologação.';

        return DB::transaction(function () use ($plano, $novoStatus, $justificativa) {
            $this->statusService->atualizaStatus($plano, $novoStatus, $justificativa);

            return $plano;
        });
    }

    /**
     * RN37-RN41: cancela o envio para homologação, retornando o plano a Rascunho.
     */
    public function cancelarHomologacao(string $planoEntregaId): PlanoEntrega
    {
        $plano = $this->authorizationValidator->autorizarGestao(
            $planoEntregaId,
            (string) Auth::id(),
            'Usuário sem atribuição de chefia na unidade executora do plano de entregas.',
        );

        if (!$this->statusPolicy->isAguardandoHomologacao($plano->status)) {
            throw new ValidateException('O cancelamento só é permitido para planos Aguardando Homologação.');
        }

        return DB::transaction(function () use ($plano) {
            $this->statusService->atualizaStatus(
                $plano,
                PlanoEntregaStatus::INCLUIDO->value,
                'Envio para homologação cancelado; plano retornado ao planejamento.',
            );

            return $plano;
        });
    }

    /**
     * RN42-RN46: homologa o plano (chefia de unidade superior), passando-o para execução.
     */
    public function homologar(string $planoEntregaId): PlanoEntrega
    {
        $plano = $this->authorizationValidator->autorizarHomologacao($planoEntregaId, (string) Auth::id());

        if (!$this->statusPolicy->isAguardandoHomologacao($plano->status)) {
            throw new ValidateException('A homologação só é permitida para planos Aguardando Homologação.');
        }

        return DB::transaction(function () use ($plano) {
            $this->statusService->atualizaStatus(
                $plano,
                PlanoEntregaStatus::ATIVO->value,
                'Plano homologado; disponível para vinculação de Planos de Trabalho.',
            );

            return $plano;
        });
    }

    /**
     * RN24-RN28: exclui definitivamente o plano (apenas em Rascunho) e suas entregas.
     */
    public function excluir(string $planoEntregaId): void
    {
        $plano = $this->authorizationValidator->autorizarGestao(
            $planoEntregaId,
            (string) Auth::id(),
            'Usuário sem atribuição de chefia na unidade executora do plano de entregas.',
        );

        if (!$this->statusPolicy->isRascunho($plano->status)) {
            throw new ValidateException('A exclusão só é permitida para planos em Rascunho.');
        }

        DB::transaction(function () use ($plano) {
            $this->planoEntregaRepository->delete($plano->id);
        });
    }

    /**
     * RN69-RN74: arquiva o plano (somente Avaliado), mantendo o status.
     */
    public function arquivar(string $planoEntregaId): PlanoEntrega
    {
        $plano = $this->authorizationValidator->autorizarGestao(
            $planoEntregaId,
            (string) Auth::id(),
            'Usuário sem atribuição de gestão na unidade executora do plano de entregas.',
        );

        if (!$this->statusPolicy->isAvaliado($plano->status)) {
            throw new ValidateException('Somente planos Avaliados podem ser arquivados.');
        }

        if ($plano->data_arquivamento !== null) {
            throw new ValidateException('O Plano de Entregas já está arquivado.');
        }

        $atualizado = $this->planoEntregaRepository->update($plano->id, ['data_arquivamento' => now()]);

        return $atualizado ?? $plano;
    }

    /**
     * RN75-RN80: desarquiva o plano (remove a marcação Arquivado).
     */
    public function desarquivar(string $planoEntregaId): PlanoEntrega
    {
        $plano = $this->authorizationValidator->autorizarGestao(
            $planoEntregaId,
            (string) Auth::id(),
            'Usuário sem atribuição de gestão na unidade executora do plano de entregas.',
        );

        if ($plano->data_arquivamento === null) {
            throw new ValidateException('O Plano de Entregas não está arquivado.');
        }

        $atualizado = $this->planoEntregaRepository->update($plano->id, ['data_arquivamento' => null]);

        return $atualizado ?? $plano;
    }

    /**
     * RN47-RN51: envia o plano para avaliação (Em Execução → Aguardando Avaliação/CONCLUIDO).
     *
     * TODO(#2461 RN49): exigir que todas as Entregas estejam na situação Finalizada
     * quando o modelo de situação da Entrega estiver disponível.
     */
    public function enviarAvaliacao(string $planoEntregaId): PlanoEntrega
    {
        $plano = $this->authorizationValidator->autorizarGestao(
            $planoEntregaId,
            (string) Auth::id(),
            'Usuário sem atribuição de chefia na unidade executora do plano de entregas.',
        );

        if (!$this->statusPolicy->isEmExecucao($plano->status)) {
            throw new ValidateException('O envio para avaliação só é permitido para planos Em Execução.');
        }

        return DB::transaction(function () use ($plano) {
            $this->statusService->atualizaStatus(
                $plano,
                PlanoEntregaStatus::CONCLUIDO->value,
                'Plano enviado para avaliação do nível hierárquico superior.',
            );

            return $plano;
        });
    }

    /**
     * RN52-RN56: cancela o envio para avaliação (Aguardando Avaliação → Em Execução).
     */
    public function cancelarEnvioAvaliacao(string $planoEntregaId): PlanoEntrega
    {
        $plano = $this->authorizationValidator->autorizarGestao(
            $planoEntregaId,
            (string) Auth::id(),
            'Usuário sem atribuição de chefia na unidade executora do plano de entregas.',
        );

        if (!$this->statusPolicy->isAguardandoAvaliacao($plano->status)) {
            throw new ValidateException('O cancelamento só é permitido para planos Aguardando Avaliação.');
        }

        return DB::transaction(function () use ($plano) {
            $this->statusService->atualizaStatus(
                $plano,
                PlanoEntregaStatus::ATIVO->value,
                'Envio para avaliação cancelado; plano retornado à execução.',
            );

            return $plano;
        });
    }

    private function contarEntregas(string $planoEntregaId): int
    {
        return $this->planoEntregaRepository->findAllEntregasByPlanoId($planoEntregaId)->count();
    }

    /**
     * Unidade executora imediatamente subordinada à unidade máxima do órgão:
     * a linha ascendente (raiz → executora) possui no máximo dois níveis
     * (a própria unidade máxima e a executora).
     */
    private function isImediatamenteSubordinadaAUnidadeMaxima(string $unidadeId): bool
    {
        return count($this->unidadeRepository->linhaAscendente($unidadeId)) <= 2;
    }
}
