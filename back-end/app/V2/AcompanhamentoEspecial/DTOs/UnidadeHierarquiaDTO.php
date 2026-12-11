<?php

declare(strict_types=1);

namespace App\V2\AcompanhamentoEspecial\DTOs;

final class UnidadeHierarquiaDTO
{
    public function __construct(
        public readonly string $id,
        public readonly string $nome,
        public readonly ?string $unidadePaiId,
        public readonly bool $instituidora,
        public readonly string $path,
        public readonly string $sigla = '',
    ) {}

    public function rotulo(): string
    {
        $sigla = trim($this->sigla);
        if ($sigla !== '') {
            return $sigla;
        }

        $nome = trim($this->nome);

        return $nome !== '' ? $nome : $this->id;
    }
}
