<?php

use App\Models\Documento;
use App\Repository\DocumentoAssinaturaRepository;
use App\Repository\DocumentoRepository;
use App\Repository\PlanoTrabalhoRepository;
use App\V2\PlanoTrabalho\Consolidacao\GeradorPeriodosAvaliativos;
use App\V2\PlanoTrabalho\Documento\Validators\PlanoTrabalhoDocumentoAssinarValidator;
use App\V2\PlanoTrabalho\Documento\Validators\PlanoTrabalhoDocumentoAuthorizationValidator;
use App\V2\PlanoTrabalho\Documento\Validators\PlanoTrabalhoDocumentoCancelarAssinaturaValidator;
use App\V2\PlanoTrabalho\Documento\Validators\PlanoTrabalhoDocumentoStoreValidator;
use App\V2\PlanoTrabalho\Documento\PlanoTrabalhoDocumentoService;
use App\V2\PlanoTrabalho\Documento\TCR\DTOs\TCRDocumentoDTO as TCRDocumentoDTOAlias;
use App\V2\PlanoTrabalho\Documento\TCR\TCRAssinaturaPolicy;
use App\V2\PlanoTrabalho\Documento\TCR\TCRDatasourceBuilder;
use App\V2\PlanoTrabalho\Documento\TCR\TCRTemplateRenderer;
use App\V2\StatusService;
use App\Models\PlanoTrabalho;
use App\Models\Usuario;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
use Tests\TestCase;

// use function Pest\Laravel\instance; — removido (não usado)

uses(TestCase::class);

/**
 * VULN-AP2042-003: o conteudo do TCR injeta campos escritos por usuários
 * (descrições de entrega/atividade em texto puro e texto_complementar
 * rich text). A sanitização SafeHtml precisa preservar o HTML legítimo
 * (layout do template, rich text) e remover conteúdo ativo.
 */
