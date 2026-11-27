<?php

declare(strict_types=1);

namespace App\Repository;

use App\Repository\PlanoEntregaContribuicao\Contracts\PlanoEntregaContribuicaoReadRepositoryContract;
use App\Repository\PlanoEntregaContribuicao\Contracts\PlanoEntregaContribuicaoWriteRepositoryContract;

class PlanoEntregaContribuicaoRepository
{
    public function __construct(
        private readonly PlanoEntregaContribuicaoReadRepositoryContract $readRepository,
        private readonly PlanoEntregaContribuicaoWriteRepositoryContract $writeRepository,
    ) {
    }

    /**
     * @return array<string, array<string, float>> entregaId => (usuarioId => percentual)
     */
    public function matrizPorPlano(string $planoEntregaId): array
    {
        return $this->readRepository->matrizPorPlano($planoEntregaId);
    }

    /**
     * Contribuições da chefia com interseção de período com a vigência do PT.
     *
     * @return array<int, array{plano_entrega_entrega_id: string, descricao: string, percentual: float}>
     */
    public function disponiveisParaParticipante(string $usuarioId, string $unidadeId, string $planoInicio, string $planoFim): array
    {
        return $this->readRepository->disponiveisParaParticipante($usuarioId, $unidadeId, $planoInicio, $planoFim);
    }

    /**
     * @return array<int, array{id: string, nome: string}>
     */
    public function participantesDaUnidade(string $unidadeId): array
    {
        return $this->readRepository->participantesDaUnidade($unidadeId);
    }

    /**
     * @param array<int, array{plano_entrega_entrega_id: string, usuario_id: string, percentual: float}> $linhas
     */
    public function substituirDoPlano(string $planoEntregaId, array $linhas): void
    {
        $this->writeRepository->substituirDoPlano($planoEntregaId, $linhas);
    }

    /**
     * RN25: substitui apenas as contribuições do usuário no plano, preservando
     * as células dos demais participantes.
     *
     * @param array<int, array{plano_entrega_entrega_id: string, usuario_id: string, percentual: float}> $linhas
     */
    public function substituirDoPlanoParaUsuario(string $planoEntregaId, string $usuarioId, array $linhas): void
    {
        $this->writeRepository->substituirDoPlanoParaUsuario($planoEntregaId, $usuarioId, $linhas);
    }
}
