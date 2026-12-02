<?php

namespace Tests\Unit\V2\PlanoEntrega\Entrega\Vinculo;

use App\Exceptions\ForbiddenException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidateException;
use App\Models\PlanoEntregaEntrega;
use App\Repository\CadeiaValor\Contracts\CadeiaValorReadRepositoryContract;
use App\Repository\Planejamento\Contracts\PlanejamentoReadRepositoryContract;
use App\Repository\PlanejamentoObjetivo\Contracts\PlanejamentoObjetivoReadRepositoryContract;
use App\Repository\PlanoEntregaEntregaRepository;
use App\Repository\PlanoEntregaEntregaVinculoRepository;
use App\Repository\PlanoEntregaRepository;
use App\Repository\UnidadeRepository;
use App\V2\PlanoEntrega\Entrega\Validators\PlanoEntregaEntregaAuthorizationValidator;
use App\V2\PlanoEntrega\Entrega\Vinculo\DTOs\SincronizarVinculosDTO;
use App\V2\PlanoEntrega\Entrega\Vinculo\DTOs\VinculoNavegacaoQueryDTO;
use App\V2\PlanoEntrega\Entrega\Vinculo\TipoVinculo;
use App\V2\PlanoEntrega\Entrega\Vinculo\VinculoService;
use App\V2\PlanoEntrega\Validators\PlanoEntregaAuthorizationValidator;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Mockery;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function () {
    $this->vinculoRepo = Mockery::mock(PlanoEntregaEntregaVinculoRepository::class);
    $this->entregaRepo = Mockery::mock(PlanoEntregaEntregaRepository::class);
    $this->unidadeRepo = Mockery::mock(UnidadeRepository::class);
    $this->planejamentoRepo = Mockery::mock(PlanejamentoReadRepositoryContract::class);
    $this->objetivoRepo = Mockery::mock(PlanejamentoObjetivoReadRepositoryContract::class);
    $this->cadeiaValorRepo = Mockery::mock(CadeiaValorReadRepositoryContract::class);
    $this->planoEntregaRepo = Mockery::mock(PlanoEntregaRepository::class);
    $this->leituraAuth = Mockery::mock(PlanoEntregaAuthorizationValidator::class);
    $this->gestaoAuth = Mockery::mock(PlanoEntregaEntregaAuthorizationValidator::class);

    $this->service = new VinculoService(
        $this->vinculoRepo,
        $this->entregaRepo,
        $this->unidadeRepo,
        $this->planejamentoRepo,
        $this->objetivoRepo,
        $this->cadeiaValorRepo,
        $this->planoEntregaRepo,
        $this->leituraAuth,
        $this->gestaoAuth,
    );

    Auth::shouldReceive('id')->andReturn('user-1')->byDefault();
    DB::shouldReceive('transaction')->andReturnUsing(fn (callable $cb) => $cb())->byDefault();
});

afterEach(fn () => Mockery::close());

function vinculoEntrega(string $id = 'entrega-1', string $unidadeDemandanteId = 'unidade-filho'): PlanoEntregaEntrega
{
    /** @var PlanoEntregaEntrega $e */
    $e = Mockery::mock(PlanoEntregaEntrega::class)->makePartial();
    $e->id = $id;
    $e->unidade_id = $unidadeDemandanteId;
    $e->data_inicio = '2026-01-01 00:00:00';
    $e->data_fim = '2026-03-31 00:00:00';

    // A navegação de unidades sup./sub. parte da unidade do Plano de Entregas
    // (planos_entregas.unidade_id), não do demandante da entrega.
    $plano = Mockery::mock(\App\Models\PlanoEntrega::class)->makePartial();
    $plano->unidade_id = 'unidade-plano';
    $e->setRelation('planoEntrega', $plano);

    return $e;
}

/**
 * Matcher do período da entrega de referência (01/01/2026 a 31/03/2026).
 */
