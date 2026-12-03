<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega\Vinculo\DTOs;

use App\Models\PlanoEntregaEntregaObjetivo;
use App\Models\PlanoEntregaEntregaProcesso;
use App\Models\PlanoEntregaEntregaVinculo;
use App\V2\PlanoEntrega\Entrega\Vinculo\TipoVinculo;

/**
 * #2495: metadados da tabela de junção de uma seção de vínculo (Planejamento, Cadeia
 * de Valor ou Entrega-Entrega). Objeto de transferência puro: carrega apenas dados
 * (model, coluna do elemento e tipo); NÃO acessa o banco. A query/persistência é
 * responsabilidade do repositório/Factory.
 */
class SecaoVinculoDTO
{
    /**
     * @param class-string<\Illuminate\Database\Eloquent\Model> $modelClass tabela de junção da seção
     * @param string $coluna coluna que referencia o elemento vinculado
     */
    public function __construct(
        public readonly string $modelClass,
        public readonly string $coluna,
        public readonly TipoVinculo $tipo,
    ) {}

    public static function planejamento(): self
    {
        return new self(PlanoEntregaEntregaObjetivo::class, 'planejamento_objetivo_id', TipoVinculo::PLANEJAMENTO);
    }

    public static function cadeiaValor(): self
    {
        return new self(PlanoEntregaEntregaProcesso::class, 'cadeia_processo_id', TipoVinculo::CADEIA_VALOR);
    }

    public static function entregas(): self
    {
        return new self(PlanoEntregaEntregaVinculo::class, 'entrega_vinculada_id', TipoVinculo::ENTREGA_SUPERIOR);
    }
}
