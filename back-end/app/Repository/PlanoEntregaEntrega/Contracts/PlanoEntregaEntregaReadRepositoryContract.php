<?php

declare(strict_types=1);

namespace App\Repository\PlanoEntregaEntrega\Contracts;

use App\V2\PlanoEntrega\Entrega\DTOs\ElegiveisPontoFocalQueryDTO;
use App\V2\PlanoEntrega\Entrega\DTOs\EntregaLegadoDTO;
use App\V2\PlanoEntrega\Entrega\DTOs\ResumoEntregaDTO;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;

/**
 * @see \App\Repository\PlanoEntregaEntrega\Eloquent\EloquentPlanoEntregaEntregaReadRepository
 */
interface PlanoEntregaEntregaReadRepositoryContract
{
    /**
     * @return \App\Models\PlanoEntregaEntrega|null
     */
    public function findById(string|int $id): ?Model;

    /**
     * Busca uma entrega garantindo que pertence ao plano de entregas informado.
     *
     * @return \App\Models\PlanoEntregaEntrega|null
     */
    public function findByIdAndPlano(string $id, string $planoEntregaId): ?Model;

    /**
     * @return \App\Models\PlanoEntregaEntrega|null
     */
    public function findByIdComRelacoes(string $id, string $planoEntregaId): ?Model;

    /**
     * Busca a entrega com a relação de catálogo (tipo_indicador) carregada.
     *
     * @return \App\Models\PlanoEntregaEntrega|null
     */
    public function findByIdAndPlanoComTipoIndicador(string $id, string $planoEntregaId): ?Model;

    /**
     * lockForUpdate, para uso dentro de transações.
     *
     * @return \App\Models\PlanoEntregaEntrega|null
     */
    public function findByIdForUpdate(string $id): ?Model;

    public function resumoEscalarEntrega(string $entregaId): ResumoEntregaDTO;

    /**
     * #2495 RN40/RN42: entregas de um Plano de Entregas, para seleção de vínculo.
     *
     * @return list<array{id: string, nome: string}>
     */
    public function listarPorPlano(string $planoEntregaId): array;

    /**
     * #2495 RN48-50: encadeamento Unidade › Plano › Entrega + etiqueta, por id de entrega.
     *
     * @param list<string> $entregaIds
     * @return array<string, array{cadeia: list<string>, nome: string, etiqueta: ?string, unidade_id: string}>
     */
    public function dadosEncadeamento(array $entregaIds): array;

    /**
     * #2495 RN37/RN38/RN42: dentre as entregas informadas, as que NÃO pertencem a
     * nenhuma das unidades elegíveis (superiores/subordinadas).
     *
     * @param list<string> $entregaIds
     * @param list<string> $unidadeIdsElegiveis
     * @return list<string>
     */
    public function idsForaDasUnidades(array $entregaIds, array $unidadeIdsElegiveis): array;

    /** @return array<int, array<string, mixed>> */
    public function participantesDaEntrega(string $entregaId): array;

    /** @return array<int, array<string, mixed>> */
    public function contribuicoesIndividuais(string $entregaId): array;

    /**
     * RN23-RN27: Planos de Trabalho (não cancelados e não excluídos) com contribuição
     * vinculada à entrega (planos_trabalhos_entregas.plano_entrega_entrega_id), com
     * status do PT, vigência e flag de período avaliativo enviado à avaliação
     * (consolidação CONCLUIDO/AVALIADO relacionada à contribuição da entrega),
     * para a validação de alteração de datas da Entrega.
     *
     * @return list<\App\V2\PlanoEntrega\Entrega\DTOs\PlanoTrabalhoValidacaoDatasDTO>
     */
    public function ptsComContribuicaoParaValidacaoDatas(string $entregaId): array;

    /** @return array<int, array<string, mixed>> */
    public function registrosExecucaoIndividuais(string $entregaId, ?string $participanteId = null, ?string $periodoInicio = null, ?string $periodoFim = null): array;

    /** @return array<int, array{usuario_id: string, nome: string}> */
    public function participantesComRegistroIndividual(string $entregaId): array;

    /** @return LengthAwarePaginator<object{id: string, nome: string}> */
    public function usuariosElegiveisPontoFocal(string $unidadeId, ElegiveisPontoFocalQueryDTO $query): LengthAwarePaginator;

    public function isUsuarioElegivelPontoFocal(string $unidadeId, string $usuarioId): bool;

    /** @return array<int, array{codigo: string, justificativa: ?string, data_hora: ?string, responsavel: ?string}> */
    public function historicoEntrega(string $entregaId): array;

    /** Dados da entrega que existiam na v1 e não são tratados pelas telas v2. */
    public function buscarDadosLegado(string $entregaId): EntregaLegadoDTO;

    /**
     * #2498 RN85/RN87: Entregas de um plano com os vínculos (objetivos/processos)
     * carregados, para a clonagem. Ordenadas por hierarquia (pais antes dos filhos).
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, \App\Models\PlanoEntregaEntrega>
     */
    public function findAllByPlanoComVinculos(string $planoEntregaId): \Illuminate\Database\Eloquent\Collection;

    /**
     * RN19/RN37: Entregas elegíveis ao início automático na data de referência:
     * toggle Iniciar Automaticamente habilitado, situação Incluída, data prevista de
     * início já alcançada (data_inicio <= dataRef) e Plano de Entregas Em execução (ATIVO).
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, \App\Models\PlanoEntregaEntrega>
     */
    public function findElegiveisInicioAutomatico(string $dataRef): \Illuminate\Database\Eloquent\Collection;
}
