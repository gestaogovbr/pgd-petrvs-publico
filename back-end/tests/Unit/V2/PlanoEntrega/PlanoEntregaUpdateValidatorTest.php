<?php

use App\Exceptions\DomainValidationException;
use App\Exceptions\ValidateException;
use App\Models\PlanoEntrega;
use App\Models\PlanoEntregaEntrega;
use App\Models\Programa;
use App\Models\Unidade;
use App\Repository\PlanoEntregaRepository;
use App\Repository\ProgramaRepository;
use App\Repository\UnidadeRepository;
use App\V2\PlanoEntrega\DTOs\PlanoEntregaUpdateDTO;
use App\V2\PlanoEntrega\Validators\PlanoEntregaUpdateValidator;
use Illuminate\Database\Eloquent\Collection;
use Tests\TestCase;

uses(TestCase::class);

afterEach(function () {
    Mockery::close();
});

function updateDTO(array $overrides = []): PlanoEntregaUpdateDTO
{
    return PlanoEntregaUpdateDTO::fromArray(array_merge([
        'nome' => 'Plano',
        'unidade_id' => 'unidade-1',
        'programa_id' => 'programa-1',
        'data_inicio' => '2026-01-01',
        'data_fim' => '2026-06-30',
    ], $overrides), 'pe-1');
}

function planoStatus(string $status): PlanoEntrega
{
    $plano = Mockery::mock(PlanoEntrega::class)->makePartial();
    $plano->status = $status;

    return $plano;
}

function unidadeExecutoraAtivaUpdate(): Unidade
{
    $unidade = Mockery::mock(Unidade::class)->makePartial();
    $unidade->data_inativacao = null;
    $unidade->executora = true;

    return $unidade;
}

/**
 * @return array{PlanoEntregaRepository, UnidadeRepository, ProgramaRepository}
 */
function mocksUpdate(): array
{
    return [
        Mockery::mock(PlanoEntregaRepository::class),
        Mockery::mock(UnidadeRepository::class),
        Mockery::mock(ProgramaRepository::class),
    ];
}

function entregaCompletaUpdate(array $overrides = []): PlanoEntregaEntrega
{
    $entrega = new PlanoEntregaEntrega();
    $entrega->id = 'entrega-1';
    $entrega->descricao = 'Entrega 1';
    $entrega->descricao_entrega = 'Descrição da entrega.';
    $entrega->data_inicio = '2026-01-01';
    $entrega->data_fim = '2026-06-30';
    $entrega->iniciar_automaticamente = false;
    $entrega->meta = ['quantitativo' => 20];
    $entrega->progresso_inicio = ['quantitativo' => 0];
    $entrega->descricao_meta = 'Descrição da meta.';
    $entrega->repeticao_ativa = false;
    $entrega->repeticao_valor = null;
    $entrega->repeticao_unidade = null;
    $entrega->unidade_id = 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee';
    $entrega->destinatario = 'Diretoria de Gestão de Pessoas';

    foreach ($overrides as $campo => $valor) {
        $entrega->{$campo} = $valor;
    }

    return $entrega;
}

