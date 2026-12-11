<?php

use App\Models\Avaliacao;
use App\Models\PlanoEntrega;
use App\Models\TipoAvaliacaoNota;
use App\Repository\AvaliacaoRepository;
use App\Repository\PlanoEntregaRepository;
use App\V2\PlanoEntrega\Avaliacao\DTOs\PlanoEntregaAvaliacaoCancelamentoDTO;
use App\V2\PlanoEntrega\Avaliacao\DTOs\PlanoEntregaAvaliacaoStoreDTO;
use App\V2\PlanoEntrega\Avaliacao\PlanoEntregaAvaliacaoService;
use App\V2\PlanoEntrega\Avaliacao\Validators\PlanoEntregaAvaliacaoCancelamentoValidator;
use App\V2\PlanoEntrega\Avaliacao\Validators\PlanoEntregaAvaliacaoStoreValidator;
use App\V2\PlanoEntrega\Validators\PlanoEntregaLifecycleAuthorizationValidator;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function () {
    $this->authValidator = Mockery::mock(PlanoEntregaLifecycleAuthorizationValidator::class);
    $this->storeValidator = Mockery::mock(PlanoEntregaAvaliacaoStoreValidator::class);
    $this->cancelamentoValidator = Mockery::mock(PlanoEntregaAvaliacaoCancelamentoValidator::class);
    $this->avaliacaoRepository = Mockery::mock(AvaliacaoRepository::class);
    $this->planoEntregaRepository = Mockery::mock(PlanoEntregaRepository::class);

    // DB::transaction executa o callback direto
    \Illuminate\Support\Facades\DB::shouldReceive('transaction')->andReturnUsing(fn (callable $cb) => $cb())->byDefault();

    $this->service = new PlanoEntregaAvaliacaoService(
        $this->authValidator,
        $this->storeValidator,
        $this->cancelamentoValidator,
        $this->avaliacaoRepository,
        $this->planoEntregaRepository,
    );
});

afterEach(fn () => Mockery::close());

function avaliacaoDTO(): PlanoEntregaAvaliacaoStoreDTO
{
    return new PlanoEntregaAvaliacaoStoreDTO(
        planoEntregaId: 'pe-1',
        avaliadorId: 'chefe-sup',
        tipoAvaliacaoNotaId: 'nota-1',
        justificativa: 'Muito bom.',
    );
}

describe('PlanoEntregaAvaliacaoService::avaliar', function () {

    test('autoriza, valida, persiste a avaliacao, vincula ao plano e transiciona para AVALIADO', function () {
        $plano = Mockery::mock(PlanoEntrega::class)->makePartial();
        $plano->id = 'pe-1';

        $nota = Mockery::mock(TipoAvaliacaoNota::class)->makePartial();
        $nota->tipo_avaliacao_id = 'tipo-1';
        $nota->nota = 'Adequado';

        $avaliacao = Mockery::mock(Avaliacao::class)->makePartial();
        $avaliacao->id = 'aval-1';

        $this->authValidator->shouldReceive('autorizarAvaliacao')
            ->once()->with('pe-1', 'chefe-sup')->andReturn($plano);
        $this->storeValidator->shouldReceive('validar')->once()->with($plano);
        $this->storeValidator->shouldReceive('validarNota')->once()->andReturn($nota);

        $this->avaliacaoRepository->shouldReceive('create')
            ->once()
            ->with(Mockery::on(fn (array $p) => $p['plano_entrega_id'] === 'pe-1'
                && $p['tipo_avaliacao_nota_id'] === 'nota-1'
                && $p['avaliador_id'] === 'chefe-sup'
                && $p['nota'] === 'Adequado'
                && $p['tipo_avaliacao_id'] === 'tipo-1'))
            ->andReturn($avaliacao);

        $this->planoEntregaRepository->shouldReceive('update')
            ->once()->with('pe-1', ['avaliacao_id' => 'aval-1'])->andReturn($plano);

        // StatusTemplate::avaliado chama StatusService via container
        $statusService = Mockery::mock(\App\V2\StatusService::class);
        app()->instance(\App\V2\StatusService::class, $statusService);
        $statusService->shouldReceive('atualizaStatus')
            ->once()->with($plano, 'AVALIADO', Mockery::type('string'));

        $result = $this->service->avaliar(avaliacaoDTO());

        expect($result)->toBe($avaliacao);
    });

    test('propaga excecao de autorizacao e nao persiste', function () {
        $this->authValidator->shouldReceive('autorizarAvaliacao')
            ->once()->andThrow(new \App\Exceptions\ForbiddenException('nao pode'));

        $this->storeValidator->shouldNotReceive('validar');
        $this->avaliacaoRepository->shouldNotReceive('create');
        $this->planoEntregaRepository->shouldNotReceive('update');

        $this->service->avaliar(avaliacaoDTO());
    })->throws(\App\Exceptions\ForbiddenException::class);
});

