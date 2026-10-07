<?php

use App\Models\Avaliacao;
use App\Models\PlanoEntrega;
use App\Models\TipoAvaliacaoNota;
use App\Repository\AvaliacaoRepository;
use App\Repository\PlanoEntregaRepository;
use App\V2\PlanoEntrega\Avaliacao\DTOs\PlanoEntregaAvaliacaoStoreDTO;
use App\V2\PlanoEntrega\Avaliacao\PlanoEntregaAvaliacaoService;
use App\V2\PlanoEntrega\Avaliacao\Validators\PlanoEntregaAvaliacaoStoreValidator;
use App\V2\PlanoEntrega\Validators\PlanoEntregaLifecycleAuthorizationValidator;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function () {
    $this->authValidator = Mockery::mock(PlanoEntregaLifecycleAuthorizationValidator::class);
    $this->storeValidator = Mockery::mock(PlanoEntregaAvaliacaoStoreValidator::class);
    $this->avaliacaoRepository = Mockery::mock(AvaliacaoRepository::class);
    $this->planoEntregaRepository = Mockery::mock(PlanoEntregaRepository::class);

    // DB::transaction executa o callback direto
    \Illuminate\Support\Facades\DB::shouldReceive('transaction')->andReturnUsing(fn (callable $cb) => $cb())->byDefault();

    $this->service = new PlanoEntregaAvaliacaoService(
        $this->authValidator,
        $this->storeValidator,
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