describe('PlanoEntregaUpdateValidator', function () {

    test('passa quando tudo válido (status, unidade, regramento, vigência, sem sobreposição/entregas fora)', function () {
        [$peRepo, $unidadeRepo, $programaRepo] = mocksUpdate();
        $unidadeRepo->shouldReceive('findById')->once()->with('unidade-1')->andReturn(unidadeExecutoraAtivaUpdate());
        $programaRepo->shouldReceive('findById')->once()->with('programa-1')->andReturn(Mockery::mock(Programa::class));
        $peRepo->shouldReceive('existeSobreposicaoPeriodoNaUnidade')->once()->with('unidade-1', '2026-01-01', '2026-06-30', 'pe-1')->andReturn(false);
        $peRepo->shouldReceive('existeEntregaForaDoPeriodo')->once()->with('pe-1', '2026-01-01', '2026-06-30')->andReturn(false);

        $validator = new PlanoEntregaUpdateValidator($peRepo, $unidadeRepo, $programaRepo);

        $validator->validar(updateDTO(), planoStatus('ATIVO'));
        expect(true)->toBeTrue();
    });

    test('rejeita edição quando status não é Rascunho nem Em Execução (RN16)', function () {
        [$peRepo, $unidadeRepo, $programaRepo] = mocksUpdate();
        $unidadeRepo->shouldNotReceive('findById');

        $validator = new PlanoEntregaUpdateValidator($peRepo, $unidadeRepo, $programaRepo);

        expect(fn () => $validator->validar(updateDTO(), planoStatus('AVALIADO')))
            ->toThrow(ValidateException::class);
    });

    test('rejeita quando a unidade executora está inativa', function () {
        [$peRepo, $unidadeRepo, $programaRepo] = mocksUpdate();
        $unidade = unidadeExecutoraAtivaUpdate();
        $unidade->data_inativacao = '2025-01-01';
        $unidadeRepo->shouldReceive('findById')->once()->andReturn($unidade);

        $validator = new PlanoEntregaUpdateValidator($peRepo, $unidadeRepo, $programaRepo);

        expect(fn () => $validator->validar(updateDTO(), planoStatus('ATIVO')))
            ->toThrow(ValidateException::class, 'A unidade está inativa.');
    });

    test('rejeita quando o regramento não existe', function () {
        [$peRepo, $unidadeRepo, $programaRepo] = mocksUpdate();
        $unidadeRepo->shouldReceive('findById')->once()->andReturn(unidadeExecutoraAtivaUpdate());
        $programaRepo->shouldReceive('findById')->once()->with('programa-1')->andReturn(null);

        $validator = new PlanoEntregaUpdateValidator($peRepo, $unidadeRepo, $programaRepo);

        expect(fn () => $validator->validar(updateDTO(), planoStatus('ATIVO')))
            ->toThrow(ValidateException::class, 'O Regramento informado não foi encontrado.');
    });

    test('rejeita quando início não é anterior ao fim (RN07)', function () {
        [$peRepo, $unidadeRepo, $programaRepo] = mocksUpdate();
        $unidadeRepo->shouldReceive('findById')->once()->andReturn(unidadeExecutoraAtivaUpdate());
        $programaRepo->shouldReceive('findById')->once()->andReturn(Mockery::mock(Programa::class));

        $validator = new PlanoEntregaUpdateValidator($peRepo, $unidadeRepo, $programaRepo);

        expect(fn () => $validator->validar(
            updateDTO(['data_inicio' => '2026-06-30', 'data_fim' => '2026-06-30']),
            planoStatus('INCLUIDO'),
        ))->toThrow(ValidateException::class);
    });

    test('rejeita quando há sobreposição de período (ignorando o próprio plano)', function () {
        [$peRepo, $unidadeRepo, $programaRepo] = mocksUpdate();
        $unidadeRepo->shouldReceive('findById')->once()->andReturn(unidadeExecutoraAtivaUpdate());
        $programaRepo->shouldReceive('findById')->once()->andReturn(Mockery::mock(Programa::class));
        $peRepo->shouldReceive('existeSobreposicaoPeriodoNaUnidade')->once()->with('unidade-1', '2026-01-01', '2026-06-30', 'pe-1')->andReturn(true);

        $validator = new PlanoEntregaUpdateValidator($peRepo, $unidadeRepo, $programaRepo);

        expect(fn () => $validator->validar(updateDTO(), planoStatus('ATIVO')))
            ->toThrow(ValidateException::class, 'Esta unidade já possui Plano de Entregas cadastrado para o período.');
    });

    test('rejeita quando há entrega fora do novo período (RN22)', function () {
        [$peRepo, $unidadeRepo, $programaRepo] = mocksUpdate();
        $unidadeRepo->shouldReceive('findById')->once()->andReturn(unidadeExecutoraAtivaUpdate());
        $programaRepo->shouldReceive('findById')->once()->andReturn(Mockery::mock(Programa::class));
        $peRepo->shouldReceive('existeSobreposicaoPeriodoNaUnidade')->once()->andReturn(false);
        $peRepo->shouldReceive('existeEntregaForaDoPeriodo')->once()->andReturn(true);

        $validator = new PlanoEntregaUpdateValidator($peRepo, $unidadeRepo, $programaRepo);

        expect(fn () => $validator->validar(updateDTO(), planoStatus('ATIVO')))
            ->toThrow(ValidateException::class, 'As datas das Entregas devem estar compreendidas na vigência do Plano de Entregas.');
    });
});