function vinculoPeriodoEntrega(): \Mockery\Matcher\Closure
{
    return Mockery::on(function (CarbonPeriod $periodo): bool {
        return $periodo->getStartDate()?->format('Y-m-d H:i:s') === '2026-01-01 00:00:00'
            && $periodo->getEndDate()?->format('Y-m-d H:i:s') === '2026-03-31 00:00:00';
    });
}

describe('navegar', function () {
    test('nível inicial de Planejamento lista planejamentos não selecionáveis, filtrados pelo período da entrega (RN24)', function () {
        $this->leituraAuth->shouldReceive('autorizarLeitura')->once()->with('plano-1', 'user-1');
        $this->entregaRepo->shouldReceive('findByIdAndPlano')->once()->with('entrega-1', 'plano-1')->andReturn(vinculoEntrega());
        $this->planejamentoRepo->shouldReceive('listarTodos')
            ->once()
            ->with(vinculoPeriodoEntrega())
            ->andReturn([
                ['id' => 'pl-1', 'nome' => 'Planejamento 2026'],
            ]);
        $this->vinculoRepo->shouldReceive('listarObjetivosVinculados')->once()->andReturn([]);

        $query = new VinculoNavegacaoQueryDTO('plano-1', 'entrega-1', TipoVinculo::PLANEJAMENTO, null, null, null, null);
        $nodes = $this->service->navegar($query);

        expect($nodes)->toHaveCount(1)
            ->and($nodes[0]['selecionavel'])->toBeFalse()
            ->and($nodes[0]['tem_filhos'])->toBeTrue();
    });

    test('nível inicial de Cadeia de Valor é filtrado pelo período da entrega (RN30)', function () {
        $this->leituraAuth->shouldReceive('autorizarLeitura')->once();
        $this->entregaRepo->shouldReceive('findByIdAndPlano')->once()->andReturn(vinculoEntrega());
        $this->cadeiaValorRepo->shouldReceive('listarCadeias')
            ->once()
            ->with(vinculoPeriodoEntrega())
            ->andReturn([
                ['id' => 'cv-1', 'nome' => 'Cadeia de Valor 2026'],
            ]);
        $this->vinculoRepo->shouldReceive('listarProcessosVinculados')->once()->andReturn([]);

        $query = new VinculoNavegacaoQueryDTO('plano-1', 'entrega-1', TipoVinculo::CADEIA_VALOR, null, null, null, null);
        $nodes = $this->service->navegar($query);

        expect($nodes)->toHaveCount(1)
            ->and($nodes[0]['selecionavel'])->toBeFalse()
            ->and($nodes[0]['tem_filhos'])->toBeTrue();
    });

    test('objetivos de um planejamento são selecionáveis e marcam ja_vinculado', function () {
        $this->leituraAuth->shouldReceive('autorizarLeitura')->once();
        $this->entregaRepo->shouldReceive('findByIdAndPlano')->once()->andReturn(vinculoEntrega());
        $this->objetivoRepo->shouldReceive('listarPorNivel')->once()->with('pl-1', null)->andReturn([
            ['id' => 'obj-1', 'nome' => 'Objetivo A', 'tem_filhos' => true],
            ['id' => 'obj-2', 'nome' => 'Objetivo B', 'tem_filhos' => false],
        ]);
        $this->vinculoRepo->shouldReceive('listarObjetivosVinculados')->once()->andReturn([
            ['id' => 'v-1', 'planejamento_objetivo_id' => 'obj-1'],
        ]);

        $query = new VinculoNavegacaoQueryDTO('plano-1', 'entrega-1', TipoVinculo::PLANEJAMENTO, 'pl-1', null, null, null);
        $nodes = $this->service->navegar($query);

        expect($nodes[0]['ja_vinculado'])->toBeTrue()
            ->and($nodes[0]['selecionavel'])->toBeTrue()
            ->and($nodes[1]['ja_vinculado'])->toBeFalse();
    });

    test('entregas: nível inicial lista unidades superiores com plano', function () {
        $this->leituraAuth->shouldReceive('autorizarLeitura')->once();
        $this->entregaRepo->shouldReceive('findByIdAndPlano')->once()->andReturn(vinculoEntrega('entrega-1', 'unidade-demandante'));
        $this->unidadeRepo->shouldReceive('linhaAscendente')->once()->with('unidade-plano')->andReturn(['raiz', 'unidade-pai', 'unidade-plano']);
        $this->unidadeRepo->shouldReceive('listarComPlanoEntrega')->once()->with(['raiz', 'unidade-pai'])->andReturn([
            ['id' => 'unidade-pai', 'nome' => 'PAI - Unidade Pai'],
        ]);
        $this->vinculoRepo->shouldReceive('listarVinculosEntregaVinculados')->once()->andReturn([]);

        $query = new VinculoNavegacaoQueryDTO('plano-1', 'entrega-1', TipoVinculo::ENTREGA_SUPERIOR, null, null, null, null);
        $nodes = $this->service->navegar($query);

        expect($nodes)->toHaveCount(1)
            ->and($nodes[0]['selecionavel'])->toBeFalse()
            ->and($nodes[0]['id'])->toBe('unidade-pai');
    });

    test('entregas: nível final lista entregas selecionáveis', function () {
        $this->leituraAuth->shouldReceive('autorizarLeitura')->once();
        $this->entregaRepo->shouldReceive('findByIdAndPlano')->once()->andReturn(vinculoEntrega());
        $this->entregaRepo->shouldReceive('listarPorPlano')->once()->with('pe-sel')->andReturn([
            ['id' => 'ent-x', 'nome' => 'Entrega X'],
        ]);
        $this->vinculoRepo->shouldReceive('listarVinculosEntregaVinculados')->once()->andReturn([]);

        $query = new VinculoNavegacaoQueryDTO('plano-1', 'entrega-1', TipoVinculo::ENTREGA_SUBORDINADA, null, null, 'unidade-sub', 'pe-sel');
        $nodes = $this->service->navegar($query);

        expect($nodes[0]['selecionavel'])->toBeTrue()
            ->and($nodes[0]['tem_filhos'])->toBeFalse();
    });

    test('lança NotFound quando a entrega não existe', function () {
        $this->leituraAuth->shouldReceive('autorizarLeitura')->once();
        $this->entregaRepo->shouldReceive('findByIdAndPlano')->once()->andReturn(null);

        $query = new VinculoNavegacaoQueryDTO('plano-1', 'entrega-1', TipoVinculo::PLANEJAMENTO, null, null, null, null);

        expect(fn () => $this->service->navegar($query))->toThrow(NotFoundException::class);
    });
});