describe('PlanoTrabalhoDocumentoService::store — sanitização do conteudo do TCR (VULN-AP2042-003)', function () {

    beforeEach(function () {
        $this->documentoRepo = Mockery::mock(DocumentoRepository::class);
        $this->assinaturaRepo = Mockery::mock(DocumentoAssinaturaRepository::class);
        $this->planoRepo = Mockery::mock(PlanoTrabalhoRepository::class);
        $this->authValidator = Mockery::mock(PlanoTrabalhoDocumentoAuthorizationValidator::class);
        $this->storeValidator = Mockery::mock(PlanoTrabalhoDocumentoStoreValidator::class);
        $this->assinarValidator = Mockery::mock(PlanoTrabalhoDocumentoAssinarValidator::class);
        $this->cancelarAssinaturaValidator = Mockery::mock(PlanoTrabalhoDocumentoCancelarAssinaturaValidator::class);
        $this->assinaturaPolicy = Mockery::mock(TCRAssinaturaPolicy::class);
        $this->datasourceBuilder = Mockery::mock(TCRDatasourceBuilder::class);
        $this->statusService = Mockery::mock(StatusService::class);
        $this->geradorPeriodos = Mockery::mock(GeradorPeriodosAvaliativos::class);
        $this->copiadorContribuicoes = Mockery::mock(App\V2\PlanoTrabalho\Consolidacao\CopiadorContribuicoesExecucao::class);

        // renderer REAL: valida o pipeline template→datasource→conteudo
        $this->renderer = new TCRTemplateRenderer();

        $this->service = new PlanoTrabalhoDocumentoService(
            $this->documentoRepo,
            $this->assinaturaRepo,
            $this->planoRepo,
            $this->authValidator,
            $this->storeValidator,
            $this->assinarValidator,
            $this->cancelarAssinaturaValidator,
            $this->assinaturaPolicy,
            $this->datasourceBuilder,
            $this->renderer,
            $this->statusService,
            $this->geradorPeriodos,
            $this->copiadorContribuicoes,
        );

        /** @var PlanoTrabalho $plano */
        $this->plano = Mockery::mock(PlanoTrabalho::class)->makePartial();
        $this->plano->id = 'plano-1';

        $usuario = Mockery::mock(Usuario::class)->makePartial();
        $usuario->nome = 'João';
        Auth::shouldReceive('id')->andReturn('user-1');
        Auth::shouldReceive('user')->andReturn($usuario);
    });

    afterEach(function () {
        Mockery::close();
    });

    function gerarTcrComDescricao(string $descricaoUsuario): TCRDocumentoDTOAlias
    {
        $test = test();
        $test->authValidator->shouldReceive('validar')->once()->andReturn($test->plano);
        $test->storeValidator->shouldReceive('validar')->once()->with($test->plano, null)->andReturn(null);
        $test->documentoRepo->shouldReceive('findTcrByPlanoTrabalhoId')->andReturn(null);
        $test->planoRepo->shouldReceive('loadRelacoesTCR')->once()->andReturn($test->plano);

        $test->datasourceBuilder->shouldReceive('getTemplate')->andReturn('<p>Participante {{usuario.nome}}</p><ul>{{for:entregas[entrega]}}<li>{{entrega.descricao}}</li>{{end-for}}</ul>');
        $test->datasourceBuilder->shouldReceive('getDataset')->andReturn([]);
        $test->datasourceBuilder->shouldReceive('getTemplateId')->andReturn('tmpl-1');
        $test->renderer2 = null;
        $test->datasourceBuilder->shouldReceive('getDatasource')->andReturn((object) [
            'usuario' => ['nome' => 'João <b>da Silva</b>'],
            'entregas' => [
                ['descricao' => $descricaoUsuario],
            ],
        ]);
        Session::shouldReceive('get')->with('entidade_id')->andReturn('entidade-1');

        $novoDoc = Mockery::mock(Documento::class)->makePartial();
        $novoDoc->id = 'doc-novo';

        $test->planoRepo->shouldReceive('update')->once()->with('plano-1', ['justificativa' => null]);
        $dtoCapturado = null;
        $test->documentoRepo->shouldReceive('createFromTCR')->once()->with(Mockery::on(function ($dto) use (&$dtoCapturado) {
            $dtoCapturado = $dto;

            return true;
        }))->andReturnUsing(function () use (&$dtoCapturado, $novoDoc) {
            // guarda o DTO para as asserções
            test()->dtoCapturado = $dtoCapturado;

            return $novoDoc;
        });
        $test->planoRepo->shouldReceive('update')->once()->with('plano-1', ['documento_id' => 'doc-novo']);

        $test->service->store('plano-1');

        return test()->dtoCapturado;
    }

    test('descrição de entrega com HTML malicioso é sanitizada (script e eventos removidos)', function () {
        $dto = gerarTcrComDescricao('Descrição <img src=x onerror=alert(document.cookie)> e <script>alert(1)</script>fim');

        expect($dto->conteudo)->not->toContain('onerror')
            ->and($dto->conteudo)->not->toContain('<script')
            ->and($dto->conteudo)->toContain('Descrição')
            ->and($dto->conteudo)->toContain('fim');    });

    test('rich text legítimo do texto_complementar é preservado (negrito, itálico, lista, link http)', function () {
        $dto = gerarTcrComDescricao('<p><strong>Entrega prioritária</strong> com <em>prazo</em>.</p><ul><li>item</li></ul><a href="https://gestao.gov.br/lei">Lei</a>');

        expect($dto->conteudo)->toContain('<strong>Entrega prioritária</strong>')
            ->and($dto->conteudo)->toContain('<em>prazo</em>')
            ->and($dto->conteudo)->toContain('<li>item</li>')
            ->and($dto->conteudo)->toContain('href="https://gestao.gov.br/lei"');
    });

    test('esquema javascript: em link é removido', function () {
        $dto = gerarTcrComDescricao('<a href="javascript:alert(document.cookie)">clique</a>');

        expect($dto->conteudo)->not->toContain('javascript:')
            ->and($dto->conteudo)->toContain('clique');
    });

    test('quebras de linha e acentos de texto puro são preservados', function () {
        $dto = gerarTcrComDescricao("Primeira linha com acentuação: ação, coração, atribuição.\nSegunda linha");

        expect($dto->conteudo)->toContain('ação, coração, atribuição')
            ->and($dto->conteudo)->toContain('Segunda linha');
    });
});
