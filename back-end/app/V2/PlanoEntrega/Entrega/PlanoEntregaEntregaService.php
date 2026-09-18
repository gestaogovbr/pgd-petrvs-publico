<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Entrega;

use App\Exceptions\NotFoundException;
use App\Models\PlanoEntregaEntrega;
use App\Repository\EntregaRepository;
use App\Repository\PlanoEntregaEntregaRepository;
use App\V2\PlanoEntrega\Entrega\DTOs\EntregaDetalheDTO;
use App\V2\PlanoEntrega\Entrega\DTOs\PlanoEntregaEntregaStoreDTO;
use App\V2\PlanoEntrega\Entrega\DTOs\PlanoEntregaEntregaUpdateDTO;
use App\V2\PlanoEntrega\Entrega\Validators\PlanoEntregaEntregaAuthorizationValidator;
use App\V2\PlanoEntrega\Entrega\Validators\PlanoEntregaEntregaStoreValidator;
use App\V2\PlanoEntrega\Entrega\Validators\PlanoEntregaEntregaUpdateValidator;
use App\V2\PlanoEntrega\Validators\PlanoEntregaAuthorizationValidator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class PlanoEntregaEntregaService
{
    private const TIPO_INDICADOR_QUANTIDADE = 'QUANTIDADE';
    private const ENTREGA_CATALOGO_NOME = 'Meta Quantitativa';
    private const ENTREGA_CATALOGO_DESCRICAO = 'Meta quantitativa padrão para entregas do PGD';

    public function __construct(
        private readonly PlanoEntregaEntregaAuthorizationValidator $authorizationValidator,
        private readonly PlanoEntregaEntregaStoreValidator $storeValidator,
        private readonly PlanoEntregaEntregaUpdateValidator $updateValidator,
        private readonly PlanoEntregaEntregaRepository $planoEntregaEntregaRepository,
        private readonly EntregaRepository $catalogoEntregaRepository,
        private readonly PlanoEntregaAuthorizationValidator $planoAuthorizationValidator,
    ) {}

    public function store(PlanoEntregaEntregaStoreDTO $dto): PlanoEntregaEntrega
    {
        $this->authorizationValidator->validar($dto->planoEntregaId, (string) Auth::id());
        $this->storeValidator->validar($dto);

        return DB::transaction(function () use ($dto) {
            $data = $dto->toModelArray();
            $data['entrega_id'] = $this->resolverEntregaCatalogoId();

            // TODO: Lógica de "Iniciar Automaticamente" (RN19-21) — card de ciclo de vida

            return $this->planoEntregaEntregaRepository->create($data);
        });
    }

    public function update(PlanoEntregaEntregaUpdateDTO $dto): PlanoEntregaEntrega
    {
        $this->authorizationValidator->validar($dto->planoEntregaId, (string) Auth::id());

        $entrega = $this->planoEntregaEntregaRepository->findByIdAndPlano($dto->entregaId, $dto->planoEntregaId);

        if ($entrega === null) {
            throw new NotFoundException('Entrega não encontrada.');
        }

        $this->updateValidator->validar($dto, $entrega);

        return DB::transaction(function () use ($entrega, $dto) {
            // TODO: Lógica de "Iniciar Automaticamente" (RN19-21) — card de ciclo de vida

            $atualizada = $this->planoEntregaEntregaRepository->update($entrega->id, $dto->toModelArray());

            if ($atualizada === null) {
                throw new NotFoundException('Entrega não encontrada.');
            }

            return $atualizada;
        });
    }

    public function detalhe(string $planoEntregaId, string $entregaId): EntregaDetalheDTO
    {
        $this->planoAuthorizationValidator->autorizarLeitura($planoEntregaId, (string) Auth::id());

        $entrega = $this->planoEntregaEntregaRepository->findByIdComRelacoes($entregaId, $planoEntregaId);

        if ($entrega === null) {
            throw new NotFoundException('Entrega não encontrada.');
        }

        $resumo = $this->planoEntregaEntregaRepository->resumoEscalarEntrega($entrega->id);
        $participantes = $this->planoEntregaEntregaRepository->participantesDaEntrega($entrega->id);
        $contribuicoes = $this->planoEntregaEntregaRepository->contribuicoesIndividuais($entrega->id);

        return EntregaDetalheDTO::fromEntrega($entrega, $resumo, $participantes, $contribuicoes);
    }

    /**
     * Busca no catálogo de entregas um registro com tipo_indicador = QUANTIDADE.
     * Se não existir, cria um registro padrão.
     */
    private function resolverEntregaCatalogoId(): string
    {
        $entrega = $this->catalogoEntregaRepository->findFirstByTipoIndicador(self::TIPO_INDICADOR_QUANTIDADE);

        if ($entrega !== null) {
            return $entrega->id;
        }

        $nova = $this->catalogoEntregaRepository->create([
            'nome' => self::ENTREGA_CATALOGO_NOME,
            'descricao' => self::ENTREGA_CATALOGO_DESCRICAO,
            'tipo_indicador' => self::TIPO_INDICADOR_QUANTIDADE,
        ]);

        return $nova->id;
    }
}
