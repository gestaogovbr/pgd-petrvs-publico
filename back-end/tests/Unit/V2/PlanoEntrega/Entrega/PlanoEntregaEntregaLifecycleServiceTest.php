<?php

namespace Tests\Unit\V2\PlanoEntrega\Entrega;

use App\Enums\EntregaSituacao;
use App\Enums\PlanoEntregaStatus;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidateException;
use App\Models\PlanoEntrega;
use App\Models\PlanoEntregaEntrega;
use App\Models\PlanoEntregaEntregaProgresso;
use App\Repository\PlanoEntregaEntregaProgressoRepository;
use App\Repository\PlanoEntregaEntregaRepository;
use App\Repository\PlanoTrabalhoEntregaRepository;
use App\V2\PlanoEntrega\Entrega\PlanoEntregaEntregaLifecycleService;
use App\V2\PlanoEntrega\Entrega\PlanoEntregaEntregaSituacaoPolicy;
use App\V2\PlanoEntrega\Entrega\Validators\PlanoEntregaEntregaAuthorizationValidator;
use App\V2\StatusService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Mockery;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function () {
    $this->authValidator = Mockery::mock(PlanoEntregaEntregaAuthorizationValidator::class);
    $this->entregaRepo = Mockery::mock(PlanoEntregaEntregaRepository::class);
    $this->progressoRepo = Mockery::mock(PlanoEntregaEntregaProgressoRepository::class);
    $this->statusService = Mockery::mock(StatusService::class);
    $this->planoTrabalhoEntregaRepo = Mockery::mock(PlanoTrabalhoEntregaRepository::class);

    // O StatusTemplate resolve o StatusService via container (app()); injetamos o mock.
    app()->instance(StatusService::class, $this->statusService);

    $this->service = new PlanoEntregaEntregaLifecycleService(
        $this->authValidator,
        $this->entregaRepo,
        $this->progressoRepo,
        new PlanoEntregaEntregaSituacaoPolicy(),
        $this->planoTrabalhoEntregaRepo,
    );

    Auth::shouldReceive('id')->andReturn('usuario-1')->byDefault();
    DB::shouldReceive('transaction')->andReturnUsing(fn (callable $cb) => $cb())->byDefault();

    // RN10: a autorização de ciclo de vida é testada no AuthorizationValidatorTest;
    // aqui liberamos por padrão para focar nos guards de situação/status.
    $this->authValidator->shouldReceive('autorizarCicloVida')->byDefault();
});

afterEach(function () {
    Mockery::close();
});

function planoAtivo(): PlanoEntrega
{
    $plano = Mockery::mock(PlanoEntrega::class)->makePartial();
    $plano->status = PlanoEntregaStatus::ATIVO->value;

    return $plano;
}

function entregaComSituacao(EntregaSituacao $situacao): PlanoEntregaEntrega
{
    $entrega = Mockery::mock(PlanoEntregaEntrega::class)->makePartial();
    $entrega->id = 'entrega-1';
    $entrega->situacao = $situacao;

    return $entrega;
}

describe('PlanoEntregaEntregaLifecycleService::iniciar', function () {

    test('RN43-45 - inicia entrega Incluída com plano Em execução', function () {
        $entrega = entregaComSituacao(EntregaSituacao::INCLUIDA);
        $this->authValidator->shouldReceive('validar')->once()->with('plano-1', 'usuario-1')->andReturn(planoAtivo());
        $this->entregaRepo->shouldReceive('findByIdAndPlano')->once()->andReturn($entrega);
        $this->statusService->shouldReceive('atualizaStatus')->once()
            ->with($entrega, 'EM_ANDAMENTO', 'Entrega iniciada.');

        $this->service->iniciar('plano-1', 'entrega-1');

        expect($entrega->iniciada_em)->not->toBeNull();
    });

    test('RN44 - rejeita quando o plano não está Em execução', function () {
        $plano = Mockery::mock(PlanoEntrega::class)->makePartial();
        $plano->status = PlanoEntregaStatus::INCLUIDO->value;
        $this->authValidator->shouldReceive('validar')->once()->andReturn($plano);
        $this->statusService->shouldNotReceive('atualizaStatus');

        expect(fn () => $this->service->iniciar('plano-1', 'entrega-1'))
            ->toThrow(ValidateException::class, 'A ação só é permitida quando o Plano de Entregas estiver Em execução.');
    });

    test('rejeita iniciar quando a entrega não está Incluída', function () {
        $this->authValidator->shouldReceive('validar')->once()->andReturn(planoAtivo());
        $this->entregaRepo->shouldReceive('findByIdAndPlano')->once()->andReturn(entregaComSituacao(EntregaSituacao::EM_ANDAMENTO));
        $this->statusService->shouldNotReceive('atualizaStatus');

        expect(fn () => $this->service->iniciar('plano-1', 'entrega-1'))
            ->toThrow(ValidateException::class);
    });

    test('lança NotFound quando a entrega não existe', function () {
        $this->authValidator->shouldReceive('validar')->once()->andReturn(planoAtivo());
        $this->entregaRepo->shouldReceive('findByIdAndPlano')->once()->andReturn(null);

        expect(fn () => $this->service->iniciar('plano-1', 'entrega-x'))
            ->toThrow(NotFoundException::class, 'Entrega não encontrada.');
    });
});