describe('sincronizar', function () {
    test('RN04: aplica diff de planejamento após autorizar gestão', function () {
        $entrega = vinculoEntrega();
        $plano = Mockery::mock(\App\Models\PlanoEntrega::class);
        $this->gestaoAuth->shouldReceive('validar')->once()->with('plano-1', 'user-1')->andReturn($plano);
        $this->entregaRepo->shouldReceive('findByIdAndPlano')->once()->andReturn($entrega);
        $this->gestaoAuth->shouldReceive('autorizarCicloVida')->once()->with($plano, 'user-1');
        $this->objetivoRepo->shouldReceive('idsInexistentes')->once()->with(['obj-1'])->andReturn([]);
        $this->vinculoRepo->shouldReceive('sincronizarObjetivos')->once()->with('entrega-1', ['obj-1'])->andReturn(['incluidos' => 1, 'removidos' => 0]);

        $dto = new SincronizarVinculosDTO('plano-1', 'entrega-1', TipoVinculo::PLANEJAMENTO, ['obj-1']);
        $resultado = $this->service->sincronizar($dto);

        expect($resultado)->toBe(['incluidos' => 1, 'removidos' => 0]);
    });

    test('RN04: bloqueia quando usuário não pode gerir a entrega', function () {
        $entrega = vinculoEntrega();
        $this->gestaoAuth->shouldReceive('validar')->once();
        $this->entregaRepo->shouldReceive('findByIdAndPlano')->once()->andReturn($entrega);
        $this->gestaoAuth->shouldReceive('autorizarCicloVida')->once()->andThrow(new ForbiddenException('x'));
        $this->vinculoRepo->shouldNotReceive('sincronizarObjetivos');

        $dto = new SincronizarVinculosDTO('plano-1', 'entrega-1', TipoVinculo::PLANEJAMENTO, ['obj-1']);

        expect(fn () => $this->service->sincronizar($dto))->toThrow(ForbiddenException::class);
    });

    test('rejeita item de planejamento inexistente', function () {
        $entrega = vinculoEntrega();
        $this->gestaoAuth->shouldReceive('validar')->once();
        $this->entregaRepo->shouldReceive('findByIdAndPlano')->once()->andReturn($entrega);
        $this->gestaoAuth->shouldReceive('autorizarCicloVida')->once();
        $this->objetivoRepo->shouldReceive('idsInexistentes')->once()->andReturn(['obj-x']);
        $this->vinculoRepo->shouldNotReceive('sincronizarObjetivos');

        $dto = new SincronizarVinculosDTO('plano-1', 'entrega-1', TipoVinculo::PLANEJAMENTO, ['obj-x']);

        expect(fn () => $this->service->sincronizar($dto))->toThrow(ValidateException::class);
    });

    test('entregas: valida elegibilidade pelas unidades sup./sub.', function () {
        $entrega = vinculoEntrega('entrega-1', 'unidade-demandante');
        $this->gestaoAuth->shouldReceive('validar')->once();
        $this->entregaRepo->shouldReceive('findByIdAndPlano')->once()->andReturn($entrega);
        $this->gestaoAuth->shouldReceive('autorizarCicloVida')->once();
        $this->unidadeRepo->shouldReceive('linhaAscendente')->once()->with('unidade-plano')->andReturn(['unidade-pai', 'unidade-plano']);
        $this->unidadeRepo->shouldReceive('getSubordinadasRecursivasIds')->once()->with(['unidade-plano'])->andReturn(['unidade-neta']);
        $this->entregaRepo->shouldReceive('idsForaDasUnidades')->once()->with(['ent-y'], ['unidade-pai', 'unidade-neta'])->andReturn([]);
        $this->vinculoRepo->shouldReceive('sincronizarVinculosEntregas')->once()->with('entrega-1', ['ent-y'])->andReturn(['incluidos' => 1, 'removidos' => 0]);

        $dto = new SincronizarVinculosDTO('plano-1', 'entrega-1', TipoVinculo::ENTREGA_SUPERIOR, ['ent-y']);
        $resultado = $this->service->sincronizar($dto);

        expect($resultado['incluidos'])->toBe(1);
    });

    test('lista vazia pula validação de elementos e aplica remoção total', function () {
        $entrega = vinculoEntrega();
        $this->gestaoAuth->shouldReceive('validar')->once();
        $this->entregaRepo->shouldReceive('findByIdAndPlano')->once()->andReturn($entrega);
        $this->gestaoAuth->shouldReceive('autorizarCicloVida')->once();
        $this->objetivoRepo->shouldNotReceive('idsInexistentes');
        $this->vinculoRepo->shouldReceive('sincronizarObjetivos')->once()->with('entrega-1', [])->andReturn(['incluidos' => 0, 'removidos' => 2]);

        $dto = new SincronizarVinculosDTO('plano-1', 'entrega-1', TipoVinculo::PLANEJAMENTO, []);
        $resultado = $this->service->sincronizar($dto);

        expect($resultado['removidos'])->toBe(2);
    });
});

