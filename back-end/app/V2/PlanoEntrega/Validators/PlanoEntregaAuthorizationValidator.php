<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Validators;

use App\Exceptions\NotFoundException;
use App\Models\PlanoEntrega;
use App\Repository\PlanoEntregaRepository;
use App\Repository\UnidadeRepository;
use App\V2\Traits\ValidaAutorizacaoTrait;

/**
 * Autorização de leitura de um Plano de Entregas.
 *
 * Acesso permitido ao criador do plano ou a quem tem atribuição de gestão
 * (chefia/substituta/delegado) na unidade executora ou em unidade ascendente.
 * Carrega o plano com relações e o devolve para reuso no service.
 */
class PlanoEntregaAuthorizationValidator
{
    use ValidaAutorizacaoTrait;

    public function __construct(
        private readonly PlanoEntregaRepository $planoEntregaRepository,
        protected readonly UnidadeRepository $unidadeRepository,
    ) {}

    public function autorizarLeitura(string $planoEntregaId, string $usuarioLogadoId): PlanoEntrega
    {
        $plano = $this->planoEntregaRepository->findByIdComRelacoes($planoEntregaId);

        if ($plano === null) {
            throw new NotFoundException('Plano de Entregas não encontrado.');
        }

        $this->autorizarDonoOuChefia(
            $plano,
            $usuarioLogadoId,
            $plano->unidade_id,
            'Usuário sem permissão para visualizar este Plano de Entregas.',
        );

        return $plano;
    }
}
