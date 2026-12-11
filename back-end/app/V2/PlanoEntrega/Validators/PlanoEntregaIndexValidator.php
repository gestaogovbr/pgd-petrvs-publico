<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Validators;

use App\Enums\PerfilEnum;
use App\Exceptions\ForbiddenException;
use App\Exceptions\ValidateException;
use App\Repository\UnidadeIntegranteRepository;
use App\Repository\UnidadeRepository;
use App\Repository\UsuarioRepository;
use App\V2\PlanoEntrega\DTOs\PlanoEntregaIndexDTO;

class PlanoEntregaIndexValidator
{
    public function __construct(
        private readonly UsuarioRepository $usuarioRepository,
        private readonly UnidadeIntegranteRepository $integranteRepository,
        private readonly UnidadeRepository $unidadeRepository,
    ) {}

    public function validar(PlanoEntregaIndexDTO $filtro): PlanoEntregaIndexDTO
    {
        if ($filtro->usuarioLogadoId === null) {
            return $filtro;
        }

        $usuario = $this->usuarioRepository->findById($filtro->usuarioLogadoId);
        $nivel = $usuario->perfil->nivel;

        if ($nivel >= PerfilEnum::CONSULTA->value) {
            throw new ForbiddenException('Usuários com perfil Consulta não possuem acesso à listagem de Planos de Entregas.');
        }

        if ($nivel >= PerfilEnum::PARTICIPANTE->value) {
            return $this->restringirParticipante($filtro);
        }

        return $this->restringirPorAtribuicoes($filtro);
    }

    /**
     * RN03: Participante vê PEs de sua unidade de lotação + unidades com vinculação.
     */
    private function restringirParticipante(PlanoEntregaIndexDTO $filtro): PlanoEntregaIndexDTO
    {
        $unidadesDiretas = $this->integranteRepository
            ->findAllComAtribuicoesAtivasByUsuario($filtro->usuarioLogadoId)
            ->pluck('unidade_id')
            ->toArray();

        if (empty($unidadesDiretas)) {
            throw new ValidateException('Usuário não possui vinculação ativa em nenhuma unidade.');
        }

        return $filtro->withUnidadesId($unidadesDiretas);
    }

    /**
     * RN04: Perfis Unidade/Colaborador — restringe às unidades com atribuição + subordinadas se solicitado.
     */
    private function restringirPorAtribuicoes(PlanoEntregaIndexDTO $filtro): PlanoEntregaIndexDTO
    {
        if ($filtro->unidadesId !== null) {
            return $filtro;
        }

        $unidadesDiretas = $this->integranteRepository
            ->findAllComAtribuicoesAtivasByUsuario($filtro->usuarioLogadoId)
            ->pluck('unidade_id')
            ->toArray();

        if (empty($unidadesDiretas)) {
            throw new ValidateException('Usuário não possui atribuição ativa em nenhuma unidade.');
        }

        return $filtro->withUnidadesId($unidadesDiretas);
    }
}