describe('PlanoEntregaEntregaLifecycleService::pausar', function () {

    test('RN47-50 - pausa entrega Em andamento com justificativa', function () {
        $entrega = entregaComSituacao(EntregaSituacao::EM_ANDAMENTO);
        $this->authValidator->shouldReceive('validar')->once()->andReturn(planoAtivo());
        $this->entregaRepo->shouldReceive('findByIdAndPlano')->once()->andReturn($entrega);
        $this->statusService->shouldReceive('atualizaStatus')->once()
            ->with($entrega, 'PAUSADA', 'Aguardando insumo');

        $this->service->pausar('plano-1', 'entrega-1', 'Aguardando insumo');
    });

    test('rejeita pausar quando não está Em andamento', function () {
        $this->authValidator->shouldReceive('validar')->once()->andReturn(planoAtivo());
        $this->entregaRepo->shouldReceive('findByIdAndPlano')->once()->andReturn(entregaComSituacao(EntregaSituacao::INCLUIDA));
        $this->statusService->shouldNotReceive('atualizaStatus');

        expect(fn () => $this->service->pausar('plano-1', 'entrega-1', 'x'))
            ->toThrow(ValidateException::class);
    });
});

describe('PlanoEntregaEntregaLifecycleService::continuar', function () {

    test('RN51-52 - continua entrega Pausada', function () {
        $entrega = entregaComSituacao(EntregaSituacao::PAUSADA);
        $this->authValidator->shouldReceive('validar')->once()->andReturn(planoAtivo());
        $this->entregaRepo->shouldReceive('findByIdAndPlano')->once()->andReturn($entrega);
        $this->statusService->shouldReceive('atualizaStatus')->once()
            ->with($entrega, 'EM_ANDAMENTO', 'Entrega retomada.');

        $this->service->continuar('plano-1', 'entrega-1');
    });
});

describe('PlanoEntregaEntregaLifecycleService::finalizar', function () {

    test('RN54-58 - finaliza quando Em andamento e há registro de execução', function () {
        $entrega = entregaComSituacao(EntregaSituacao::EM_ANDAMENTO);
        $this->authValidator->shouldReceive('validar')->once()->andReturn(planoAtivo());
        $this->entregaRepo->shouldReceive('findByIdAndPlano')->once()->andReturn($entrega);
        $this->progressoRepo->shouldReceive('findLatestByEntregaId')->once()->andReturn(Mockery::mock(PlanoEntregaEntregaProgresso::class));
        $this->statusService->shouldReceive('atualizaStatus')->once()
            ->with($entrega, 'FINALIZADA', 'Entrega finalizada.');

        $this->service->finalizar('plano-1', 'entrega-1');

        $anterior = $entrega->situacao_anterior_finalizacao;
        expect($anterior instanceof EntregaSituacao ? $anterior->value : $anterior)->toBe('EM_ANDAMENTO')
            ->and($entrega->finalizada_em)->not->toBeNull();
    });

    test('RN55 - rejeita finalizar sem registro de execução', function () {
        $this->authValidator->shouldReceive('validar')->once()->andReturn(planoAtivo());
        $this->entregaRepo->shouldReceive('findByIdAndPlano')->once()->andReturn(entregaComSituacao(EntregaSituacao::EM_ANDAMENTO));
        $this->progressoRepo->shouldReceive('findLatestByEntregaId')->once()->andReturn(null);
        $this->statusService->shouldNotReceive('atualizaStatus');

        expect(fn () => $this->service->finalizar('plano-1', 'entrega-1'))
            ->toThrow(ValidateException::class, 'A Entrega só pode ser finalizada quando possuir ao menos um registro de execução.');
    });
});

