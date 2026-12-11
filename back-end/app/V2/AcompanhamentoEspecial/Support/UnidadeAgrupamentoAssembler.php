<?php

declare(strict_types=1);

namespace App\V2\AcompanhamentoEspecial\Support;

use App\V2\AcompanhamentoEspecial\AcompanhamentoEspecialConstantes;
use App\V2\AcompanhamentoEspecial\DTOs\AcompanhamentoEspecialEntregaRowDTO;
use App\V2\AcompanhamentoEspecial\DTOs\AcompanhamentoEspecialGrupoDTO;
use App\V2\AcompanhamentoEspecial\DTOs\UnidadeHierarquiaDTO;

final class UnidadeAgrupamentoAssembler
{
    /**
     * @param list<AcompanhamentoEspecialEntregaRowDTO> $entregas
     * @param array<string, UnidadeHierarquiaDTO> $unidades
     * @return list<AcompanhamentoEspecialGrupoDTO>
     */
    public function agrupar(array $entregas, array $unidades): array
    {
        $entregasPorUnidade = [];
        foreach ($entregas as $entrega) {
            $entregasPorUnidade[$entrega->unidade_id][] = $entrega;
        }

        $necessarias = [];
        $instituidoras = [];

        foreach (array_keys($entregasPorUnidade) as $unidadeId) {
            $cadeia = $this->cadeiaAteInstituidora($unidadeId, $unidades);
            foreach ($cadeia as $id) {
                $necessarias[$id] = true;
            }
            if ($cadeia !== []) {
                $instituidoras[$cadeia[0]] = true;
            }
        }

        $filhos = [];
        foreach (array_keys($necessarias) as $id) {
            $unidade = $unidades[$id] ?? null;
            if ($unidade === null) {
                continue;
            }
            $paiId = $unidade->unidadePaiId;
            if ($paiId !== null && isset($necessarias[$paiId]) && ! isset($instituidoras[$id])) {
                $filhos[$paiId][] = $id;
            }
        }

        $raizes = array_keys($instituidoras);
        usort($raizes, fn (string $a, string $b): int => $this->compararNome($a, $b, $unidades));

        $grupos = [];
        foreach ($raizes as $raizId) {
            $grupo = $this->montarNo($raizId, $unidades, $filhos, $entregasPorUnidade);
            if ($grupo !== null) {
                $grupos[] = $grupo;
            }
        }

        return $grupos;
    }

    /**
     * @param array<string, UnidadeHierarquiaDTO> $unidades
     * @return list<string>
     */
    public function cadeiaAteInstituidora(string $unidadeId, array $unidades): array
    {
        $ascendentes = [];
        $atual = $unidadeId;
        $visitados = [];

        while ($atual !== '' && ! isset($visitados[$atual]) && isset($unidades[$atual])) {
            $visitados[$atual] = true;
            array_unshift($ascendentes, $atual);
            $pai = $unidades[$atual]->unidadePaiId;
            $atual = $pai ?? '';
        }

        if ($ascendentes === []) {
            return [$unidadeId];
        }

        $inicio = 0;
        foreach ($ascendentes as $indice => $id) {
            if ($unidades[$id]->instituidora) {
                $inicio = $indice;
                break;
            }
        }

        return array_values(array_slice($ascendentes, $inicio));
    }

    /**
     * @param array<string, UnidadeHierarquiaDTO> $unidades
     * @param array<string, list<string>> $filhos
     * @param array<string, list<AcompanhamentoEspecialEntregaRowDTO>> $entregasPorUnidade
     */
    private function montarNo(
        string $id,
        array $unidades,
        array $filhos,
        array $entregasPorUnidade,
    ): ?AcompanhamentoEspecialGrupoDTO {
        $unidade = $unidades[$id] ?? null;
        if ($unidade === null) {
            return null;
        }

        $idsFilhos = $filhos[$id] ?? [];
        usort($idsFilhos, fn (string $a, string $b): int => $this->compararNome($a, $b, $unidades));

        $children = [];
        foreach ($idsFilhos as $filhoId) {
            $filho = $this->montarNo($filhoId, $unidades, $filhos, $entregasPorUnidade);
            if ($filho !== null) {
                $children[] = $filho;
            }
        }

        return new AcompanhamentoEspecialGrupoDTO(
            id: $id,
            nome: $unidade->rotulo(),
            tipo: AcompanhamentoEspecialConstantes::AGRUPAMENTO_UNIDADE,
            cor: null,
            entregas: $entregasPorUnidade[$id] ?? [],
            children: $children,
        );
    }

    /**
     * @param array<string, UnidadeHierarquiaDTO> $unidades
     */
    private function compararNome(string $a, string $b, array $unidades): int
    {
        $nomeA = isset($unidades[$a]) ? $unidades[$a]->rotulo() : $a;
        $nomeB = isset($unidades[$b]) ? $unidades[$b]->rotulo() : $b;

        return strcasecmp($nomeA, $nomeB);
    }
}
