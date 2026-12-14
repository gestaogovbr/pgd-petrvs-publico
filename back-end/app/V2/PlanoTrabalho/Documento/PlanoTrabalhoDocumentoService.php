<?php

declare(strict_types=1);

namespace App\V2\PlanoTrabalho\Documento;

use App\Enums\StatusEnum;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidateException;
use App\Models\Documento;
use App\Models\DocumentoAssinatura;
use App\Models\PlanoTrabalho;
use App\Repository\DocumentoAssinaturaRepository;
use App\Repository\DocumentoRepository;
use App\Repository\PlanoTrabalhoRepository;
use App\Support\SafeHtml;
use App\V2\StatusService;
use App\V2\PlanoTrabalho\Consolidacao\GeradorPeriodosAvaliativos;
use App\V2\PlanoTrabalho\Consolidacao\CopiadorContribuicoesExecucao;
use App\V2\PlanoTrabalho\Documento\TCR\DTOs\TCRAssinaturaDTO;
use App\V2\PlanoTrabalho\Documento\TCR\TCRAssinaturaPolicy;
use App\V2\PlanoTrabalho\Documento\TCR\TCRDatasourceBuilder;
use App\V2\PlanoTrabalho\Documento\TCR\DTOs\TCRDocumentoDTO;
use App\V2\PlanoTrabalho\Documento\TCR\TCRTemplateRenderer;
use App\V2\PlanoTrabalho\Documento\Validators\PlanoTrabalhoDocumentoAssinarValidator;
use App\V2\PlanoTrabalho\Documento\Validators\PlanoTrabalhoDocumentoAuthorizationValidator;
use App\V2\PlanoTrabalho\Documento\Validators\PlanoTrabalhoDocumentoCancelarAssinaturaValidator;
use App\V2\PlanoTrabalho\Documento\Validators\PlanoTrabalhoDocumentoStoreValidator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;

class PlanoTrabalhoDocumentoService
{
    public function __construct(
        private readonly DocumentoRepository $documentoRepository,
        private readonly DocumentoAssinaturaRepository $assinaturaRepository,
        private readonly PlanoTrabalhoRepository $planoTrabalhoRepository,
        private readonly PlanoTrabalhoDocumentoAuthorizationValidator $authValidator,
        private readonly PlanoTrabalhoDocumentoStoreValidator $storeValidator,
        private readonly PlanoTrabalhoDocumentoAssinarValidator $assinarValidator,
        private readonly PlanoTrabalhoDocumentoCancelarAssinaturaValidator $cancelarAssinaturaValidator,
        private readonly TCRAssinaturaPolicy $assinaturaPolicy,
        private readonly TCRDatasourceBuilder $datasourceBuilder,
        private readonly TCRTemplateRenderer $renderer,
        private readonly StatusService $statusService,
        private readonly GeradorPeriodosAvaliativos $geradorPeriodos,
        private readonly CopiadorContribuicoesExecucao $copiadorContribuicoes,
    ) {}

    public function show(string $planoTrabalhoId): array
    {
        $this->authValidator->validar($planoTrabalhoId, Auth::id());

        $documento = $this->documentoRepository->findTcrByPlanoTrabalhoId($planoTrabalhoId);
        $assinaturasRevogadas = $this->assinaturaRepository->listarRevogadasPorPlanoTrabalho($planoTrabalhoId);

        if ($documento === null) {
            if ($assinaturasRevogadas->isEmpty()) {
                throw new NotFoundException('Documento não encontrado para este Plano de Trabalho.');
            }

            return [
                'numero' => null,
                'titulo' => null,
                'conteudo' => null,
                'assinaturas' => [],
                'assinaturas_revogadas' => $assinaturasRevogadas
                    ->map(fn (DocumentoAssinatura $assinatura) => $this->mapearAssinaturaRevogada($assinatura))
                    ->values()
                    ->all(),
            ];
        }

        return [
            'numero' => $documento->numero,
            'titulo' => $documento->titulo,
            'conteudo' => $documento->conteudo,
            'assinaturas' => $documento->assinaturas->map(fn (DocumentoAssinatura $assinatura) => $this->mapearAssinaturaAtiva($assinatura))->values()->all(),
            'assinaturas_revogadas' => $assinaturasRevogadas
                ->map(fn (DocumentoAssinatura $assinatura) => $this->mapearAssinaturaRevogada($assinatura))
                ->values()
                ->all(),
        ];
    }

    /** @return array{id: string, usuario_id: string, usuario_nome: string, data_assinatura: mixed} */
    private function mapearAssinaturaAtiva(DocumentoAssinatura $assinatura): array
    {
        return [
            'id' => $assinatura->id,
            'usuario_id' => $assinatura->usuario_id,
            'usuario_nome' => $assinatura->usuario?->nome_social ?? $assinatura->usuario?->nome ?? '',
            'data_assinatura' => $assinatura->data_assinatura,
        ];
    }

    /** @return array{id: string, usuario_id: string, usuario_nome: string, data_assinatura: mixed, data_revogacao: mixed} */
    private function mapearAssinaturaRevogada(DocumentoAssinatura $assinatura): array
    {
        return [
            'id' => $assinatura->id,
            'usuario_id' => $assinatura->usuario_id,
            'usuario_nome' => $assinatura->usuario?->nome_social ?? $assinatura->usuario?->nome ?? '',
            'data_assinatura' => $assinatura->data_assinatura,
            'data_revogacao' => $assinatura->deleted_at,
        ];
    }

