<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Contribuicao\Validators;

use App\Exceptions\ValidateException;
use App\Models\PlanoEntrega;
use App\Repository\PlanoEntregaContribuicaoRepository;
use App\Repository\PlanoEntregaRepository;
use App\V2\PlanoEntrega\Contribuicao\DTOs\ContribuicaoStoreDTO;

/**
 * Valida que as células informadas pertencem ao escopo da matriz: entregas do
 * próprio Plano de Entregas (RN04.I) e participantes lotados/vinculados à unidade
 * sinalizados no PGD (RN05). Apenas células com percentual > 0 são verificadas,
 * já que as demais não são persistidas (RN15).
 */
class PlanoEntregaContribuicaoStoreValidator
{
    public function __construct(
        private readonly PlanoEntregaRepository $planoEntregaRepository,
        private readonly PlanoEntregaContribuicaoRepository $contribuicaoRepository,
    ) {}

    public function validar(ContribuicaoStoreDTO $dto, PlanoEntrega $plano): void
    {
        $linhas = $dto->linhasPersistiveis();
        if ($linhas === []) {
            return;
        }

        $entregasValidas = $this->idsEntregasDoPlano($dto->planoEntregaId);
        $participantesValidos = $this->idsParticipantesDaUnidade($plano->unidade_id);

        foreach ($linhas as $linha) {
            if (!isset($entregasValidas[$linha['plano_entrega_entrega_id']])) {
                throw new ValidateException('Há contribuições vinculadas a entregas que não pertencem a este Plano de Entregas.');
            }

            if (!isset($participantesValidos[$linha['usuario_id']])) {
                throw new ValidateException('Há contribuições vinculadas a participantes que não estão lotados ou vinculados à unidade.');
            }
        }

        $this->validarDuplicidade($linhas);
    }

    /** @return array<string, true> */
    private function idsEntregasDoPlano(string $planoEntregaId): array
    {
        $mapa = [];
        foreach ($this->planoEntregaRepository->resumoEntregasPorPlano($planoEntregaId) as $entrega) {
            $mapa[(string) $entrega['id']] = true;
        }

        return $mapa;
    }

    /** @return array<string, true> */
    private function idsParticipantesDaUnidade(string $unidadeId): array
    {
        $mapa = [];
        foreach ($this->contribuicaoRepository->participantesDaUnidade($unidadeId) as $participante) {
            $mapa[$participante['id']] = true;
        }

        return $mapa;
    }

    /**
     * Uma mesma combinação entrega × participante não pode aparecer duas vezes
     * (viola a unicidade da célula na matriz).
     *
     * @param array<int, array{plano_entrega_entrega_id: string, usuario_id: string, percentual: float}> $linhas
     */
    private function validarDuplicidade(array $linhas): void
    {
        $vistos = [];
        foreach ($linhas as $linha) {
            $chave = $linha['plano_entrega_entrega_id'] . ':' . $linha['usuario_id'];
            if (isset($vistos[$chave])) {
                throw new ValidateException('Há contribuições duplicadas para a mesma entrega e participante.');
            }
            $vistos[$chave] = true;
        }
    }
}