describe('PlanoEntregaUpdateValidator::validarEntregasParaHomologacao', function () {

    test('passa quando todas as entregas possuem os dados obrigatórios do cadastro', function () {
        [$peRepo, $unidadeRepo, $programaRepo] = mocksUpdate();
        $peRepo->shouldReceive('findAllEntregasCompletasByPlanoId')->once()->with('pe-1')
            ->andReturn(new Collection([entregaCompletaUpdate()]));

        $validator = new PlanoEntregaUpdateValidator($peRepo, $unidadeRepo, $programaRepo);

        $validator->validarEntregasParaHomologacao('pe-1');
        expect(true)->toBeTrue();
    });

    test('rejeita quando alguma entrega não possui destinatário', function () {
        [$peRepo, $unidadeRepo, $programaRepo] = mocksUpdate();
        $peRepo->shouldReceive('findAllEntregasCompletasByPlanoId')->once()->with('pe-1')
            ->andReturn(new Collection([entregaCompletaUpdate(['destinatario' => null])]));

        $validator = new PlanoEntregaUpdateValidator($peRepo, $unidadeRepo, $programaRepo);

        expect(fn () => $validator->validarEntregasParaHomologacao('pe-1'))
            ->toThrow(DomainValidationException::class, 'Existem Entregas incompletas.');
    });

    test('rejeita quando a meta da entrega não foi informada', function () {
        [$peRepo, $unidadeRepo, $programaRepo] = mocksUpdate();
        $peRepo->shouldReceive('findAllEntregasCompletasByPlanoId')->once()->with('pe-1')
            ->andReturn(new Collection([entregaCompletaUpdate(['meta' => []])]));

        $validator = new PlanoEntregaUpdateValidator($peRepo, $unidadeRepo, $programaRepo);

        expect(fn () => $validator->validarEntregasParaHomologacao('pe-1'))
            ->toThrow(DomainValidationException::class, 'Existem Entregas incompletas.');
    });

    test('não bloqueia por repetição ou progresso ao início incompletos já persistidos', function () {
        [$peRepo, $unidadeRepo, $programaRepo] = mocksUpdate();
        $peRepo->shouldReceive('findAllEntregasCompletasByPlanoId')->once()->with('pe-1')
            ->andReturn(new Collection([entregaCompletaUpdate([
                'repeticao_ativa' => true,
                'repeticao_valor' => null,
                'repeticao_unidade' => null,
                'progresso_inicio' => null,
            ])]));

        $validator = new PlanoEntregaUpdateValidator($peRepo, $unidadeRepo, $programaRepo);

        expect(fn () => $validator->validarEntregasParaHomologacao('pe-1'))
            ->not->toThrow(DomainValidationException::class);
    });

    test('agrega os erros estruturados por id de entrega numa única exceção', function () {
        [$peRepo, $unidadeRepo, $programaRepo] = mocksUpdate();
        $peRepo->shouldReceive('findAllEntregasCompletasByPlanoId')->once()->with('pe-1')
            ->andReturn(new Collection([
                entregaCompletaUpdate(['id' => 'entrega-a', 'destinatario' => null]),
                entregaCompletaUpdate(['id' => 'entrega-b', 'meta' => []]),
            ]));

        $validator = new PlanoEntregaUpdateValidator($peRepo, $unidadeRepo, $programaRepo);

        $excecao = null;

        try {
            $validator->validarEntregasParaHomologacao('pe-1');
        } catch (DomainValidationException $e) {
            $excecao = $e;
        }

        expect($excecao)->toBeInstanceOf(DomainValidationException::class)
            ->and($excecao->getMessage())->toBe('Existem Entregas incompletas.')
            ->and($excecao->getErrors())->toBe([
                'entrega-a' => ['O destinatário é obrigatório.'],
                'entrega-b' => ['O valor da meta é obrigatório.'],
            ]);
    });
});
