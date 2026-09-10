<?php

declare(strict_types=1);

namespace App\V2\AcompanhamentoEspecial\Support;

use App\V2\AcompanhamentoEspecial\AcompanhamentoEspecialConstantes;
use App\V2\AcompanhamentoEspecial\DTOs\AcompanhamentoEspecialEntregaRowDTO;

final class EntregaRowFilter
{
    /**
     * @param list<AcompanhamentoEspecialEntregaRowDTO> $entregas
     * @param array<string, string> $filters
     * @return list<AcompanhamentoEspecialEntregaRowDTO>
     */
    public function filtrar(array $entregas, array $filters): array
    {
        if ($filters === []) {
            return $entregas;
        }

        return array_values(array_filter(
            $entregas,
            fn (AcompanhamentoEspecialEntregaRowDTO $row): bool => $this->corresponde($row, $filters),
        ));
    }

    /**
     * @param array<string, string> $filters
     */
    private function corresponde(AcompanhamentoEspecialEntregaRowDTO $row, array $filters): bool
    {
        foreach ($filters as $coluna => $raw) {
            $termo = mb_strtolower(trim($raw));
            if ($termo === '') {
                continue;
            }
            $valor = $this->textoColuna($row, $coluna);
            $bate = match (true) {
                in_array($coluna, ['situacao', 'categoria_nome'], true) => $valor === $termo,
                in_array($coluna, ['data_inicio', 'data_fim'], true) => $this->dataIgual($row, $coluna, $raw),
                $coluna === 'entregaNome' => $this->likeEsquerdaEDireita($valor, $termo),
                default => str_contains($valor, $termo),
            };
            if (! $bate) {
                return false;
            }
        }

        return true;
    }

    private function textoColuna(AcompanhamentoEspecialEntregaRowDTO $row, string $coluna): string
    {
        return match ($coluna) {
            'entregaNome' => $this->normalizar($row->entregaNome),
            'demandanteHierarquia' => $this->normalizar($row->demandanteHierarquia),
            'destinatario' => $this->normalizar($row->destinatario),
            'data_inicio' => $this->textoData($row->data_inicio),
            'data_fim' => $this->textoData($row->data_fim),
            'meta_planejado' => $this->normalizar($row->meta_planejado . ' ' . $row->meta_alcancado),
            'meta_alcancado' => $this->normalizar($row->meta_alcancado),
            'situacao' => $this->normalizar($row->situacao),
            'plano_rotulo' => $this->normalizar($row->plano_rotulo . ' ' . $row->plano_numero . ' ' . $row->plano_nome),
            'categoria_nome' => $this->normalizar($row->categoria_nome) !== ''
                ? $this->normalizar($row->categoria_nome)
                : mb_strtolower(AcompanhamentoEspecialConstantes::GRUPO_SEM_CATEGORIA_NOME),
            default => '',
        };
    }

    private function dataIgual(AcompanhamentoEspecialEntregaRowDTO $row, string $coluna, string $termo): bool
    {
        $escolhida = substr(trim($termo), 0, 10);
        if ($escolhida === '') {
            return true;
        }
        $atual = $coluna === 'data_fim' ? $row->data_fim : $row->data_inicio;
        if ($atual === null || $atual === '') {
            return false;
        }

        return substr($atual, 0, 10) === $escolhida;
    }

    private function likeEsquerdaEDireita(string $valor, string $termo): bool
    {
        $haystack = $this->prepararLike($valor);
        $partes = preg_split('/\s+/', $this->prepararLike($termo)) ?: [];
        $indice = 0;
        foreach ($partes as $parte) {
            if ($parte === '') {
                continue;
            }
            $encontrado = mb_strpos($haystack, $parte, $indice);
            if ($encontrado === false) {
                return false;
            }
            $indice = $encontrado + mb_strlen($parte);
        }

        return true;
    }

    private function textoData(?string $valor): string
    {
        if ($valor === null || $valor === '') {
            return '';
        }
        $iso = (string) $valor;
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $iso, $match) === 1) {
            return mb_strtolower($match[3] . '/' . $match[2] . '/' . $match[1] . ' ' . $iso);
        }

        return mb_strtolower($iso);
    }

    private function prepararLike(string $valor): string
    {
        $texto = $valor;
        if (class_exists(\Normalizer::class)) {
            $nfd = \Normalizer::normalize($texto, \Normalizer::FORM_D);
            if (is_string($nfd)) {
                $texto = $nfd;
            }
            $texto = preg_replace('/\p{Mn}+/u', '', $texto) ?? $texto;
        }
        $texto = preg_replace('/\s+/u', ' ', $texto) ?? $texto;

        return mb_strtolower(trim($texto));
    }

    private function normalizar(?string $valor): string
    {
        return mb_strtolower((string) ($valor ?? ''));
    }
}