describe('PlanoEntregaEntregaLifecycleService::cancelarFinalizacao', function () {

    test('RN60-64 - retorna à situação anterior (Pausada)', function () {
        $entrega = entregaComSituacao(EntregaSituacao::FINALIZADA);
        $entrega->situacao_anterior_finalizacao = EntregaSituacao::PAUSADA;

        $this->authValidator->shouldReceive('validar')->once()->andReturn(planoAtivo());
        $this->entregaRepo->shouldReceive('findByIdAndPlano')->once()->andReturn($entrega);
        $this->statusService->shouldReceive('atualizaStatus')->once()
            ->with($entrega, 'PAUSADA', 'Finalização cancelada.');

        $this->service->cancelarFinalizacao('plano-1', 'entrega-1');

        expect($entrega->situacao_anterior_finalizacao)->toBeNull()
            ->and($entrega->finalizada_em)->toBeNull();
    });

    test('RN64 - retorna a Em andamento quando não havia situação anterior Pausada', function () {
        $entrega = entregaComSituacao(EntregaSituacao::FINALIZADA);
        $entrega->situacao_anterior_finalizacao = EntregaSituacao::EM_ANDAMENTO;

        $this->authValidator->shouldReceive('validar')->once()->andReturn($entrega === null ? planoAtivo() : planoAtivo());
        $this->entregaRepo->shouldReceive('findByIdAndPlano')->once()->andReturn($entrega);
        $this->statusService->shouldReceive('atualizaStatus')->once()
            ->with($entrega, 'EM_ANDAMENTO', 'Finalização cancelada.');

        $this->service->cancelarFinalizacao('plano-1', 'entrega-1');
    });

    test('rejeita cancelar finalização quando não está Finalizada', function () {
        $this->authValidator->shouldReceive('validar')->once()->andReturn(planoAtivo());
        $this->entregaRepo->shouldReceive('findByIdAndPlano')->once()->andReturn(entregaComSituacao(EntregaSituacao::EM_ANDAMENTO));
        $this->statusService->shouldNotReceive('atualizaStatus');

        expect(fn () => $this->service->cancelarFinalizacao('plano-1', 'entrega-1'))
            ->toThrow(ValidateException::class);
    });
});

