<?php

use App\Models\Afastamento;
use App\Models\TipoMotivoAfastamento;
use App\Repository\Afastamento\AfastamentoRepository;
use App\Repository\PlanoTrabalhoConsolidacaoRepository;
use App\Repository\PlanoTrabalhoRepository;
use App\Repository\UnidadeRepository;
use App\Repository\UsuarioRepository;
use App\V2\Ocorrencia\DTOs\OcorrenciaImpactoDTO;
use App\V2\Ocorrencia\DTOs\OcorrenciaOperacaoDTO;
use App\V2\Ocorrencia\OcorrenciaImpactoPolicy;
use App\V2\Ocorrencia\OcorrenciaService;
use App\V2\Ocorrencia\Validators\OcorrenciaStoreValidator;
use Carbon\CarbonInterface;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;

beforeEach(function () {
    $this->validator = Mockery::mock(OcorrenciaStoreValidator::class);
    $this->impactoPolicy = Mockery::mock(OcorrenciaImpactoPolicy::class);
    $this->afastamentoRepo = Mockery::mock(AfastamentoRepository::class);
    $this->ptRepo = Mockery::mock(PlanoTrabalhoRepository::class);
    $this->consolidacaoRepo = Mockery::mock(PlanoTrabalhoConsolidacaoRepository::class);
    $this->unidadeRepo = Mockery::mock(UnidadeRepository::class);
    $this->usuarioRepo = Mockery::mock(UsuarioRepository::class);

    $this->service = new OcorrenciaService(
        $this->validator,
        $this->impactoPolicy,
        $this->afastamentoRepo,
        $this->ptRepo,
        $this->consolidacaoRepo,
        $this->unidadeRepo,
        $this->usuarioRepo,
    );

    Auth::shouldReceive('id')->andReturn('user-logado');
});

describe('getGerenciadasComSubordinadasIds (via agentes)', function () {

    test('passa unidade IDs e paginação do repository para findAgentesVisiveis', function () {
        $this->unidadeRepo->shouldReceive('getGerenciadasComSubordinadasIds')
            ->once()->with('user-logado')
            ->andReturn(['unidade-a', 'unidade-b', 'unidade-c']);

        $paginator = new LengthAwarePaginator([], 0, 20, 1);

        $this->usuarioRepo->shouldReceive('findAgentesVisiveis')
            ->once()
            ->with('user-logado', ['unidade-a', 'unidade-b', 'unidade-c'], 'jo', 2, 20)
            ->andReturn($paginator);

        expect($this->service->agentes('jo', 2, 20))->toBe($paginator);
    });

    test('retorna paginação vazia quando usuário não gerencia nenhuma unidade', function () {
        $this->unidadeRepo->shouldReceive('getGerenciadasComSubordinadasIds')
            ->once()->with('user-logado')
            ->andReturn([]);

        $paginator = new LengthAwarePaginator([], 0, 20, 1);

        $this->usuarioRepo->shouldReceive('findAgentesVisiveis')
            ->once()
            ->with('user-logado', [], null, 1, 20)
            ->andReturn($paginator);

        expect($this->service->agentes())->toBe($paginator);
    });
});

describe('periodoExistente', function () {

    test('retorna null quando nenhuma ocorrência do agente cai no período', function () {
        $this->validator->shouldReceive('validarAutorizacao')
            ->once()->with('user-1', 'user-logado');

        $this->afastamentoRepo->shouldReceive('findPrimeiraComDataNoPeriodo')
            ->once()
            ->withArgs(function (string $usuarioId, CarbonInterface $inicio, CarbonInterface $fim) {
                return $usuarioId === 'user-1'
                    && $inicio->toDateTimeString() === '2026-03-01 00:00:00'
                    && $fim->toDateTimeString() === '2026-03-10 23:59:59';
            })
            ->andReturn(null);

        expect($this->service->periodoExistente('user-1', '2026-03-01', '2026-03-10'))->toBeNull();
    });

    test('retorna motivo e período da ocorrência que já possui data no intervalo', function () {
        $tipo = Mockery::mock(TipoMotivoAfastamento::class)->makePartial();
        $tipo->shouldReceive('getAttribute')->with('nome')->andReturn('Férias');

        $afastamento = Mockery::mock(Afastamento::class)->makePartial();
        $afastamento->shouldReceive('getAttribute')->andReturnUsing(function (string $key) use ($tipo) {
            return match ($key) {
                'id' => 'af-1',
                'data_inicio' => '2026-02-20 00:00:00',
                'data_fim' => '2026-03-04 00:00:00',
                'tipoMotivoAfastamento' => $tipo,
                default => null,
            };
        });

        $this->validator->shouldReceive('validarAutorizacao')->once();
        $this->afastamentoRepo->shouldReceive('findPrimeiraComDataNoPeriodo')
            ->once()
            ->andReturn($afastamento);

        $result = $this->service->periodoExistente('user-1', '2026-03-01', '2026-03-10');

        expect($result)->not->toBeNull()
            ->and($result->toArray())->toBe([
                'id' => 'af-1',
                'motivo' => 'Férias',
                'data_inicio' => '2026-02-20',
                'data_fim' => '2026-03-04',
            ]);
    });
});

describe('impactoConsolidacoes', function () {

    test('bloqueia exclusão quando ocorrência tem mais de 365 dias', function () {
        $afastamento = Mockery::mock(Afastamento::class)->makePartial();
        $afastamento->shouldReceive('getAttribute')->with('created_at')->andReturn(now()->subDays(400));

        $this->afastamentoRepo->shouldReceive('findById')
            ->once()->with('af-old')->andReturn($afastamento);

        $this->impactoPolicy->shouldNotReceive('calcularImpacto');

        $dto = new OcorrenciaOperacaoDTO('user-1', '2026-01-01', '2026-01-31', 'af-old', 'excluir');
        $result = $this->service->impactoConsolidacoes($dto);

        expect($result->operacaoBloqueada)->toBeTrue();
    });

    test('delega ao policy quando exclusão tem menos de 365 dias', function () {
        $afastamento = Mockery::mock(Afastamento::class)->makePartial();
        $afastamento->shouldReceive('getAttribute')->with('created_at')->andReturn(now()->subDays(100));

        $this->afastamentoRepo->shouldReceive('findById')
            ->once()->with('af-recent')->andReturn($afastamento);

        $this->impactoPolicy->shouldReceive('calcularImpacto')
            ->once()->andReturn(OcorrenciaImpactoDTO::semImpacto());

        $dto = new OcorrenciaOperacaoDTO('user-1', '2026-01-01', '2026-01-31', 'af-recent', 'excluir');
        $result = $this->service->impactoConsolidacoes($dto);

        expect($result->operacaoBloqueada)->toBeFalse();
    });

    test('delega ao policy para operações que não são exclusão', function () {
        $this->afastamentoRepo->shouldNotReceive('findById');

        $this->impactoPolicy->shouldReceive('calcularImpacto')
            ->once()->andReturn(OcorrenciaImpactoDTO::semImpacto());

        $dto = new OcorrenciaOperacaoDTO('user-1', '2026-01-01', '2026-01-31', null, 'criar');
        $result = $this->service->impactoConsolidacoes($dto);

        expect($result->operacaoBloqueada)->toBeFalse();
    });
});
