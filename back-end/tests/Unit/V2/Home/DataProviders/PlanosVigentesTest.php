<?php

use App\Repository\UnidadeRepository;
use App\Repository\Usuario\Contracts\UsuarioReadRepositoryContract;
use App\V2\Home\DataProviders\PlanosVigentes;
use App\V2\Home\DTOs\HomeRequestDTO;
use Illuminate\Database\Eloquent\Builder;
use Tests\TestCase;

uses(TestCase::class);

afterEach(function () {
    Mockery::close();
});

/**
 * Simula o builder de usuários devolvendo contagens sequenciais.
 *
 * O numerador encadeia `whereHas('planosTrabalho', ...)` antes do `count`,
 * por isso o builder precisa aceitar qualquer whereHas intermediário.
 *
 * @param  list<int>  $counts
 */
function usuarioBuilderComContagens(array $counts): Builder
{
    $builder = Mockery::mock(Builder::class);
    $builder->shouldReceive('whereHas')->andReturnSelf();
    foreach ($counts as $count) {
        $builder->shouldReceive('count')->once()->andReturn($count);
    }

    return $builder;
}

/**
 * Invoca o indicador privado de participantes com PT vigente.
 *
 * @param  list<string>  $escopo
 * @return array{quantidade: int, total: int, percentual: float}
 */
function indicadorParticipantes(UsuarioReadRepositoryContract $usuarioRepo, array $escopo): array
{
    $provider = new PlanosVigentes(Mockery::mock(UnidadeRepository::class), $usuarioRepo);
    $metodo = new ReflectionMethod($provider, 'indicadorParticipantesComPT');
    $metodo->setAccessible(true);

    /** @var array{quantidade: int, total: int, percentual: float} $result */
    $result = $metodo->invoke($provider, $escopo);

    return $result;
}

describe('PlanosVigentes::indicadorParticipantesComPT', function () {

    test('calcula o percentual de participantes com PT vigente', function () {
        $usuarioRepo = Mockery::mock(UsuarioReadRepositoryContract::class);
        $usuarioRepo->shouldReceive('queryParticipantesPgdNasUnidades')
            ->twice()
            ->andReturnValues([
                usuarioBuilderComContagens([4]), // total
                usuarioBuilderComContagens([3]), // quantidade com PT
            ]);

        $result = indicadorParticipantes($usuarioRepo, ['unidade-1', 'unidade-2']);

        expect($result)->toBe([
            'quantidade' => 3,
            'total' => 4,
            'percentual' => 75.0,
        ]);
    });

    test('retorna zerado sem consultar o numerador quando o total é zero', function () {
        $usuarioRepo = Mockery::mock(UsuarioReadRepositoryContract::class);
        $usuarioRepo->shouldReceive('queryParticipantesPgdNasUnidades')
            ->once()
            ->andReturn(usuarioBuilderComContagens([0]));

        $result = indicadorParticipantes($usuarioRepo, ['unidade-1']);

        expect($result)->toBe([
            'quantidade' => 0,
            'total' => 0,
            'percentual' => 0.0,
        ]);
    });

    test('arredonda o percentual para uma casa decimal', function () {
        $usuarioRepo = Mockery::mock(UsuarioReadRepositoryContract::class);
        $usuarioRepo->shouldReceive('queryParticipantesPgdNasUnidades')
            ->twice()
            ->andReturnValues([
                usuarioBuilderComContagens([3]),
                usuarioBuilderComContagens([1]),
            ]);

        $result = indicadorParticipantes($usuarioRepo, ['unidade-1']);

        expect($result['percentual'])->toBe(33.3);
    });

    test('conta como vigente o PT de outra unidade fora do escopo', function () {
        $usuarioRepo = Mockery::mock(UsuarioReadRepositoryContract::class);
        $usuarioRepo->shouldReceive('queryParticipantesPgdNasUnidades')
            ->twice()
            ->andReturnValues([
                usuarioBuilderComContagens([2]),
                usuarioBuilderComContagens([2]),
            ]);

        $result = indicadorParticipantes($usuarioRepo, ['unidade-1']);

        expect($result['quantidade'])->toBe(2);
        expect($result['total'])->toBe(2);
        expect($result['percentual'])->toBe(100.0);
    });

    test('não delega o filtro de escopo para o numerador', function () {
        $usuarioRepo = Mockery::mock(UsuarioReadRepositoryContract::class);
        $usuarioRepo->shouldReceive('queryParticipantesPgdNasUnidades')
            ->twice()
            ->with(['unidade-1', 'unidade-2'])
            ->andReturnValues([
                usuarioBuilderComContagens([5]),
                usuarioBuilderComContagens([1]),
            ]);

        $result = indicadorParticipantes($usuarioRepo, ['unidade-1', 'unidade-2']);

        expect($result['total'])->toBe(5);
        expect($result['quantidade'])->toBe(1);
    });
});