describe('PlanoEntregaEntregaLifecycleService::excluir', function () {

    test('RN66-72 - exclui entrega Incluída sem verificar contribuição em PT', function () {
        $entrega = entregaComSituacao(EntregaSituacao::INCLUIDA);
        $this->authValidator->shouldReceive('validar')->once()->with('plano-1', 'usuario-1')->andReturn(planoAtivo());
        $this->entregaRepo->shouldReceive('findByIdAndPlano')->once()->with('entrega-1', 'plano-1')->andReturn($entrega);
        // Incluída não exige checagem de contribuição.
        $this->planoTrabalhoEntregaRepo->shouldNotReceive('possuiContribuicaoEmPlanoNaoCancelado');
        $this->entregaRepo->shouldReceive('deleteComDependencias')->once()->with($entrega);

        $this->service->excluir('plano-1', 'entrega-1');
    });

    test('exclui entrega Em andamento sem contribuição em PT não-cancelado', function () {
        $entrega = entregaComSituacao(EntregaSituacao::EM_ANDAMENTO);
        $this->authValidator->shouldReceive('validar')->once()->andReturn(planoAtivo());
        $this->entregaRepo->shouldReceive('findByIdAndPlano')->once()->andReturn($entrega);
        $this->planoTrabalhoEntregaRepo->shouldReceive('possuiContribuicaoEmPlanoNaoCancelado')->once()
            ->with('entrega-1')->andReturn(false);
        $this->entregaRepo->shouldReceive('deleteComDependencias')->once()->with($entrega);

        $this->service->excluir('plano-1', 'entrega-1');
    });

    test('exclui entrega Pausada sem contribuição em PT não-cancelado', function () {
        $entrega = entregaComSituacao(EntregaSituacao::PAUSADA);
        $this->authValidator->shouldReceive('validar')->once()->andReturn(planoAtivo());
        $this->entregaRepo->shouldReceive('findByIdAndPlano')->once()->andReturn($entrega);
        $this->planoTrabalhoEntregaRepo->shouldReceive('possuiContribuicaoEmPlanoNaoCancelado')->once()
            ->with('entrega-1')->andReturn(false);
        $this->entregaRepo->shouldReceive('deleteComDependencias')->once()->with($entrega);

        $this->service->excluir('plano-1', 'entrega-1');
    });

    test('RN67 - rejeita excluir quando a entrega está Finalizada', function () {
        $this->authValidator->shouldReceive('validar')->once()->andReturn(planoAtivo());
        $this->entregaRepo->shouldReceive('findByIdAndPlano')->once()->andReturn(entregaComSituacao(EntregaSituacao::FINALIZADA));
        $this->planoTrabalhoEntregaRepo->shouldNotReceive('possuiContribuicaoEmPlanoNaoCancelado');
        $this->entregaRepo->shouldNotReceive('deleteComDependencias');

        expect(fn () => $this->service->excluir('plano-1', 'entrega-1'))
            ->toThrow(ValidateException::class, 'A Entrega só pode ser excluída quando estiver na situação Incluída, Em andamento ou Pausada.');
    });

    test('RN68/RN69 - rejeita excluir Em andamento quando há contribuição em PT não-cancelado', function () {
        $entrega = entregaComSituacao(EntregaSituacao::EM_ANDAMENTO);
        $this->authValidator->shouldReceive('validar')->once()->andReturn(planoAtivo());
        $this->entregaRepo->shouldReceive('findByIdAndPlano')->once()->andReturn($entrega);
        $this->planoTrabalhoEntregaRepo->shouldReceive('possuiContribuicaoEmPlanoNaoCancelado')->once()
            ->with('entrega-1')->andReturn(true);
        $this->entregaRepo->shouldNotReceive('deleteComDependencias');

        expect(fn () => $this->service->excluir('plano-1', 'entrega-1'))
            ->toThrow(ValidateException::class, 'A Entrega não pode ser excluída porque possui contribuições registradas em Planos de Trabalho.');
    });

    test('RN68/RN69 - rejeita excluir Pausada quando há contribuição em PT não-cancelado', function () {
        $entrega = entregaComSituacao(EntregaSituacao::PAUSADA);
        $this->authValidator->shouldReceive('validar')->once()->andReturn(planoAtivo());
        $this->entregaRepo->shouldReceive('findByIdAndPlano')->once()->andReturn($entrega);
        $this->planoTrabalhoEntregaRepo->shouldReceive('possuiContribuicaoEmPlanoNaoCancelado')->once()
            ->with('entrega-1')->andReturn(true);
        $this->entregaRepo->shouldNotReceive('deleteComDependencias');

        expect(fn () => $this->service->excluir('plano-1', 'entrega-1'))
            ->toThrow(ValidateException::class, 'A Entrega não pode ser excluída porque possui contribuições registradas em Planos de Trabalho.');
    });

    test('RN69 - permite excluir Em andamento quando as contribuições estão apenas em PT cancelado', function () {
        $entrega = entregaComSituacao(EntregaSituacao::EM_ANDAMENTO);
        $this->authValidator->shouldReceive('validar')->once()->andReturn(planoAtivo());
        $this->entregaRepo->shouldReceive('findByIdAndPlano')->once()->andReturn($entrega);
        // Só há contribuições em PT cancelado -> a checagem de "não-cancelado" retorna false.
        $this->planoTrabalhoEntregaRepo->shouldReceive('possuiContribuicaoEmPlanoNaoCancelado')->once()
            ->with('entrega-1')->andReturn(false);
        $this->entregaRepo->shouldReceive('deleteComDependencias')->once()->with($entrega);

        $this->service->excluir('plano-1', 'entrega-1');
    });

    test('lança NotFound quando a entrega não existe', function () {
        $this->authValidator->shouldReceive('validar')->once()->andReturn(planoAtivo());
        $this->entregaRepo->shouldReceive('findByIdAndPlano')->once()->andReturn(null);
        $this->planoTrabalhoEntregaRepo->shouldNotReceive('possuiContribuicaoEmPlanoNaoCancelado');

        expect(fn () => $this->service->excluir('plano-1', 'entrega-x'))
            ->toThrow(NotFoundException::class, 'Entrega não encontrada.');
    });
});
