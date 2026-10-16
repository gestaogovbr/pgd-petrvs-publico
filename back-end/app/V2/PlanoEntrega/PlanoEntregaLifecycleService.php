<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega;

use App\Exceptions\ValidateException;
use App\Models\Audit;
use App\Models\PlanoEntrega;
use App\Repository\PlanoEntregaCienciaRepository;
use App\Repository\PlanoEntregaRepository;
use App\Repository\UnidadeRepository;
use App\V2\PlanoEntrega\DTOs\PlanoEntregaUpdateDTO;
use App\V2\PlanoEntrega\Validators\PlanoEntregaLifecycleAuthorizationValidator;
use App\V2\PlanoEntrega\Validators\PlanoEntregaUpdateValidator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Ações de ciclo de vida do Plano de Entregas (#2498).
 *
 * Cada ação: autoriza (validator) → valida guard de status/requisitos →
 * aplica a transição via StatusTemplate (semântica + histórico) em transação.
 */
class PlanoEntregaLifecycleService
{
    public function __construct(
        private readonly PlanoEntregaRepository $planoEntregaRepository,
        private readonly UnidadeRepository $unidadeRepository,
        private readonly PlanoEntregaLifecycleAuthorizationValidator $authorizationValidator,
        private readonly PlanoEntregaStatusPolicy $statusPolicy,
        private readonly PlanoEntregaUpdateValidator $updateValidator,
        private readonly PlanoEntregaCienciaRepository $cienciaRepository,
    ) {}

    /**
     * RN14-RN22: edita o plano (Rascunho ou Em Execução) sem alterar o status (RN17).
     *
     * #2461 RN28-RN31: quando o plano está Em Execução, a edição gera uma pendência de
     * ciência para a chefia da unidade imediatamente superior, apontando para o registro
     * de auditoria da alteração (permite confirmar ou reverter).
     */
    public function editar(PlanoEntregaUpdateDTO $dto): PlanoEntrega
    {
        $plano = $this->authorizationValidator->autorizarGestao(
            $dto->id,
            (string) Auth::id(),
            'Usuário sem atribuição de gestão na unidade executora do plano de entregas.',
        );

        $this->updateValidator->validar($dto, $plano);

        $eraEmExecucao = $this->statusPolicy->isEmExecucao((string) $plano->status);

        return DB::transaction(function () use ($dto, $plano, $eraEmExecucao) {
            $atualizado = $this->planoEntregaRepository->update($dto->id, $dto->toArray()) ?? $plano;

            if ($eraEmExecucao) {
                $this->registrarPendenciaCiencia($atualizado);
            }

            return $atualizado;
        });
    }

    /**
     * #2461 RN29: cria a pendência de ciência para a chefia da unidade imediatamente
     * superior à executora, vinculada ao Audit da edição recém-realizada.
     */
    private function registrarPendenciaCiencia(PlanoEntrega $plano): void
    {
        $unidadeSuperiorId = $this->unidadeImediatamenteSuperior($plano->unidade_id);

        if ($unidadeSuperiorId === null) {
            return;
        }

        $auditId = $this->auditIdDaUltimaEdicao($plano->id);

        if ($auditId === null) {
            return;
        }

        $this->cienciaRepository->create([
            'plano_entrega_id' => $plano->id,
            'audit_id' => $auditId,
            'unidade_id' => $unidadeSuperiorId,
        ]);
    }

    private function unidadeImediatamenteSuperior(string $unidadeId): ?string
    {
        $unidade = $this->unidadeRepository->findById($unidadeId);

        return $unidade?->unidade_pai_id;
    }

    private function auditIdDaUltimaEdicao(string $planoEntregaId): ?int
    {
        $audit = Audit::query()
            ->where('auditable_type', PlanoEntrega::class)
            ->where('auditable_id', $planoEntregaId)
            ->where('event', 'updated')
            ->orderByDesc('id')
            ->first();

        return $audit?->id;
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
            'Usuário sem atribuição de chefia titular ou substituta na unidade executora do plano de entregas.',
            incluirDelegado: false,
        );

        if (!$this->statusPolicy->isRascunho($plano->status)) {
            throw new ValidateException('O envio para homologação só é permitido para planos em Rascunho.');
        }

        if ($this->contarEntregas($plano->id) === 0) {
            throw new ValidateException('O Plano de Entregas deve possuir ao menos uma Entrega para ser enviado para homologação.');
        }

        $dispensado = $this->isImediatamenteSubordinadaAUnidadeMaxima($plano->unidade_id);

        return DB::transaction(function () use ($plano, $dispensado) {
            $dispensado
                ? StatusTemplate::dispensadoDeHomologacao($plano)
                : StatusTemplate::enviadoParaHomologacao($plano);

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
            'Usuário sem atribuição de chefia titular ou substituta na unidade executora do plano de entregas.',
            incluirDelegado: false,
        );

        if (!$this->statusPolicy->isAguardandoHomologacao($plano->status)) {
            throw new ValidateException('O cancelamento só é permitido para planos Aguardando Homologação.');
        }

        return DB::transaction(function () use ($plano) {
            StatusTemplate::homologacaoCancelada($plano);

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
            StatusTemplate::homologado($plano);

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
            'Usuário sem atribuição de gestão na unidade executora do plano de entregas.',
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
            'Usuário sem atribuição de chefia titular ou substituta na unidade executora do plano de entregas.',
            incluirDelegado: false,
        );

        if (!$this->statusPolicy->isEmExecucao($plano->status)) {
            throw new ValidateException('O envio para avaliação só é permitido para planos Em Execução.');
        }

        return DB::transaction(function () use ($plano) {
            StatusTemplate::enviadoParaAvaliacao($plano);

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
            'Usuário sem atribuição de chefia titular ou substituta na unidade executora do plano de entregas.',
            incluirDelegado: false,
        );

        if (!$this->statusPolicy->isAguardandoAvaliacao($plano->status)) {
            throw new ValidateException('O cancelamento só é permitido para planos Aguardando Avaliação.');
        }

        return DB::transaction(function () use ($plano) {
            StatusTemplate::envioAvaliacaoCancelado($plano);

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
