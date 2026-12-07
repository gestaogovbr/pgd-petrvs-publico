<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Validators;

use App\Exceptions\ForbiddenException;
use App\Exceptions\NotFoundException;
use App\Models\PlanoEntrega;
use App\Repository\PlanoEntregaRepository;
use App\Repository\UnidadeIntegranteRepository;
use App\Repository\UnidadeRepository;
use App\V2\Traits\ValidaAutorizacaoTrait;

/**
 * Autorização de leitura de um Plano de Entregas.
 *
 * #2288 RN01/RN03: a visualização (Modo Visualização / Tela Específica) é
 * permitida ao criador do plano, a quem possua atribuição ativa (lotação ou
 * vinculação) na unidade do plano e a quem seja gestor (chefia/substituta/
 * delegado) da unidade ou de unidade ascendente. As ações de escrita continuam
 * restritas a dono/gestor pelos respectivos validators.
 * Carrega o plano com relações e o devolve para reuso no service.
 */
class PlanoEntregaAuthorizationValidator
{
    use ValidaAutorizacaoTrait;

    public function __construct(
        private readonly PlanoEntregaRepository $planoEntregaRepository,
        protected readonly UnidadeRepository $unidadeRepository,
        private readonly UnidadeIntegranteRepository $unidadeIntegranteRepository,
    ) {}

    public function autorizarLeitura(string $planoEntregaId, string $usuarioLogadoId): PlanoEntrega
    {
        $plano = $this->planoEntregaRepository->findByIdComRelacoes($planoEntregaId);

        if ($plano === null) {
            throw new NotFoundException('Plano de Entregas não encontrado.');
        }

        if ($this->podeVisualizar($plano, $usuarioLogadoId)) {
            return $plano;
        }

        throw new ForbiddenException('Usuário sem permissão para visualizar este Plano de Entregas.');
    }

    /**
     * #2288 RN01/RN03: dono OU integrante ativo da unidade do plano OU gestor
     * (recursivo) da unidade/ascendente.
     */
    private function podeVisualizar(PlanoEntrega $plano, string $usuarioLogadoId): bool
    {
        if (in_array($usuarioLogadoId, $plano->getOwnerIds(), true)) {
            return true;
        }

        if ($this->unidadeIntegranteRepository->isUsuarioIntegranteAtivo($plano->unidade_id, $usuarioLogadoId)) {
            return true;
        }

        return $this->unidadeRepository->isUsuarioGestorRecursivo($plano->unidade_id, $usuarioLogadoId);
    }
}
