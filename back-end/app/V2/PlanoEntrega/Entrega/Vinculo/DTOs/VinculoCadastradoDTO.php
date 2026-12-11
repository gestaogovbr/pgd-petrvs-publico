<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega\Vinculo\DTOs;

use App\V2\PlanoEntrega\Entrega\Vinculo\TipoVinculo;

/**
 * #2495 RN45-51: um vínculo cadastrado da Entrega, com o encadeamento hierárquico
 * completo até o elemento vinculado (RN48/RN49).
 *
 * - $id: id do próprio registro de vínculo (objetivo/processo/vínculo-entrega).
 * - $elementoId: id do elemento vinculado (RN22 — base para desabilitar reinclusão).
 * - $tipo: seção à qual o vínculo pertence.
 * - $nome: nome do elemento vinculado (último item do encadeamento).
 * - $cadeia: encadeamento hierárquico, do topo até o elemento (RN48/RN49).
 * - $etiqueta: RN50 — etiqueta da Entrega vinculada (apenas vínculos de Entrega).
 */
class VinculoCadastradoDTO
{
    /** @param list<string> $cadeia */
    public function __construct(
        public readonly string $id,
        public readonly string $elementoId,
        public readonly TipoVinculo $tipo,
        public readonly string $nome,
        public readonly array $cadeia,
        public readonly ?string $etiqueta = null,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'elemento_id' => $this->elementoId,
            'tipo' => $this->tipo->value,
            'nome' => $this->nome,
            'cadeia' => $this->cadeia,
            'etiqueta' => $this->etiqueta,
        ];
    }
}
