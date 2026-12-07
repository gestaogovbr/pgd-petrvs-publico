<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Ciencia;

use App\Models\Audit;
use App\Models\PlanoEntrega;
use App\Models\PlanoEntregaEntrega;
use App\Repository\PlanoEntregaCienciaRepository;
use App\Repository\UnidadeRepository;

/**
 * #2461 RN28-RN31: registro da pendência de Ciência para a chefia da unidade
 * imediatamente superior à executora do Plano de Entregas.
 *
 * Centraliza a criação da pendência (antes duplicada entre a edição do PE e as
 * alterações das Entregas): resolve a unidade superior, localiza o registro de
 * auditoria (audits) que originou a alteração e cria a ciência vinculada a ele.
 *
 * A ciência é posterior e apenas informativa — não reverte a alteração aplicada.
 */
class PlanoEntregaCienciaRegistrar
{
    public function __construct(
        private readonly PlanoEntregaCienciaRepository $cienciaRepository,
        private readonly UnidadeRepository $unidadeRepository,
    ) {}

    /**
     * Registra a ciência da edição do próprio Plano de Entregas (evento no PE).
     */
    public function registrarEdicaoPlano(PlanoEntrega $plano): void
    {
        $this->registrar($plano, PlanoEntrega::class, $plano->id, 'updated');
    }

    /**
     * Registra a ciência da inclusão de uma nova Entrega (evento created na Entrega).
     */
    public function registrarInclusaoEntrega(PlanoEntrega $plano, PlanoEntregaEntrega $entrega): void
    {
        $this->registrar($plano, PlanoEntregaEntrega::class, $entrega->id, 'created');
    }

    /**
     * Registra a ciência da alteração dos campos de meta de uma Entrega
     * (evento updated na Entrega).
     */
    public function registrarAlteracaoMetaEntrega(PlanoEntrega $plano, PlanoEntregaEntrega $entrega): void
    {
        $this->registrar($plano, PlanoEntregaEntrega::class, $entrega->id, 'updated');
    }

    /**
     * Cria a pendência de ciência para a unidade imediatamente superior, vinculada ao
     * último registro de auditoria do tipo/evento informados. Não faz nada quando não
     * há unidade superior ou quando o audit correspondente não foi encontrado.
     */
    private function registrar(PlanoEntrega $plano, string $auditableType, string $auditableId, string $evento): void
    {
        $unidadeSuperiorId = $this->unidadeImediatamenteSuperior($plano->unidade_id);

        if ($unidadeSuperiorId === null) {
            return;
        }

        $auditId = $this->auditIdDaUltimaAlteracao($auditableType, $auditableId, $evento);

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

    private function auditIdDaUltimaAlteracao(string $auditableType, string $auditableId, string $evento): ?int
    {
        $audit = Audit::query()
            ->where('auditable_type', $auditableType)
            ->where('auditable_id', $auditableId)
            ->where('event', $evento)
            ->orderByDesc('id')
            ->first();

        return $audit?->id;
    }
}
