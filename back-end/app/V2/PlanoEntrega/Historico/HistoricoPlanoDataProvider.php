<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Historico;

use App\Models\Audit;
use App\Models\PlanoEntrega;
use App\Models\PlanoEntregaEntrega;
use App\Repository\AvaliacaoRepository;
use App\Repository\PlanoEntregaCienciaRepository;
use Illuminate\Database\Eloquent\Collection;

/**
 * #2461 RN66-69: "log-lite" do bloco Histórico da Tela Específica do Plano de Entregas.
 *
 * Responsabilidade: AQUISIÇÃO DE DADOS (acesso à fonte) e orquestração.
 * Busca a auditoria (tabela audits, owen-it) do PE e de suas Entregas, as ciências e as
 * avaliações (repositórios), e delega toda a interpretação/formatação em memória ao
 * {@see HistoricoPlanoFormatter}.
 *
     * @deprecated Bloco Histórico removido da Tela Específica do PE v2 (endpoint removido
     *             em routes/api_tenant/v2/plano-entrega.php). Sem consumidor no front-end;
     *             mantido temporariamente para eventual reuso.
 */
class HistoricoPlanoDataProvider
{
    public function __construct(
        private readonly PlanoEntregaCienciaRepository $cienciaRepository,
        private readonly AvaliacaoRepository $avaliacaoRepository,
        private readonly HistoricoPlanoFormatter $formatter,
    ) {}

    /**
     * @deprecated Bloco Histórico removido da Tela Específica do PE v2 (endpoint removido
     *             em routes/api_tenant/v2/plano-entrega.php). Sem consumidor no front-end;
     *             mantido temporariamente para eventual reuso.
     *
     * @return array<int, array{acao: string, data_hora: ?string, responsavel: ?string, especificacao: string, ciencia?: ?string}>
     */
    public function historico(PlanoEntrega $plano): array
    {
        $entregaIds = PlanoEntregaEntrega::where('plano_entrega_id', $plano->id)
            ->pluck('id')
            ->all();

        $audits = $this->buscarAudits($plano, $entregaIds);

        // #2461 RN31: ciências indexadas por audit_id da edição que as originou.
        $cienciasPorAudit = $this->cienciaRepository->indexadasPorAudit($plano->id);

        // #2498 RN68: avaliações (inclusive canceladas) para a Especificação de Avaliação/Cancelamento.
        $avaliacoesPorId = $this->avaliacaoRepository->findAllByPlanoEntrega($plano->id)
            ->keyBy(fn ($avaliacao) => (string) $avaliacao->id)
            ->all();

        $linhas = [];
        foreach ($audits as $audit) {
            $linha = $this->formatter->linha($audit, $cienciasPorAudit[$audit->id] ?? null, $avaliacoesPorId);
            if ($linha !== null) {
                $linhas[] = $linha;
            }
        }

        return $linhas;
    }

    /**
     * Aquisição: auditoria do PE e de suas Entregas, em ordem cronológica.
     *
     * @param array<int, string> $entregaIds
     * @return Collection<int, Audit>
     */
    private function buscarAudits(PlanoEntrega $plano, array $entregaIds): Collection
    {
        return Audit::query()
            ->with('user:id,nome')
            ->where(function ($q) use ($plano, $entregaIds) {
                $q->where(function ($pe) use ($plano) {
                    $pe->where('auditable_type', PlanoEntrega::class)
                        ->where('auditable_id', $plano->id);
                });
                if (!empty($entregaIds)) {
                    $q->orWhere(function ($ent) use ($entregaIds) {
                        $ent->where('auditable_type', PlanoEntregaEntrega::class)
                            ->whereIn('auditable_id', $entregaIds);
                    });
                }
            })
            ->orderBy('created_at')
            ->get();
    }
}
