<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Contribuicao\Validators;

use App\Exceptions\ForbiddenException;
use App\Exceptions\NotFoundException;
use App\Models\PlanoEntrega;
use App\Repository\PlanoEntregaRepository;
use App\Repository\UnidadeRepository;

/**
 * Autorização da definição de contribuições (RN32: referência definida pela
 * chefia). A gravação é restrita à chefia (titular/substituta/delegado) da
 * unidade do Plano de Entregas ou de unidade ascendente. Carrega o plano e o
 * devolve para reuso no service.
 */
class PlanoEntregaContribuicaoAuthorizationValidator
{
    public function __construct(
        private readonly PlanoEntregaRepository $planoEntregaRepository,
        private readonly UnidadeRepository $unidadeRepository,
    ) {}

    public function autorizarGestao(string $planoEntregaId, string $usuarioLogadoId): PlanoEntrega
    {
        $plano = $this->planoEntregaRepository->findById($planoEntregaId);

        if ($plano === null) {
            throw new NotFoundException('Plano de Entregas não encontrado.');
        }

        if (!$this->unidadeRepository->isUsuarioGestorRecursivo($plano->unidade_id, $usuarioLogadoId)) {
            throw new ForbiddenException('Usuário sem permissão para definir contribuições deste Plano de Entregas.');
        }

        return $plano;
    }
}
