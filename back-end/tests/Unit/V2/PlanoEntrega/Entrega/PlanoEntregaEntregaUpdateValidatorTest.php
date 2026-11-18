<?php

namespace Tests\Unit\V2\PlanoEntrega\Entrega;

use App\Enums\RepeticaoUnidade;
use App\Enums\TipoMeta;
use App\Exceptions\ValidateException;
use App\Models\PlanoEntregaEntrega;
use App\Models\Unidade;
use App\Repository\PlanoEntregaEntregaRepository;
use App\Repository\UnidadeRepository;
use App\V2\PlanoEntrega\Entrega\DTOs\PlanoEntregaEntregaUpdateDTO;
use App\V2\PlanoEntrega\Entrega\DTOs\PlanoTrabalhoValidacaoDatasDTO;
use App\V2\PlanoEntrega\Entrega\Validators\PlanoEntregaEntregaUpdateValidator;
use Mockery;
use Tests\TestCase;

uses(TestCase::class);

afterEach(function () {
    Mockery::close();
});

function criarUpdateValidator(
    ?PlanoEntregaEntregaRepository $planoEntregaRepo = null,
): PlanoEntregaEntregaUpdateValidator {
    $unidadeRepo = Mockery::mock(UnidadeRepository::class);
    $unidadeRepo->shouldReceive('findById')->andReturn(Mockery::mock(Unidade::class))->byDefault();

    return new PlanoEntregaEntregaUpdateValidator(
        $unidadeRepo,
        $planoEntregaRepo ?? Mockery::mock(PlanoEntregaEntregaRepository::class),
    );
}

function criarUpdateDTO(array $overrides = []): PlanoEntregaEntregaUpdateDTO
{
    $defaults = [
        'repeticao_ativa' => false,
        'repeticao_valor' => null,
        'repeticao_unidade' => null,
    ];
    $data = array_merge($defaults, $overrides);

    return new PlanoEntregaEntregaUpdateDTO(
        planoEntregaId: 'plano-1',
        entregaId: 'entrega-1',
        descricaoEntrega: 'Relatório revisado',
        descricao: 'Nova descrição',
        dataInicio: $data['data_inicio'] ?? '2026-01-01',
        dataFim: $data['data_fim'] ?? '2026-06-30',
        iniciarAutomaticamente: false,
        tipoMeta: TipoMeta::QUANTIDADE,
        metaValor: 30.0,
        progressoInicio: 0.0,
        descricaoMeta: 'Meta revisada',
        repeticaoAtiva: $data['repeticao_ativa'],
        repeticaoValor: $data['repeticao_valor'],
        repeticaoUnidade: $data['repeticao_unidade'],
        demandanteId: 'unidade-1',
        destinatario: 'Diretoria',
    );
}

function criarEntregaSalva(array $overrides = []): PlanoEntregaEntrega
{
    $entrega = Mockery::mock(PlanoEntregaEntrega::class)->makePartial();
    $entrega->id = 'entrega-1';
    $entrega->data_inicio = $overrides['data_inicio'] ?? '2026-01-01';
    $entrega->data_fim = $overrides['data_fim'] ?? '2026-06-30';

    return $entrega;
}

/**
 * Cria o DTO de PT usado na validação de datas.
 */
function criarPtDTO(string $status, bool $possuiPeriodoEnviado, string $dataInicio, string $dataFim): PlanoTrabalhoValidacaoDatasDTO
{
    return new PlanoTrabalhoValidacaoDatasDTO(
        id: 'pt-1',
        status: $status,
        dataInicio: $dataInicio,
        dataFim: $dataFim,
        possuiPeriodoAvaliativoEnviado: $possuiPeriodoEnviado,
    );
}

/**
 * Mock do repositório com a lista de PTs que a consulta deve devolver.
 *
 * @param list<PlanoTrabalhoValidacaoDatasDTO> $pts
 */
