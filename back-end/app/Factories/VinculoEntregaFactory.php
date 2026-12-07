<?php

declare(strict_types=1);

namespace App\Factories;

use App\V2\PlanoEntrega\Entrega\Vinculo\DTOs\SecaoVinculoDTO;
use Illuminate\Database\Eloquent\Model;

/**
 * #2495: cria o registro de vínculo da Entrega na tabela específica de cada seção
 * (descrita por um SecaoVinculoDTO), mantendo o "criar" fora do repositório genérico.
 */
class VinculoEntregaFactory
{
    /**
     * Cria e persiste o registro de vínculo na tabela de junção da seção informada.
     *
     * @param callable|null $derivadorDirecao opcional: recebe a entrega dona e a vinculada
     *                                        e devolve a direção (string) para vínculos Entrega-Entrega
     */
    public static function criar(SecaoVinculoDTO $secao, string $entregaId, string $elementoId, ?callable $derivadorDirecao = null): Model
    {
        $atributos = [
            'entrega_id' => $entregaId,
            $secao->coluna => $elementoId,
        ];

        if ($derivadorDirecao !== null) {
            $atributos['direcao'] = $derivadorDirecao($entregaId, $elementoId);
        }

        /** @var Model $registro */
        $registro = $secao->modelClass::create($atributos);

        return $registro;
    }
}
