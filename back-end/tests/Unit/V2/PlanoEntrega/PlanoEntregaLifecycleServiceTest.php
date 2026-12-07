<?php

use App\Enums\PlanoEntregaStatus;
use App\Exceptions\DomainValidationException;
use App\Exceptions\ValidateException;
use App\Models\PlanoEntrega;
use App\Repository\PlanoEntregaRepository;
use App\Repository\UnidadeRepository;
use App\V2\PlanoEntrega\Ciencia\PlanoEntregaCienciaRegistrar;
use App\V2\PlanoEntrega\PlanoEntregaLifecycleService;
use App\V2\PlanoEntrega\PlanoEntregaStatusPolicy;
use App\V2\PlanoEntrega\Validators\PlanoEntregaLifecycleAuthorizationValidator;
use App\V2\StatusService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function () {
    $this->planoRepo = Mockery::mock(PlanoEntregaRepository::class);
    $this->unidadeRepo = Mockery::mock(UnidadeRepository::class);
    $this->authValidator = Mockery::mock(PlanoEntregaLifecycleAuthorizationValidator::class);
    $this->statusService = Mockery::mock(StatusService::class);
    $this->updateValidator = Mockery::mock(\App\V2\PlanoEntrega\Validators\PlanoEntregaUpdateValidator::class);
    $this->cienciaRegistrar = Mockery::mock(PlanoEntregaCienciaRegistrar::class);

    // O StatusTemplate resolve o StatusService via container (app()); injetamos o mock.
    app()->instance(StatusService::class, $this->statusService);

    $this->service = new PlanoEntregaLifecycleService(
        $this->planoRepo,
        $this->authValidator,
        new PlanoEntregaStatusPolicy(),
        $this->updateValidator,
        $this->cienciaRegistrar,
        new \App\V2\PlanoEntrega\PlanoEntregaHomologacaoPolicy($this->unidadeRepo),
    );

    Auth::shouldReceive('id')->andReturn('usuario-1')->byDefault();
    DB::shouldReceive('transaction')->andReturnUsing(fn (callable $cb) => $cb())->byDefault();
});

afterEach(function () {
    Mockery::close();
});

function planoComStatus(string $status, string $unidadeId = 'unidade-1'): PlanoEntrega
{
    $plano = Mockery::mock(PlanoEntrega::class)->makePartial();
    $plano->id = 'pe-1';
    $plano->status = $status;
    $plano->unidade_id = $unidadeId;
    $plano->data_arquivamento = null;

    return $plano;
}

describe('enviarHomologacao', function () {

    test('envia para HOMOLOGANDO quando não é imediatamente subordinada à unidade máxima', function () {
        $plano = planoComStatus(PlanoEntregaStatus::INCLUIDO->value);
        $this->authValidator->shouldReceive('autorizarGestao')->once()->andReturn($plano);
        $this->planoRepo->shouldReceive('findAllEntregasByPlanoId')->once()->with('pe-1')
            ->andReturn(new \Illuminate\Database\Eloquent\Collection([new \App\Models\PlanoEntregaEntrega()]));
        $this->updateValidator->shouldReceive('validarEntregasParaHomologacao')->once()->with('pe-1');
        $this->unidadeRepo->shouldReceive('linhaAscendente')->once()->with('unidade-1')
            ->andReturn(['raiz', 'intermediaria', 'unidade-1']);

        $this->statusService->shouldReceive('atualizaStatus')
            ->once()->with($plano, PlanoEntregaStatus::HOMOLOGANDO->value, Mockery::type('string'));

        $this->service->enviarHomologacao('pe-1');
    });

    test('dispensa homologação (vai direto para ATIVO) quando imediatamente subordinada à unidade máxima', function () {
        $plano = planoComStatus(PlanoEntregaStatus::INCLUIDO->value);
        $this->authValidator->shouldReceive('autorizarGestao')->once()->andReturn($plano);
        $this->planoRepo->shouldReceive('findAllEntregasByPlanoId')->once()->with('pe-1')
            ->andReturn(new \Illuminate\Database\Eloquent\Collection([new \App\Models\PlanoEntregaEntrega()]));
        $this->updateValidator->shouldReceive('validarEntregasParaHomologacao')->once()->with('pe-1');
        $this->unidadeRepo->shouldReceive('linhaAscendente')->once()->with('unidade-1')
            ->andReturn(['unidade-maxima', 'unidade-1']);

        $this->statusService->shouldReceive('atualizaStatus')
            ->once()->with($plano, PlanoEntregaStatus::ATIVO->value, Mockery::type('string'));

        $this->service->enviarHomologacao('pe-1');
    });

    test('rejeita quando alguma entrega não possui os dados obrigatórios do cadastro', function () {
        $plano = planoComStatus(PlanoEntregaStatus::INCLUIDO->value);
        $this->authValidator->shouldReceive('autorizarGestao')->once()->andReturn($plano);
        $this->planoRepo->shouldReceive('findAllEntregasByPlanoId')->once()->with('pe-1')
            ->andReturn(new \Illuminate\Database\Eloquent\Collection([new \App\Models\PlanoEntregaEntrega()]));
        $this->updateValidator->shouldReceive('validarEntregasParaHomologacao')->once()->with('pe-1')
            ->andThrow(new DomainValidationException('Existem Entregas incompletas.', ['entrega-1' => ['O destinatário é obrigatório.']]));
        $this->statusService->shouldNotReceive('atualizaStatus');

        expect(fn () => $this->service->enviarHomologacao('pe-1'))->toThrow(DomainValidationException::class);
    });

    test('rejeita quando não está em Rascunho', function () {
        $plano = planoComStatus(PlanoEntregaStatus::ATIVO->value);
        $this->authValidator->shouldReceive('autorizarGestao')->once()->andReturn($plano);
        $this->statusService->shouldNotReceive('atualizaStatus');

        expect(fn () => $this->service->enviarHomologacao('pe-1'))->toThrow(ValidateException::class);
    });

    test('rejeita quando não há entregas', function () {
        $plano = planoComStatus(PlanoEntregaStatus::INCLUIDO->value);
        $this->authValidator->shouldReceive('autorizarGestao')->once()->andReturn($plano);
        $this->planoRepo->shouldReceive('findAllEntregasByPlanoId')->once()->with('pe-1')->andReturn(new \Illuminate\Database\Eloquent\Collection());
        $this->statusService->shouldNotReceive('atualizaStatus');

        expect(fn () => $this->service->enviarHomologacao('pe-1'))->toThrow(ValidateException::class);
    });
});

