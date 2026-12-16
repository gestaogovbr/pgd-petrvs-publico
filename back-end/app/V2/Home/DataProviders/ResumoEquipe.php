<?php

declare(strict_types=1);

namespace App\V2\Home\DataProviders;

use App\Enums\StatusEnum;
use App\Repository\UnidadeRepository;
use App\Repository\Usuario\Contracts\UsuarioReadRepositoryContract;
use App\Services\CalendarioService;
use App\V2\Home\DTOs\HomeRequestDTO;
use App\V2\Home\Traits\ResolveUnidades;
use App\Traits\SqlPlaceholders;
use Illuminate\Support\Facades\DB;

class ResumoEquipe
{
    use ResolveUnidades;
    use SqlPlaceholders;

    public function __construct(
        private readonly UnidadeRepository $unidadeRepository,
        private readonly CalendarioService $calendarioService,
        private readonly UsuarioReadRepositoryContract $usuarioRepository,
    ) {}

    protected function getUnidadeRepository(): UnidadeRepository
    {
        return $this->unidadeRepository;
    }

    public function getData(HomeRequestDTO $dto): array
    {
        $unidadeIds = $this->resolverUnidades($dto);

        return [
            'unidades' => $this->unidades($unidadeIds),
            'participantes_pgd' => $this->participantesPGD($unidadeIds),
            'capacidade_equipe_horas_mensais' => $this->capacidadeEquipe($unidadeIds),
        ];
    }

    private function unidades(array $unidadeIds): array
    {
        $unidades = DB::table('unidades')
            ->whereIn('id', $unidadeIds)
            ->whereNull('deleted_at')
            ->get(['executora']);

        $total = $unidades->count();
        $executoras = $unidades->filter(fn ($u) => (bool) $u->executora)->count();

        return [
            'quantidade' => $executoras,
            'total' => $total,
            'percentual' => $total > 0 ? round(($executoras / $total) * 100, 1) : 0,
        ];
    }

    /**
     * Indicadores de Agentes Públicos e Participantes.
     *
     * UNIVERSO: agentes públicos lotados ou vinculados (LOTADO/COLABORADOR) nas
     * unidades do escopo, desconsiderando usuários com perfil Consulta e usuários
     * com Perfil Desenvolvedor que não participam do PGD.
     * PARTICIPANTES (quantidade): do universo, apenas quem tem indicação de
     * participante no SIAPE (participa_pgd = 'sim').
     *
     * TODO(#2476): desconsiderar participantes com marcação de dispensa de PT
     * (a ser adicionada após o merge da branch #2476).
     *
     * @return array{quantidade: int, total: int, percentual: float}
     */
    private function participantesPGD(array $unidadeIds): array
    {
        $total = $this->usuarioRepository->queryParticipantesPgdNasUnidades($unidadeIds, somenteParticipantes: false)->count();

        if ($total === 0) {
            return ['quantidade' => 0, 'total' => 0, 'percentual' => 0.0];
        }

        $participantes = $this->usuarioRepository->queryParticipantesPgdNasUnidades($unidadeIds)->count();

        return [
            'quantidade' => $participantes,
            'total' => $total,
            'percentual' => round(($participantes / $total) * 100, 1),
        ];
    }

    private function capacidadeEquipe(array $unidadeIds): float
    {
        $inicioMes = now()->startOfMonth();
        $fimMes = now()->endOfMonth();

        $planos = DB::select(<<<SQL
            SELECT pt.id, pt.carga_horaria, DATE(pt.data_inicio) AS data_inicio, DATE(pt.data_fim) AS data_fim, pt.unidade_id
            FROM planos_trabalhos pt
            WHERE pt.deleted_at IS NULL
              AND pt.status = ?
              AND DATE(pt.data_inicio) <= ?
              AND DATE(pt.data_fim) >= ?
              AND pt.unidade_id IN ({$this->sqlPlaceholders($unidadeIds)})
            ORDER BY pt.unidade_id
        SQL, [StatusEnum::ATIVO->value, $fimMes->toDateString(), $inicioMes->toDateString(), ...$unidadeIds]);

        if (empty($planos)) {
            return 0;
        }

        $horasTotal = 0.0;
        $unidadeAtual = null;
        $feriadosUnidade = [];

        foreach ($planos as $pt) {
            if ($pt->unidade_id !== $unidadeAtual) {
                $unidadeAtual = $pt->unidade_id;
                $feriadosUnidade = CalendarioService::feriadosCadastrados($unidadeAtual);
            }

            $ptInicio = max($inicioMes->toDateString(), $pt->data_inicio);
            $ptFim = min($fimMes->toDateString(), $pt->data_fim);

            $diasUteis = $this->calendarioService->contarDiasUteis($ptInicio, $ptFim, $feriadosUnidade);

            $horasTotal += (float) $pt->carga_horaria * $diasUteis;
        }

        return round($horasTotal, 1);
    }
}
