<?php

use App\Enums\PerfilEnum;
use App\Models\Perfil;
use App\Models\Unidade;
use App\Models\UnidadeIntegranteAtribuicao;
use App\Models\Usuario;
use App\Repository\Usuario\Contracts\UsuarioReadRepositoryContract;

beforeEach(function () {
    $this->repository = app(UsuarioReadRepositoryContract::class);
    $this->unidade = Unidade::factory()->create();
    $this->outraUnidade = Unidade::factory()->create();
});

/**
 * Cria um usuário com o nível de perfil informado.
 */
function usuarioComNivel(int $nivel, string $participaPgd = 'sim'): Usuario
{
    $perfil = Perfil::factory()->create(['nivel' => $nivel]);

    return Usuario::factory()->create([
        'perfil_id' => $perfil->id,
        'participa_pgd' => $participaPgd,
    ]);
}

function vincular(Usuario $usuario, Unidade $unidade, string $atribuicao): void
{
    UnidadeIntegranteAtribuicao::factory()
        ->paraUsuarioUnidade($usuario->id, $unidade->id)
        ->create(['atribuicao' => $atribuicao]);
}

describe('UsuarioReadRepository::queryParticipantesPgdNasUnidades', function () {

    test('inclui participante lotado na unidade', function () {
        $usuario = usuarioComNivel(PerfilEnum::PARTICIPANTE->value);
        vincular($usuario, $this->unidade, 'LOTADO');

        $ids = $this->repository->queryParticipantesPgdNasUnidades([$this->unidade->id])->pluck('id');

        expect($ids)->toContain($usuario->id);
    });

    test('inclui participante vinculado (COLABORADOR) na unidade', function () {
        $usuario = usuarioComNivel(PerfilEnum::PARTICIPANTE->value);
        vincular($usuario, $this->unidade, 'COLABORADOR');

        $ids = $this->repository->queryParticipantesPgdNasUnidades([$this->unidade->id])->pluck('id');

        expect($ids)->toContain($usuario->id);
    });

    test('exclui usuário com perfil Consulta', function () {
        $usuario = usuarioComNivel(PerfilEnum::CONSULTA->value);
        vincular($usuario, $this->unidade, 'LOTADO');

        $ids = $this->repository->queryParticipantesPgdNasUnidades([$this->unidade->id])->pluck('id');

        expect($ids)->not->toContain($usuario->id);
    });

    test('exclui usuário que não é participante do PGD quando somenteParticipantes é true', function () {
        $usuario = usuarioComNivel(PerfilEnum::PARTICIPANTE->value, 'não');
        vincular($usuario, $this->unidade, 'LOTADO');

        $ids = $this->repository->queryParticipantesPgdNasUnidades([$this->unidade->id])->pluck('id');

        expect($ids)->not->toContain($usuario->id);
    });

    test('inclui não participante quando somenteParticipantes é false', function () {
        $usuario = usuarioComNivel(PerfilEnum::PARTICIPANTE->value, 'não');
        vincular($usuario, $this->unidade, 'LOTADO');

        $ids = $this->repository->queryParticipantesPgdNasUnidades([$this->unidade->id], somenteParticipantes: false)->pluck('id');

        expect($ids)->toContain($usuario->id);
    });

    test('exclui Perfil Desenvolvedor que não participa do PGD mesmo quando somenteParticipantes é false', function () {
        $usuario = usuarioComNivel(PerfilEnum::DESENVOLVEDOR->value, 'não');
        vincular($usuario, $this->unidade, 'LOTADO');

        $ids = $this->repository->queryParticipantesPgdNasUnidades([$this->unidade->id], somenteParticipantes: false)->pluck('id');

        expect($ids)->not->toContain($usuario->id);
    });

    test('inclui Perfil Desenvolvedor que participa do PGD', function () {
        $usuario = usuarioComNivel(PerfilEnum::DESENVOLVEDOR->value);
        vincular($usuario, $this->unidade, 'LOTADO');

        $ids = $this->repository->queryParticipantesPgdNasUnidades([$this->unidade->id])->pluck('id');

        expect($ids)->toContain($usuario->id);
    });

    test('exclui usuário com atribuição de chefia sem lotação/vinculação', function () {
        $usuario = usuarioComNivel(PerfilEnum::PARTICIPANTE->value);
        vincular($usuario, $this->unidade, 'GESTOR');

        $ids = $this->repository->queryParticipantesPgdNasUnidades([$this->unidade->id])->pluck('id');

        expect($ids)->not->toContain($usuario->id);
    });

    test('exclui usuário com atribuição de avaliador', function () {
        $usuario = usuarioComNivel(PerfilEnum::PARTICIPANTE->value);
        vincular($usuario, $this->unidade, 'AVALIADOR_PLANO_TRABALHO');

        $ids = $this->repository->queryParticipantesPgdNasUnidades([$this->unidade->id])->pluck('id');

        expect($ids)->not->toContain($usuario->id);
    });

    test('exclui usuário lotado apenas em unidade fora do escopo', function () {
        $usuario = usuarioComNivel(PerfilEnum::PARTICIPANTE->value);
        vincular($usuario, $this->outraUnidade, 'LOTADO');

        $ids = $this->repository->queryParticipantesPgdNasUnidades([$this->unidade->id])->pluck('id');

        expect($ids)->not->toContain($usuario->id);
    });

    test('não retorna duplicatas quando há mais de uma atribuição elegível', function () {
        $usuario = usuarioComNivel(PerfilEnum::PARTICIPANTE->value);
        vincular($usuario, $this->unidade, 'LOTADO');
        vincular($usuario, $this->unidade, 'COLABORADOR');

        $ids = $this->repository->queryParticipantesPgdNasUnidades([$this->unidade->id])->pluck('id');

        expect($ids->filter(fn ($id) => $id === $usuario->id))->toHaveCount(1);
    });
});
