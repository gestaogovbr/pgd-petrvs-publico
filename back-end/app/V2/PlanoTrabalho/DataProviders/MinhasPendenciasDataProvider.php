<?php

declare(strict_types=1);

namespace App\V2\PlanoTrabalho\DataProviders;

use App\Models\PlanoTrabalho;
use App\Repository\UnidadeRepository;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * União das pendências de Plano de Trabalho contabilizadas na home (getDataGlobal).
 * Sem unidade gerenciada, a home só conta o registro de execução em atraso do próprio participante.
 * Com unidade gerenciada, soma assinatura, avaliação e registro de execução.
 */
class MinhasPendenciasDataProvider
{
    public function __construct(
        private readonly UnidadeRepository $unidadeRepository,
        private readonly AguardandoMinhaAssinaturaDataProvider $assinatura,
        private readonly AguardandoMinhaAvaliacaoDataProvider $avaliacao,
        private readonly AguardandoMeuRegistroExecucaoDataProvider $registroExecucao,
    ) {}

    /**
     * @return string[]
     */
    public function ids(string $usuarioId): array
    {
        $ids = $this->registroExecucao->ids($usuarioId);

        if ($this->unidadeRepository->getUnidadesGerenciadas($usuarioId)->isNotEmpty()) {
            $ids = array_merge(
                $ids,
                $this->assinatura->ids($usuarioId),
                $this->avaliacao->ids($usuarioId),
            );
        }

        return array_values(array_unique($ids));
    }

    public function buscar(string $usuarioId, int $page = 1, int $perPage = 15, ?string $orderBy = null, ?string $orderDir = null): LengthAwarePaginator
    {
        $query = PlanoTrabalho::query()
            ->whereIn('id', $this->ids($usuarioId))
            ->with(['usuario:id,nome,nome_social', 'unidade:id,nome,sigla,unidade_pai_id', 'programa:id,nome']);

        $dir = $orderDir === 'desc' ? 'desc' : 'asc';
        if ($orderBy === 'numero') {
            $query->orderBy('numero', $dir);
        } elseif ($orderBy === 'usuario_nome') {
            $query->join('usuarios', 'usuarios.id', '=', 'planos_trabalhos.usuario_id')
                ->orderBy('usuarios.nome', $dir)
                ->select('planos_trabalhos.*');
        } else {
            $query->orderByDesc('updated_at');
        }

        return $query->paginate(perPage: $perPage, page: $page);
    }
}
