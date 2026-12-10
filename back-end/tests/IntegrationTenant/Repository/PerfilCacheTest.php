<?php

use App\Models\Capacidade;
use App\Models\Perfil;
use App\Models\TipoCapacidade;
use App\Models\Usuario;
use App\Cache\CacheInvalidator;
use App\Cache\PerfilCache;
use Tests\Helpers\CacheInvalidatorE2E;
use App\Repository\PerfilRepository;
use App\Services\NivelAcessoService;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;

function contarQueriesEmPerfis(callable $acao): int
{
    $total = 0;
    DB::listen(function ($query) use (&$total) {
        if (str_contains($query->sql, 'from `perfis`')) {
            $total++;
        }
    });
    $acao();

    return $total;
}

beforeEach(function () {
    Bus::fake();
    app()->instance(CacheInvalidator::class, new CacheInvalidatorE2E());
    $this->repository = app(PerfilRepository::class);
    $this->perfil = Perfil::factory()->create(['nome' => 'Perfil cache', 'nivel' => 5]);
    PerfilCache::invalidarTudo();
});

test('find consulta o banco somente na primeira chamada', function () {
    $queries = contarQueriesEmPerfis(function () {
        $primeiro = $this->repository->find($this->perfil->id);
        $segundo = $this->repository->find($this->perfil->id);

        expect($primeiro->nome)->toBe('Perfil cache')
            ->and($segundo->id)->toBe($this->perfil->id)
            ->and($segundo->exists)->toBeTrue();
    });

    expect($queries)->toBe(1);
});

test('find retorna null para id inexistente', function () {
    expect($this->repository->find('inexistente'))->toBeNull();
});

test('findMany usa o cache', function () {
    $queries = contarQueriesEmPerfis(function () {
        $this->repository->findMany([$this->perfil->id, $this->perfil->id]);
        $this->repository->find($this->perfil->id);
    });

    expect($queries)->toBe(1);
});

test('atualizar o perfil invalida o cache', function () {
    $this->repository->find($this->perfil->id);

    $this->perfil->update(['nome' => 'Novo nome']);

    expect($this->repository->find($this->perfil->id)->nome)->toBe('Novo nome');
});

test('perfil soft deleted nao e retornado pelo cache', function () {
    $this->repository->find($this->perfil->id);

    $this->perfil->delete();

    expect($this->repository->find($this->perfil->id))->toBeNull();
});

test('findByNivel usa o cache via NivelAcessoService', function () {
    $esperado = Perfil::where('nivel', 5)->first();

    PerfilCache::invalidarTudo();

    $queries = contarQueriesEmPerfis(function () use ($esperado) {
        NivelAcessoService::getPerfilParticipante();
        $perfil = NivelAcessoService::getPerfilParticipante();

        expect($perfil->id)->toBe($esperado->id);
    });

    expect($queries)->toBe(1);
});

test('eager load do perfil em usuarios usa uma unica consulta cacheada', function () {
    $usuarios = Usuario::factory()->count(2)->create(['perfil_id' => $this->perfil->id]);
    $this->repository->find($this->perfil->id);

    $queries = contarQueriesEmPerfis(function () use ($usuarios) {
        $carregados = Usuario::whereIn('id', $usuarios->pluck('id'))->get();

        expect($carregados)->toHaveCount(2)
            ->and($carregados->first()->perfil->id)->toBe($this->perfil->id);
    });

    expect($queries)->toBe(0);
});

test('isDeveloper le o perfil do cache', function () {
    $perfilDev = Perfil::factory()->create(['nivel' => 0]);
    $usuario = Usuario::factory()->create(['perfil_id' => $perfilDev->id]);

    expect(Usuario::find($usuario->id)->isDeveloper())->toBeTrue();
});

test('hasPermissionTo usa capacidades em cache e reflete alteracoes', function () {
    $tipo = TipoCapacidade::create(['codigo' => 'MOD_CACHE_TESTE', 'descricao' => 'Teste']);
    $usuario = Usuario::factory()->create(['perfil_id' => $this->perfil->id]);

    expect($usuario->hasPermissionTo('MOD_CACHE_TESTE'))->toBeFalse();

    $capacidade = Capacidade::create([
        'perfil_id' => $this->perfil->id,
        'tipo_capacidade_id' => $tipo->id,
    ]);

    expect($usuario->hasPermissionTo('MOD_CACHE_TESTE'))->toBeTrue()
        ->and($usuario->hasPermissionTo(['OUTRA', ['MOD_CACHE_TESTE']]))->toBeTrue();

    $capacidade->delete();

    expect($usuario->hasPermissionTo('MOD_CACHE_TESTE'))->toBeFalse();
});