describe('cancelarHomologacao', function () {

    test('retorna para Rascunho quando Aguardando Homologação', function () {
        $plano = planoComStatus(PlanoEntregaStatus::HOMOLOGANDO->value);
        $this->authValidator->shouldReceive('autorizarGestao')->once()->andReturn($plano);
        $this->statusService->shouldReceive('atualizaStatus')
            ->once()->with($plano, PlanoEntregaStatus::INCLUIDO->value, Mockery::type('string'));

        $this->service->cancelarHomologacao('pe-1');
    });

    test('rejeita quando não está Aguardando Homologação', function () {
        $plano = planoComStatus(PlanoEntregaStatus::INCLUIDO->value);
        $this->authValidator->shouldReceive('autorizarGestao')->once()->andReturn($plano);
        $this->statusService->shouldNotReceive('atualizaStatus');

        expect(fn () => $this->service->cancelarHomologacao('pe-1'))->toThrow(ValidateException::class);
    });
});

describe('homologar', function () {

    test('passa para Em Execução quando Aguardando Homologação', function () {
        $plano = planoComStatus(PlanoEntregaStatus::HOMOLOGANDO->value);
        $this->authValidator->shouldReceive('autorizarHomologacao')->once()->andReturn($plano);
        $this->statusService->shouldReceive('atualizaStatus')
            ->once()->with($plano, PlanoEntregaStatus::ATIVO->value, Mockery::type('string'));

        $this->service->homologar('pe-1');
    });

    test('rejeita quando não está Aguardando Homologação', function () {
        $plano = planoComStatus(PlanoEntregaStatus::INCLUIDO->value);
        $this->authValidator->shouldReceive('autorizarHomologacao')->once()->andReturn($plano);
        $this->statusService->shouldNotReceive('atualizaStatus');

        expect(fn () => $this->service->homologar('pe-1'))->toThrow(ValidateException::class);
    });
});

describe('excluir', function () {

    test('exclui quando em Rascunho', function () {
        $plano = planoComStatus(PlanoEntregaStatus::INCLUIDO->value);
        $this->authValidator->shouldReceive('autorizarGestao')->once()->andReturn($plano);
        $this->planoRepo->shouldReceive('delete')->once()->with('pe-1')->andReturn(true);

        $this->service->excluir('pe-1');
    });

    test('rejeita exclusão quando não está em Rascunho', function () {
        $plano = planoComStatus(PlanoEntregaStatus::ATIVO->value);
        $this->authValidator->shouldReceive('autorizarGestao')->once()->andReturn($plano);
        $this->planoRepo->shouldNotReceive('delete');

        expect(fn () => $this->service->excluir('pe-1'))->toThrow(ValidateException::class);
    });
});

