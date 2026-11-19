<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Contribuicao\Validators;

use App\Exceptions\ForbiddenException;
use App\Exceptions\NotFoundException;
use App\Models\PlanoEntrega;
use App\Repository\PlanoEntregaContribuicaoRepository;
use App\Repository\PlanoEntregaRepository;
use App\Repository\UnidadeRepository;
use App\V2\PlanoEntrega\Contribuicao\DTOs\ContribuicaoEscopoDTO;
use App\V2\PlanoEntrega\Contribuicao\Enums\ContribuicaoEscopoEnum;

/**
 * Autorização da definição de contribuições (RN25/RN32: referência definida
 * pela chefia). Resolve o escopo do usuário logado:
 *
 * - COMPLETO: chefia (titular/substituta/delegado) da unidade do Plano de
 *   Entregas ou de unidade ascendente (recursivo) — lê e edita a matriz toda.
 * - PROPRIA_COLUNA: participante da unidade do plano (RN05: lotação/vinculação
 *   COLABORADOR, participa_pgd = sim e situação SIAPE não inativa — a mesma
 *   lista apresentada nas colunas da matriz) — lê e edita apenas as células
 *   da própria coluna.
 *
 * Os demais recebem 403. Carrega o plano e o devolve para reuso no service.
 */
class PlanoEntregaContribuicaoAuthorizationValidator
{
    public function __construct(
        private readonly PlanoEntregaRepository $planoEntregaRepository,
        private readonly UnidadeRepository $unidadeRepository,
        private readonly PlanoEntregaContribuicaoRepository $contribuicaoRepository,
    ) {}

    public function autorizarGestao(string $planoEntregaId, string $usuarioLogadoId): ContribuicaoEscopoDTO
    {
        $plano = $this->planoEntregaRepository->findById($planoEntregaId);

        if ($plano === null) {
            throw new NotFoundException('Plano de Entregas não encontrado.');
        }

        if ($this->unidadeRepository->isUsuarioGestorRecursivo($plano->unidade_id, $usuarioLogadoId)) {
            return ContribuicaoEscopoDTO::montar($plano, ContribuicaoEscopoEnum::COMPLETO);
        }

        if ($this->ehParticipanteDaUnidade($plano->unidade_id, $usuarioLogadoId)) {
            return ContribuicaoEscopoDTO::montar($plano, ContribuicaoEscopoEnum::PROPRIA_COLUNA);
        }

        throw new ForbiddenException('Usuário sem permissão para definir contribuições deste Plano de Entregas.');
    }

    /**
     * RN05/RN25: o participante é quem aparece nas colunas da matriz
     * (participantesDaUnidade) — mesma definição validada pelo StoreValidator.
     */
    private function ehParticipanteDaUnidade(string $unidadeId, string $usuarioLogadoId): bool
    {
        foreach ($this->contribuicaoRepository->participantesDaUnidade($unidadeId) as $participante) {
            if ($participante['id'] === $usuarioLogadoId) {
                return true;
            }
        }

        return false;
    }
}
