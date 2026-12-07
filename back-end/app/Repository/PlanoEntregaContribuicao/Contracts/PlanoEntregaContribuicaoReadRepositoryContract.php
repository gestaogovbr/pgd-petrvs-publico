<?php

declare(strict_types=1);

namespace App\Repository\PlanoEntregaContribuicao\Contracts;

/**
 * @see \App\Repository\PlanoEntregaContribuicao\Eloquent\EloquentPlanoEntregaContribuicaoReadRepository
 */
interface PlanoEntregaContribuicaoReadRepositoryContract
{
    /**
     * Contribuições salvas para o Plano de Entregas, como mapa esparso
     * entregaId => (usuarioId => percentual).
     *
     * @return array<string, array<string, float>>
     */
    public function matrizPorPlano(string $planoEntregaId): array;

    /**
     * Contribuições definidas pela chefia disponíveis para um participante numa
     * unidade: apenas células com percentual, de entregas não excluídas do(s)
     * Plano(s) de Entregas daquela unidade em Em execução (ATIVO) — RN25 — e com
     * interseção de período com a vigência informada ($planoInicio..$planoFim).
     * Retorna por entrega do PE.
     *
     * @return array<int, array{plano_entrega_entrega_id: string, descricao: string, percentual: float}>
     */
    public function disponiveisParaParticipante(string $usuarioId, string $unidadeId, string $planoInicio, string $planoFim): array;

    /**
     * Participantes a serem apresentados nas colunas da matriz (RN05): agentes
     * lotados ou vinculados à unidade e sinalizados como participantes do PGD.
     *
     * @return array<int, array{id: string, nome: string}>
     */
    public function participantesDaUnidade(string $unidadeId): array;
}
