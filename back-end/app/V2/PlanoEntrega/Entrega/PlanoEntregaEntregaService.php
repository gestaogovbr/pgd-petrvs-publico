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

    public function store(PlanoEntregaEntregaStoreDTO $dto, string $usuarioLogadoId): PlanoEntregaEntrega
    {
        $this->authorizationValidator->validar($dto->planoEntregaId, $usuarioLogadoId);
        $this->storeValidator->validar($dto);

        return DB::transaction(function () use ($dto) {
            $data = $dto->toModelArray();
            $data['entrega_id'] = $this->resolverEntregaCatalogoId();

            // TODO: Lógica de "Iniciar Automaticamente" (RN19-21) — card de ciclo de vida

            return $this->planoEntregaEntregaRepository->create($data);
        });
    }

    public function update(
        string $planoEntregaId,
        string $entregaId,
        PlanoEntregaEntregaUpdateDTO $dto,
        string $usuarioLogadoId,
    ): PlanoEntregaEntrega {
        $this->authorizationValidator->validar($planoEntregaId, $usuarioLogadoId);

        $entrega = $this->planoEntregaEntregaRepository->findByIdAndPlano($entregaId, $planoEntregaId);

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

    public function detalhe(string $planoEntregaId, string $entregaId, string $usuarioLogadoId): EntregaDetalheDTO
    {
        $this->planoAuthorizationValidator->autorizarLeitura($planoEntregaId, $usuarioLogadoId);

        $entrega = $this->planoEntregaEntregaRepository->findByIdComRelacoes($entregaId, $planoEntregaId);

        if ($entrega === null) {
            throw new NotFoundException('Entrega não encontrada.');
        }

        $esforco = $this->planoEntregaEntregaRepository->esforcoDaEntrega($entrega->id);
        $participantes = $this->planoEntregaEntregaRepository->participantesDaEntrega($entrega->id);
        $contribuicoes = $this->planoEntregaEntregaRepository->contribuicoesIndividuais($entrega->id);

        $meta = (array) ($entrega->meta ?? []);
        $realizado = (array) ($entrega->realizado ?? []);
        $metaValor = (float) ($meta['quantitativo'] ?? $meta['porcentagem'] ?? 0);
        $valorAtingido = (float) ($realizado['quantitativo'] ?? $realizado['porcentagem'] ?? 0);
        $percentualAlcance = $metaValor > 0 ? round($valorAtingido / $metaValor * 100, 1) : 0.0;

        return new EntregaDetalheDTO(
            id: $entrega->id,
            planoEntregaId: $entrega->plano_entrega_id,
            planoEntregaNumero: $entrega->planoEntrega?->numero !== null ? (int) $entrega->planoEntrega->numero : null,
            nome: $entrega->descricao_entrega ?? '',
            descricao: $entrega->descricao,
            descricaoMeta: $entrega->descricao_meta,
            dataInicio: $entrega->data_inicio,
            dataFim: $entrega->data_fim,
            metaValor: $metaValor,
            valorAtingido: $valorAtingido,
            percentualAlcance: $percentualAlcance,
            esforcoPlanejado: round($esforco['planejado'], 1),
            esforcoRealizado: round($esforco['realizado'], 1),
            repeticaoAtiva: (bool) $entrega->repeticao_ativa,
            repeticaoValor: $entrega->repeticao_valor !== null ? (int) $entrega->repeticao_valor : null,
            repeticaoUnidade: $entrega->repeticao_unidade,
            destinatario: $entrega->destinatario,
            unidadeSigla: $entrega->unidade?->sigla,
            etiquetas: is_array($entrega->etiquetas) ? $entrega->etiquetas : [],
            vinculoPlanejamento: $this->planoEntregaEntregaRepository->possuiVinculoPlanejamento($entrega->id),
            vinculoCadeiaValor: $this->planoEntregaEntregaRepository->possuiVinculoCadeiaValor($entrega->id),
            participantes: $participantes,
            contribuicoes: $contribuicoes,
        );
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
