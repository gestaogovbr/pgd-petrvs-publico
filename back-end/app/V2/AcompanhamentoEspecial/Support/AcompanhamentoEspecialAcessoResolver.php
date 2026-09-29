<?php

declare(strict_types=1);

namespace App\V2\AcompanhamentoEspecial\Support;

use App\Cache\GestorHierarquiaCache;
use App\Models\Usuario;
use App\Repository\UnidadeRepository;
use App\V2\AcompanhamentoEspecial\AcompanhamentoEspecialConstantes;

class AcompanhamentoEspecialAcessoResolver
{
    public function __construct(
        private readonly UnidadeRepository $unidadeRepository,
    ) {}

    public function podeAcessarTodasUnidades(Usuario $usuario): bool
    {
        return $usuario->hasPermissionTo(AcompanhamentoEspecialConstantes::CAPACIDADE_QUALQUER_UNIDADE);
    }

    /**
     * Unidades cuja Entrega o usuário pode visualizar agora (RN14).
     *
     * @return list<string>|null  null = sem restrição
     */
    public function unidadesAcessiveis(Usuario $usuario): ?array
    {
        if ($this->podeAcessarTodasUnidades($usuario)) {
            return null;
        }

        $usuarioId = (string) $usuario->getKey();
        $comAtribuicao = GestorHierarquiaCache::getUnidadesComAtribuicao(
            $usuarioId,
            fn () => $this->unidadeRepository->getUnidadesComAtribuicaoIds($usuarioId),
        );

        if ($comAtribuicao === []) {
            return [];
        }

        $subordinadas = [];
        foreach ($comAtribuicao as $unidadeId) {
            $subordinadas = array_merge(
                $subordinadas,
                GestorHierarquiaCache::getSubordinadasRecursivas(
                    $unidadeId,
                    fn () => $this->unidadeRepository->getSubordinadasRecursivasIds([$unidadeId]),
                ),
            );
        }

        return array_values(array_unique(array_merge($comAtribuicao, $subordinadas)));
    }
}