describe('arquivar / desarquivar', function () {

    test('arquiva quando Avaliado e não arquivado', function () {
        $plano = planoComStatus(PlanoEntregaStatus::AVALIADO->value);
        $this->authValidator->shouldReceive('autorizarGestao')->once()->andReturn($plano);
        $this->planoRepo->shouldReceive('update')->once()
            ->with('pe-1', Mockery::on(fn ($a) => array_key_exists('data_arquivamento', $a) && $a['data_arquivamento'] !== null))
            ->andReturn($plano);

        expect($this->service->arquivar('pe-1'))->toBe($plano);
    });

    test('rejeita arquivar quando não está Avaliado', function () {
        $plano = planoComStatus(PlanoEntregaStatus::ATIVO->value);
        $this->authValidator->shouldReceive('autorizarGestao')->once()->andReturn($plano);
        $this->planoRepo->shouldNotReceive('update');

        expect(fn () => $this->service->arquivar('pe-1'))->toThrow(ValidateException::class);
    });

    test('desarquiva quando arquivado', function () {
        $plano = planoComStatus(PlanoEntregaStatus::AVALIADO->value);
        $plano->data_arquivamento = now();
        $this->authValidator->shouldReceive('autorizarGestao')->once()->andReturn($plano);
        $this->planoRepo->shouldReceive('update')->once()
            ->with('pe-1', ['data_arquivamento' => null])->andReturn($plano);

        expect($this->service->desarquivar('pe-1'))->toBe($plano);
    });

    test('rejeita desarquivar quando não está arquivado', function () {
        $plano = planoComStatus(PlanoEntregaStatus::AVALIADO->value);
        $this->authValidator->shouldReceive('autorizarGestao')->once()->andReturn($plano);
        $this->planoRepo->shouldNotReceive('update');

        expect(fn () => $this->service->desarquivar('pe-1'))->toThrow(ValidateException::class);
    });
});

describe('editar', function () {

    test('em Rascunho: atualiza sem gerar pendência de ciência (RN27)', function () {
        $plano = planoComStatus(PlanoEntregaStatus::INCLUIDO->value);
        $dto = \App\V2\PlanoEntrega\DTOs\PlanoEntregaUpdateDTO::fromArray([
            'nome' => 'Plano Editado',
            'unidade_id' => 'unidade-1',
            'programa_id' => 'programa-1',
            'data_inicio' => '2026-01-01',
            'data_fim' => '2026-06-30',
        ], 'pe-1');

        $this->authValidator->shouldReceive('autorizarGestao')->once()->andReturn($plano);
        $this->updateValidator->shouldReceive('validar')->once()->with($dto, $plano);
        $this->planoRepo->shouldReceive('update')->once()->with('pe-1', Mockery::type('array'))->andReturn($plano);
        $this->statusService->shouldNotReceive('atualizaStatus');
        $this->cienciaRegistrar->shouldNotReceive('registrarEdicaoPlano');

        expect($this->service->editar($dto))->toBe($plano);
    });

    test('Em Execução: atualiza e registra ciência da edição (RN29)', function () {
        $plano = planoComStatus(PlanoEntregaStatus::ATIVO->value);
        $dto = \App\V2\PlanoEntrega\DTOs\PlanoEntregaUpdateDTO::fromArray([
            'nome' => 'Plano Editado',
            'unidade_id' => 'unidade-1',
            'programa_id' => 'programa-1',
            'data_inicio' => '2026-01-01',
            'data_fim' => '2026-06-30',
        ], 'pe-1');

        $atualizado = planoComStatus(PlanoEntregaStatus::ATIVO->value);

        $this->authValidator->shouldReceive('autorizarGestao')->once()->andReturn($plano);
        $this->updateValidator->shouldReceive('validar')->once()->with($dto, $plano);
        $this->planoRepo->shouldReceive('update')->once()->with('pe-1', Mockery::type('array'))->andReturn($atualizado);

        // Em Execução → delega a criação da ciência ao registrar.
        $this->cienciaRegistrar->shouldReceive('registrarEdicaoPlano')->once()->with($atualizado);

        expect($this->service->editar($dto))->toBe($atualizado);
    });

    test('propaga exceção de validação e não atualiza', function () {
        $plano = planoComStatus(PlanoEntregaStatus::AVALIADO->value);
        $dto = \App\V2\PlanoEntrega\DTOs\PlanoEntregaUpdateDTO::fromArray([
            'nome' => 'X',
            'unidade_id' => 'unidade-1',
            'programa_id' => 'programa-1',
            'data_inicio' => '2026-01-01',
            'data_fim' => '2026-06-30',
        ], 'pe-1');

        $this->authValidator->shouldReceive('autorizarGestao')->once()->andReturn($plano);
        $this->updateValidator->shouldReceive('validar')->once()
            ->andThrow(new ValidateException('A edição só é permitida para planos em Rascunho ou Em Execução.'));
        $this->planoRepo->shouldNotReceive('update');
        $this->cienciaRegistrar->shouldNotReceive('registrarEdicaoPlano');

        expect(fn () => $this->service->editar($dto))->toThrow(ValidateException::class);
    });
});

