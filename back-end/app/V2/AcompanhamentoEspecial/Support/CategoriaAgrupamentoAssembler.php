<?php

declare(strict_types=1);

namespace App\V2\AcompanhamentoEspecial\Support;

use App\V2\AcompanhamentoEspecial\AcompanhamentoEspecialConstantes;
use App\V2\AcompanhamentoEspecial\DTOs\AcompanhamentoEspecialEntregaRowDTO;
use App\V2\AcompanhamentoEspecial\DTOs\AcompanhamentoEspecialGrupoDTO;

final class CategoriaAgrupamentoAssembler
{
    /**
     * @param list<AcompanhamentoEspecialEntregaRowDTO> $entregas
     * @return list<AcompanhamentoEspecialGrupoDTO>
     */
    public function agrupar(array $entregas): array
    {
        $porCategoria = [];
        $semCategoria = [];

        foreach ($entregas as $entrega) {
            if ($entrega->categoria_id === null || $entrega->categoria_id === '') {
                $semCategoria[] = $entrega;
                continue;
            }
            $porCategoria[$entrega->categoria_id]['nome'] = $entrega->categoria_nome ?? '';
            $porCategoria[$entrega->categoria_id]['cor'] = $entrega->categoria_cor;
            $porCategoria[$entrega->categoria_id]['entregas'][] = $entrega;
        }

        uasort($porCategoria, function (array $a, array $b): int {
            return strcasecmp((string) $a['nome'], (string) $b['nome']);
        });

        $grupos = [];
        foreach ($porCategoria as $id => $grupo) {
            $grupos[] = new AcompanhamentoEspecialGrupoDTO(
                id: (string) $id,
                nome: (string) $grupo['nome'],
                tipo: AcompanhamentoEspecialConstantes::AGRUPAMENTO_CATEGORIA,
                cor: $grupo['cor'] ?? null,
                entregas: $grupo['entregas'],
                children: [],
            );
        }

        if ($semCategoria !== []) {
            $grupos[] = new AcompanhamentoEspecialGrupoDTO(
                id: AcompanhamentoEspecialConstantes::GRUPO_SEM_CATEGORIA_ID,
                nome: AcompanhamentoEspecialConstantes::GRUPO_SEM_CATEGORIA_NOME,
                tipo: AcompanhamentoEspecialConstantes::AGRUPAMENTO_CATEGORIA,
                cor: null,
                entregas: $semCategoria,
                children: [],
            );
        }

        return $grupos;
    }
}