describe('vinculosCadastrados', function () {
    test('retorna as 4 seções e ordena por nome (RN51)', function () {
        $entrega = vinculoEntrega('entrega-1', 'unidade-filho');
        $this->leituraAuth->shouldReceive('autorizarLeitura')->once();
        $this->entregaRepo->shouldReceive('findByIdAndPlano')->once()->andReturn($entrega);

        $this->vinculoRepo->shouldReceive('listarObjetivosVinculados')->once()->andReturn([
            ['id' => 'v-b', 'planejamento_objetivo_id' => 'obj-b'],
            ['id' => 'v-a', 'planejamento_objetivo_id' => 'obj-a'],
        ]);
        $this->objetivoRepo->shouldReceive('dadosEncadeamento')->once()->andReturn([
            'obj-b' => ['cadeia' => ['Plano', 'Beta'], 'nome' => 'Beta'],
            'obj-a' => ['cadeia' => ['Plano', 'Alfa'], 'nome' => 'Alfa'],
        ]);
        $this->vinculoRepo->shouldReceive('listarProcessosVinculados')->once()->andReturn([]);
        $this->cadeiaValorRepo->shouldReceive('dadosEncadeamentoProcessos')->once()->andReturn([]);
        $this->vinculoRepo->shouldReceive('listarVinculosEntregaVinculados')->twice()->andReturn([]);

        $secoes = $this->service->vinculosCadastrados('plano-1', 'entrega-1');

        expect($secoes)->toHaveKeys(['PLANEJAMENTO', 'CADEIA_VALOR', 'ENTREGA_SUPERIOR', 'ENTREGA_SUBORDINADA'])
            ->and($secoes['PLANEJAMENTO'][0]['nome'])->toBe('Alfa')
            ->and($secoes['PLANEJAMENTO'][1]['nome'])->toBe('Beta')
            ->and($secoes['CADEIA_VALOR'])->toBe([]);
    });

    test('separa vínculos de entrega em superior e subordinada pela unidade', function () {
        $entrega = vinculoEntrega('entrega-1', 'unidade-filho');
        $this->leituraAuth->shouldReceive('autorizarLeitura')->once();
        $this->entregaRepo->shouldReceive('findByIdAndPlano')->once()->andReturn($entrega);

        $this->vinculoRepo->shouldReceive('listarObjetivosVinculados')->once()->andReturn([]);
        $this->objetivoRepo->shouldReceive('dadosEncadeamento')->once()->andReturn([]);
        $this->vinculoRepo->shouldReceive('listarProcessosVinculados')->once()->andReturn([]);
        $this->cadeiaValorRepo->shouldReceive('dadosEncadeamentoProcessos')->once()->andReturn([]);

        // Duas chamadas (seção superior e subordinada)
        $this->vinculoRepo->shouldReceive('listarVinculosEntregaVinculados')->twice()->andReturn([
            ['id' => 've-1', 'entrega_vinculada_id' => 'ent-pai'],
            ['id' => 've-2', 'entrega_vinculada_id' => 'ent-neta'],
        ]);
        $this->unidadeRepo->shouldReceive('linhaAscendente')->twice()->with('unidade-plano')->andReturn(['unidade-pai', 'unidade-plano']);
        $this->entregaRepo->shouldReceive('dadosEncadeamento')->twice()->andReturn([
            'ent-pai' => ['cadeia' => ['PAI', 'PE', 'Entrega Pai'], 'nome' => 'Entrega Pai', 'etiqueta' => 'urgente', 'unidade_id' => 'unidade-pai'],
            'ent-neta' => ['cadeia' => ['NETA', 'PE', 'Entrega Neta'], 'nome' => 'Entrega Neta', 'etiqueta' => null, 'unidade_id' => 'unidade-neta'],
        ]);

        $secoes = $this->service->vinculosCadastrados('plano-1', 'entrega-1');

        expect($secoes['ENTREGA_SUPERIOR'])->toHaveCount(1)
            ->and($secoes['ENTREGA_SUPERIOR'][0]['elemento_id'])->toBe('ent-pai')
            ->and($secoes['ENTREGA_SUPERIOR'][0]['etiqueta'])->toBe('urgente')
            ->and($secoes['ENTREGA_SUBORDINADA'])->toHaveCount(1)
            ->and($secoes['ENTREGA_SUBORDINADA'][0]['elemento_id'])->toBe('ent-neta');
    });
});