describe('enviarAvaliacao / cancelarEnvioAvaliacao', function () {

    test('envia para avaliação (CONCLUIDO) quando Em Execução, com entregas e todas Finalizadas', function () {
        $plano = planoComStatus(PlanoEntregaStatus::ATIVO->value);
        $this->authValidator->shouldReceive('autorizarGestao')->once()->andReturn($plano);
        $this->planoRepo->shouldReceive('findAllEntregasByPlanoId')->once()->with('pe-1')
            ->andReturn(new \Illuminate\Database\Eloquent\Collection([new \App\Models\PlanoEntregaEntrega()]));
        $this->planoRepo->shouldReceive('existeEntregaNaoFinalizada')->once()->with('pe-1')->andReturn(false);
        $this->statusService->shouldReceive('atualizaStatus')
            ->once()->with($plano, PlanoEntregaStatus::CONCLUIDO->value, Mockery::type('string'));

        $this->service->enviarAvaliacao('pe-1');
    });

    test('rejeita envio para avaliação quando não está Em Execução', function () {
        $plano = planoComStatus(PlanoEntregaStatus::INCLUIDO->value);
        $this->authValidator->shouldReceive('autorizarGestao')->once()->andReturn($plano);
        $this->planoRepo->shouldNotReceive('existeEntregaNaoFinalizada');
        $this->statusService->shouldNotReceive('atualizaStatus');

        expect(fn () => $this->service->enviarAvaliacao('pe-1'))->toThrow(ValidateException::class);
    });

    test('#2461 RN49 - rejeita envio para avaliação quando não há entregas', function () {
        $plano = planoComStatus(PlanoEntregaStatus::ATIVO->value);
        $this->authValidator->shouldReceive('autorizarGestao')->once()->andReturn($plano);
        $this->planoRepo->shouldReceive('findAllEntregasByPlanoId')->once()->with('pe-1')
            ->andReturn(new \Illuminate\Database\Eloquent\Collection());
        $this->planoRepo->shouldNotReceive('existeEntregaNaoFinalizada');
        $this->statusService->shouldNotReceive('atualizaStatus');

        expect(fn () => $this->service->enviarAvaliacao('pe-1'))->toThrow(ValidateException::class);
    });

    test('#2461 RN49 - rejeita envio para avaliação quando há entrega não Finalizada', function () {
        $plano = planoComStatus(PlanoEntregaStatus::ATIVO->value);
        $this->authValidator->shouldReceive('autorizarGestao')->once()->andReturn($plano);
        $this->planoRepo->shouldReceive('findAllEntregasByPlanoId')->once()->with('pe-1')
            ->andReturn(new \Illuminate\Database\Eloquent\Collection([new \App\Models\PlanoEntregaEntrega()]));
        $this->planoRepo->shouldReceive('existeEntregaNaoFinalizada')->once()->with('pe-1')->andReturn(true);
        $this->statusService->shouldNotReceive('atualizaStatus');

        expect(fn () => $this->service->enviarAvaliacao('pe-1'))->toThrow(ValidateException::class);
    });

    test('cancela envio para avaliação (volta para ATIVO) quando Aguardando Avaliação', function () {
        $plano = planoComStatus(PlanoEntregaStatus::CONCLUIDO->value);
        $this->authValidator->shouldReceive('autorizarGestao')->once()->andReturn($plano);
        $this->statusService->shouldReceive('atualizaStatus')
            ->once()->with($plano, PlanoEntregaStatus::ATIVO->value, Mockery::type('string'));

        $this->service->cancelarEnvioAvaliacao('pe-1');
    });

    test('rejeita cancelar envio para avaliação quando não está Aguardando Avaliação', function () {
        $plano = planoComStatus(PlanoEntregaStatus::ATIVO->value);
        $this->authValidator->shouldReceive('autorizarGestao')->once()->andReturn($plano);
        $this->statusService->shouldNotReceive('atualizaStatus');

        expect(fn () => $this->service->cancelarEnvioAvaliacao('pe-1'))->toThrow(ValidateException::class);
    });
});