function mockRepoComPts(array $pts): PlanoEntregaEntregaRepository
{
    $repo = Mockery::mock(PlanoEntregaEntregaRepository::class);
    $repo->shouldReceive('ptsComContribuicaoParaValidacaoDatas')
        ->with('entrega-1')
        ->andReturn($pts);

    return $repo;
}

describe('PlanoEntregaEntregaUpdateValidator (RN23-RN27)', function () {

    test('RN23.I - bloqueia alteração de datas quando existe PT concluído', function () {
        $repo = mockRepoComPts([
            criarPtDTO('CONCLUIDO', false, '2026-01-01', '2026-03-31'),
        ]);
        $validator = criarUpdateValidator($repo);
        $dto = criarUpdateDTO(['data_fim' => '2026-07-31']);
        $entrega = criarEntregaSalva();

        $validator->validar($dto, $entrega);
    })->throws(ValidateException::class, 'Não é possível alterar as datas da Entrega porque existem contribuições vinculadas a Planos de Trabalho concluídos ou a períodos avaliativos que estão aguardando avaliação ou já foram avaliados.');

    test('RN23.II - bloqueia quando PT ativo tem período avaliativo Aguardando Avaliação (CONCLUIDO)', function () {
        $repo = mockRepoComPts([
            criarPtDTO('ATIVO', true, '2026-01-01', '2026-12-31'),
        ]);
        $validator = criarUpdateValidator($repo);
        $dto = criarUpdateDTO(['data_fim' => '2026-07-31']);
        $entrega = criarEntregaSalva();

        $validator->validar($dto, $entrega);
    })->throws(ValidateException::class, 'Não é possível alterar as datas da Entrega porque existem contribuições vinculadas a Planos de Trabalho concluídos ou a períodos avaliativos que estão aguardando avaliação ou já foram avaliados.');

    test('RN23.II - bloqueia quando PT ativo tem período avaliativo Avaliado (AVALIADO)', function () {
        $repo = mockRepoComPts([
            criarPtDTO('ATIVO', true, '2026-01-01', '2026-12-31'),
        ]);
        $validator = criarUpdateValidator($repo);
        $dto = criarUpdateDTO(['data_fim' => '2026-07-31']);
        $entrega = criarEntregaSalva();

        $validator->validar($dto, $entrega);
    })->throws(ValidateException::class);

    test('PT ativo sem período avaliativo enviado não bloqueia por RN23 e passa se há interseção', function () {
        $repo = mockRepoComPts([
            criarPtDTO('ATIVO', false, '2026-01-01', '2026-12-31'),
        ]);
        $validator = criarUpdateValidator($repo);
        $dto = criarUpdateDTO(['data_fim' => '2026-07-31']);
        $entrega = criarEntregaSalva();

        $validator->validar($dto, $entrega);

        expect(true)->toBeTrue();
    });

    test('datas inalteradas não consultam os PTs (edição de outros campos não é bloqueada)', function () {
        $repo = Mockery::mock(PlanoEntregaEntregaRepository::class);
        $repo->shouldNotReceive('ptsComContribuicaoParaValidacaoDatas');
        $validator = criarUpdateValidator($repo);
        $dto = criarUpdateDTO(); // datas iguais às salvas
        $entrega = criarEntregaSalva();

        $validator->validar($dto, $entrega);

        expect(true)->toBeTrue();
    });

    test('datas inalteradas não consultam os PTs mesmo com formatos diferentes (Y-m-d)', function () {
        $repo = Mockery::mock(PlanoEntregaEntregaRepository::class);
        $repo->shouldNotReceive('ptsComContribuicaoParaValidacaoDatas');
        $validator = criarUpdateValidator($repo);
        $dto = criarUpdateDTO(['data_inicio' => '2026-01-01T00:00:00', 'data_fim' => '2026-06-30T23:59:59']);
        $entrega = criarEntregaSalva();

        $validator->validar($dto, $entrega);

        expect(true)->toBeTrue();
    });

    test('RN26 - bloqueia quando as novas datas não têm interseção com um dos vários PTs', function () {
        $repo = mockRepoComPts([
            criarPtDTO('ATIVO', false, '2026-01-01', '2026-12-31'),
            criarPtDTO('INCLUIDO', false, '2026-02-01', '2026-03-31'),
        ]);
        $validator = criarUpdateValidator($repo);
        // Novas datas (2026-05-01 a 2026-07-31) não tocam a vigência do pt-2.
        $dto = criarUpdateDTO(['data_inicio' => '2026-05-01', 'data_fim' => '2026-07-31']);
        $entrega = criarEntregaSalva();

        $validator->validar($dto, $entrega);
    })->throws(ValidateException::class, 'As novas datas da Entrega devem possuir pelo menos um dia de interseção com o período de vigência dos Planos de Trabalho que possuem contribuição vinculada à Entrega.');

    test('RN26 - interseção de exatamente 1 dia na borda inicial do PT passa', function () {
        $repo = mockRepoComPts([
            criarPtDTO('ATIVO', false, '2026-06-30', '2026-12-31'),
        ]);
        $validator = criarUpdateValidator($repo);
        $dto = criarUpdateDTO(['data_inicio' => '2026-05-01', 'data_fim' => '2026-06-30']);
        $entrega = criarEntregaSalva();

        $validator->validar($dto, $entrega);

        expect(true)->toBeTrue();
    });

    test('RN26 - interseção de exatamente 1 dia na borda final do PT passa', function () {
        $repo = mockRepoComPts([
            criarPtDTO('ATIVO', false, '2026-01-01', '2026-05-01'),
        ]);
        $validator = criarUpdateValidator($repo);
        $dto = criarUpdateDTO(['data_inicio' => '2026-05-01', 'data_fim' => '2026-07-31']);
        $entrega = criarEntregaSalva();

        $validator->validar($dto, $entrega);

        expect(true)->toBeTrue();
    });

    test('entrega sem PTs vinculados passa na validação de datas', function () {
        $repo = mockRepoComPts([]);
        $validator = criarUpdateValidator($repo);
        $dto = criarUpdateDTO(['data_inicio' => '2027-01-01', 'data_fim' => '2027-06-30']);
        $entrega = criarEntregaSalva();

        $validator->validar($dto, $entrega);

        expect(true)->toBeTrue();
    });

    test('RN23 prevalece sobre a RN25 quando as duas condições ocorrem', function () {
        $repo = mockRepoComPts([
            // PT concluído (RN23) e sem interseção com as novas datas (RN25/RN26).
            criarPtDTO('CONCLUIDO', false, '2025-01-01', '2025-03-31'),
        ]);
        $validator = criarUpdateValidator($repo);
        $dto = criarUpdateDTO(['data_inicio' => '2027-01-01', 'data_fim' => '2027-06-30']);
        $entrega = criarEntregaSalva();

        try {
            $validator->validar($dto, $entrega);
            $this->fail('Deveria ter lançado ValidateException.');
        } catch (ValidateException $e) {
            expect($e->getMessage())->toBe('Não é possível alterar as datas da Entrega porque existem contribuições vinculadas a Planos de Trabalho concluídos ou a períodos avaliativos que estão aguardando avaliação ou já foram avaliados.');
        }
    });

    test('repetição periódica continua sendo validada', function () {
        $repo = mockRepoComPts([]);
        $validator = criarUpdateValidator($repo);
        $dto = criarUpdateDTO([
            'data_inicio' => '2027-01-01',
            'data_fim' => '2027-06-30',
            'repeticao_ativa' => true,
            'repeticao_valor' => 0,
            'repeticao_unidade' => RepeticaoUnidade::DIA,
        ]);
        $entrega = criarEntregaSalva();

        $validator->validar($dto, $entrega);
    })->throws(ValidateException::class);
});