function cancelamentoDTO(): PlanoEntregaAvaliacaoCancelamentoDTO
{
    return new PlanoEntregaAvaliacaoCancelamentoDTO(
        planoEntregaId: 'pe-1',
        usuarioId: 'master-1',
        justificativa: 'Avaliação equivocada.',
    );
}

describe('PlanoEntregaAvaliacaoService::cancelarAvaliacao', function () {

    test('RN68 - marca avaliacao como cancelada, desvincula do plano e volta para Aguardando Avaliacao', function () {
        $plano = Mockery::mock(PlanoEntrega::class)->makePartial();
        $plano->id = 'pe-1';
        $plano->avaliacao_id = 'aval-1';

        $this->cancelamentoValidator->shouldReceive('autorizar')->once()->with('pe-1')->andReturn($plano);
        $this->cancelamentoValidator->shouldReceive('validar')->once()->with($plano);

        // RN68.II-IV: preserva a avaliação como Cancelada com justificativa/usuário/data.
        $this->avaliacaoRepository->shouldReceive('update')
            ->once()
            ->with('aval-1', Mockery::on(fn (array $p) => $p['cancelada_por_id'] === 'master-1'
                && $p['justificativa_cancelamento'] === 'Avaliação equivocada.'
                && array_key_exists('cancelada_em', $p)))
            ->andReturn(Mockery::mock(Avaliacao::class));

        // RN68.I: desvincula a avaliação.
        $this->planoEntregaRepository->shouldReceive('update')
            ->once()->with('pe-1', ['avaliacao_id' => null])->andReturn($plano);

        $statusService = Mockery::mock(\App\V2\StatusService::class);
        app()->instance(\App\V2\StatusService::class, $statusService);
        $statusService->shouldReceive('atualizaStatus')
            ->once()->with($plano, 'CONCLUIDO', 'Avaliação equivocada.');

        $result = $this->service->cancelarAvaliacao(cancelamentoDTO());

        expect($result)->toBe($plano);
    });

    test('não tenta atualizar avaliação quando o plano não tem avaliacao_id vinculada', function () {
        $plano = Mockery::mock(PlanoEntrega::class)->makePartial();
        $plano->id = 'pe-1';
        $plano->avaliacao_id = null;

        $this->cancelamentoValidator->shouldReceive('autorizar')->once()->andReturn($plano);
        $this->cancelamentoValidator->shouldReceive('validar')->once();

        $this->avaliacaoRepository->shouldNotReceive('update');
        $this->planoEntregaRepository->shouldReceive('update')
            ->once()->with('pe-1', ['avaliacao_id' => null])->andReturn($plano);

        $statusService = Mockery::mock(\App\V2\StatusService::class);
        app()->instance(\App\V2\StatusService::class, $statusService);
        $statusService->shouldReceive('atualizaStatus')->once()->with($plano, 'CONCLUIDO', Mockery::type('string'));

        $this->service->cancelarAvaliacao(cancelamentoDTO());
    });

    test('RN63/RN65 - propaga exceção de autorização e não altera nada', function () {
        $this->cancelamentoValidator->shouldReceive('autorizar')
            ->once()->andThrow(new \App\Exceptions\ForbiddenException('apenas master'));

        $this->cancelamentoValidator->shouldNotReceive('validar');
        $this->avaliacaoRepository->shouldNotReceive('update');
        $this->planoEntregaRepository->shouldNotReceive('update');

        $this->service->cancelarAvaliacao(cancelamentoDTO());
    })->throws(\App\Exceptions\ForbiddenException::class);
});