    public function store(string $planoTrabalhoId, ?string $justificativa = null): Documento
    {
        $plano = $this->authValidator->validar($planoTrabalhoId, Auth::id());
        $justificativa = $this->storeValidator->validar($plano, $justificativa ?? $plano->justificativa);

        $documentoExistente = $this->documentoRepository->findTcrByPlanoTrabalhoId($planoTrabalhoId);

        if ($documentoExistente !== null) {
            return $documentoExistente;
        }

        $plano = $this->planoTrabalhoRepository->loadRelacoesTCR($plano);

        $template = $this->datasourceBuilder->getTemplate($plano);
        if ($template === '') {
            throw new ValidateException(
                'O regramento do Plano de Trabalho não possui template de TCR configurado.'
            );
        }

        $datasource = $this->datasourceBuilder->getDatasource($plano);

        $dto = new TCRDocumentoDTO(
            planoTrabalhoId: $planoTrabalhoId,
            entidadeId: $this->resolverEntidadeId($plano),
            // VULN-AP2042-003: o template injeta campos escritos por usuários
            // (descrições de entregas/atividades, texto_complementar rich text).
            // Sanitiza o documento final com allowlist — preserva o HTML
            // legítimo e remove script/eventos/esquemas perigosos antes de
            // persistir (protege também o PDF gerado a partir do conteudo).
            conteudo: SafeHtml::sanitize(
                $this->renderer->render($template, $datasource)
            ),
            template: $template,
            dataset: $this->datasourceBuilder->getDataset(),
            datasource: $datasource,
            templateId: $this->datasourceBuilder->getTemplateId($plano),
        );

        return DB::transaction(function () use ($planoTrabalhoId, $justificativa, $dto) {
            $this->planoTrabalhoRepository->update($planoTrabalhoId, [
                'justificativa' => $justificativa,
            ]);

            $documento = $this->documentoRepository->createFromTCR($dto);

            $this->planoTrabalhoRepository->update($planoTrabalhoId, [
                'documento_id' => $documento->id,
            ]);

            return $documento;
        });
    }

    public function assinar(string $planoTrabalhoId): DocumentoAssinatura
    {
        $usuarioId = Auth::id();
        $plano = $this->authValidator->validarAssinatura($planoTrabalhoId, $usuarioId);

        $assinaturaExistente = $this->buscarAssinaturaExistente($planoTrabalhoId, $usuarioId);
        if ($assinaturaExistente !== null) {
            return $assinaturaExistente;
        }

        $documento = $this->assinarValidator->validar($plano, $usuarioId, Auth::user()->cpf);

        $dto = TCRAssinaturaDTO::fromDocumento($documento, $usuarioId);

        return DB::transaction(function () use ($plano, $planoTrabalhoId, $documento, $dto, $usuarioId) {
            $this->planoTrabalhoRepository->findByIdForUpdate($planoTrabalhoId);

            $assinaturaExistente = $this->assinaturaRepository->findByDocumentoAndUsuario($documento->id, $usuarioId);
            if ($assinaturaExistente !== null) {
                return $assinaturaExistente;
            }

            $this->assinarValidator->validarSlotGestorDisponivel($plano, $usuarioId, $documento);

            $assinatura = $this->assinaturaRepository->createFromTCR($dto);

            $status = $this->assinaturaPolicy->todasRealizadas($plano, $documento->id)
                ? StatusEnum::ATIVO->value
                : StatusEnum::AGUARDANDO_ASSINATURA->value;

            $this->statusService->atualizaStatus(
                $plano,
                $status,
                "Registrada a assinatura do servidor: " . Auth::user()->nome . "."
            );

            if ($status === StatusEnum::ATIVO->value) {
                $this->geradorPeriodos->gerar($plano);
                $this->copiadorContribuicoes->copiar($plano);
            }

            return $assinatura;
        });
    }

    public function cancelarAssinatura(string $planoTrabalhoId): void
    {
        $usuarioId = Auth::id();
        $plano = $this->authValidator->validar($planoTrabalhoId, $usuarioId);
        $documento = $this->cancelarAssinaturaValidator->validar($plano, $usuarioId, Auth::user()->cpf);

        DB::transaction(function () use ($plano, $planoTrabalhoId, $documento, $usuarioId) {
            $this->planoTrabalhoRepository->findByIdForUpdate($planoTrabalhoId);

            $this->assinaturaRepository->deleteAssinaturaUsuario($documento->id, $usuarioId);

            $status = $this->assinaturaRepository->existeAlgumaAssinatura($documento->id)
                ? StatusEnum::AGUARDANDO_ASSINATURA->value
                : StatusEnum::INCLUIDO->value;

            $this->statusService->atualizaStatus(
                $plano,
                $status,
                "Cancelada a assinatura do servidor: " . Auth::user()->nome . "."
            );
        });
    }

    private function buscarAssinaturaExistente(string $planoTrabalhoId, string $usuarioId): ?DocumentoAssinatura
    {
        $documento = $this->documentoRepository->findTcrByPlanoTrabalhoId($planoTrabalhoId);

        if ($documento === null) {
            return null;
        }

        return $this->assinaturaRepository->findByDocumentoAndUsuario($documento->id, $usuarioId);
    }

    private function resolverEntidadeId(PlanoTrabalho $plano): string
    {
        $entidadeId = Session::get('entidade_id')
            ?? $plano->unidade?->entidade_id
            ?? $plano->unidade?->entidade?->id;

        if (!is_string($entidadeId) || $entidadeId === '') {
            throw new ValidateException(
                'Não foi possível identificar a entidade para gerar o documento TCR. Faça login novamente.'
            );
        }

        return $entidadeId;
    }
}
