<?php

declare(strict_types=1);

namespace App\V2\AcompanhamentoEspecial\Support;

use App\V2\AcompanhamentoEspecial\DTOs\AcompanhamentoEspecialEntregaRowDTO;

final class EntregaRowSorter
{
    /**
     * @param list<AcompanhamentoEspecialEntregaRowDTO> $entregas
     * @param list<array{0: string, 1: string}> $orderBy
     * @return list<AcompanhamentoEspecialEntregaRowDTO>
     */
    public function sort(array $entregas, array $orderBy): array
    {
        if ($orderBy === []) {
            return $entregas;
        }

        [$column, $dir] = $orderBy[0];
        $descending = $dir === 'desc';

        usort($entregas, function (AcompanhamentoEspecialEntregaRowDTO $a, AcompanhamentoEspecialEntregaRowDTO $b) use ($column, $descending): int {
            $va = $this->valor($a, $column);
            $vb = $this->valor($b, $column);
            if ($va == $vb) {
                return 0;
            }
            $cmp = $va < $vb ? -1 : 1;

            return $descending ? -$cmp : $cmp;
        });

        return $entregas;
    }

    private function valor(AcompanhamentoEspecialEntregaRowDTO $row, string $column): string|int
    {
        return match ($column) {
            'entregaNome' => mb_strtolower($row->entregaNome),
            'demandanteHierarquia' => mb_strtolower($row->demandanteHierarquia),
            'destinatario' => mb_strtolower($row->destinatario),
            'data_inicio' => $row->data_inicio ?? '',
            'data_fim' => $row->data_fim ?? '',
            'meta_planejado' => $row->meta_planejado,
            'meta_alcancado' => $row->meta_alcancado,
            'situacao' => mb_strtolower($row->situacao),
            'plano_rotulo', 'plano_numero' => mb_strtolower($row->plano_numero . ' ' . $row->plano_nome),
            'categoria_nome' => mb_strtolower($row->categoria_nome ?? ''),
            default => mb_strtolower($row->entregaNome),
        };
    }
}
