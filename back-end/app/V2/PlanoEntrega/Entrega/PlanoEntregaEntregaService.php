<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega;

use App\Exceptions\NotFoundException;
use App\Models\Entrega;
use App\Models\PlanoEntregaEntrega;
use App\V2\PlanoEntrega\Entrega\DTOs\PlanoEntregaEntregaStoreDTO;
use App\V2\PlanoEntrega\Entrega\DTOs\PlanoEntregaEntregaUpdateDTO;
use App\V2\PlanoEntrega\Entrega\Validators\PlanoEntregaEntregaStoreValidator;
use App\V2\PlanoEntrega\Entrega\Validators\PlanoEntregaEntregaUpdateValidator;
use Illuminate\Support\Facades\DB;

class PlanoEntregaEntregaService
{
    private const TIPO_INDICADOR_QUANTIDADE = 'QUANTIDADE';
    private const ENTREGA_CATALOGO_NOME = 'Meta Quantitativa';
    private const ENTREGA_CATALOGO_DESCRICAO = 'Meta quantitativa padrão para entregas do PGD';

    public function __construct(
        private readonly PlanoEntregaEntregaStoreValidator $storeValidator,
        private readonly PlanoEntregaEntregaUpdateValidator $updateValidator,
    ) {}

    public function store(PlanoEntregaEntregaStoreDTO $dto): PlanoEntregaEntrega
    {
        $this->storeValidator->validar($dto);

        return DB::transaction(function () use ($dto) {
            $data = $dto->toModelArray();
            $data['entrega_id'] = $this->resolverEntregaCatalogoId();

            $entrega = new PlanoEntregaEntrega($data);
            $entrega->save();

            // TODO: Lógica de "Iniciar Automaticamente" (RN19-21) — card de ciclo de vida

            return $entrega->load('unidade');
        });
    }

    public function update(string $planoEntregaId, string $entregaId, PlanoEntregaEntregaUpdateDTO $dto): PlanoEntregaEntrega
    {
        $entrega = PlanoEntregaEntrega::where('id', $entregaId)
            ->where('plano_entrega_id', $planoEntregaId)
            ->first();

        if (!$entrega) {
            throw new NotFoundException('Entrega não encontrada.');
        }

        $this->updateValidator->validar($dto, $entrega);

        return DB::transaction(function () use ($entrega, $dto) {
            $entrega->fill($dto->toModelArray());
            $entrega->save();

            // TODO: Lógica de "Iniciar Automaticamente" (RN19-21) — card de ciclo de vida

            return $entrega->load('unidade');
        });
    }

    /**
     * Busca no catálogo de entregas um registro com tipo_indicador = QUANTIDADE.
     * Se não existir, cria um registro padrão.
     */
    private function resolverEntregaCatalogoId(): string
    {
        $entrega = Entrega::where('tipo_indicador', self::TIPO_INDICADOR_QUANTIDADE)->first();

        if ($entrega) {
            return $entrega->id;
        }

        $nova = new Entrega([
            'nome' => self::ENTREGA_CATALOGO_NOME,
            'descricao' => self::ENTREGA_CATALOGO_DESCRICAO,
            'tipo_indicador' => self::TIPO_INDICADOR_QUANTIDADE,
        ]);
        $nova->save();

        return $nova->id;
    }
}
