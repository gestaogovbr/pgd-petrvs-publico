<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega\Vinculo\DTOs;

/**
 * #2495 RN17/RN25-42: um item navegável retornado pela navegação progressiva.
 *
 * - $id: identificador do elemento no nível atual.
 * - $nome: rótulo exibido.
 * - $temFilhos: indica se há um próximo nível a navegar (RN26/RN32/RN40).
 * - $selecionavel: indica se o elemento pode ser incluído como vínculo
 *   (RN28/RN34/RN41-42: Planejamento/Cadeia de Valor raiz e Unidade/Plano
 *   são apenas navegação).
 * - $jaVinculado: RN22 — já cadastrado/incluído na edição, desabilita o "Incluir".
 */
class VinculoNavegacaoNodeDTO
{
    public function __construct(
        public readonly string $id,
        public readonly string $nome,
        public readonly bool $temFilhos,
        public readonly bool $selecionavel,
        public readonly bool $jaVinculado = false,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'nome' => $this->nome,
            'tem_filhos' => $this->temFilhos,
            'selecionavel' => $this->selecionavel,
            'ja_vinculado' => $this->jaVinculado,
        ];
    }
}
