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

function agenteComNivel(int $nivel): Usuario
{
    $perfil = Perfil::factory()->create(['nivel' => $nivel]);

    return Usuario::factory()->create(['perfil_id' => $perfil->id]);
}

describe('UsuarioReadRepository::agenteEstaLotadoOuVinculadoNaUnidade', function () {

    test('retorna true para vínculo LOTADO na unidade', function () {
        $usuario = agenteComNivel(PerfilEnum::PARTICIPANTE->value);
        UnidadeIntegranteAtribuicao::factory()
            ->paraUsuarioUnidade($usuario->id, $this->unidade->id)
            ->create(['atribuicao' => 'LOTADO']);

        expect($this->repository->agenteEstaLotadoOuVinculadoNaUnidade($usuario->id, $this->unidade->id))->toBeTrue();
    });

    test('retorna true para vínculo COLABORADOR na unidade', function () {
        $usuario = agenteComNivel(PerfilEnum::PARTICIPANTE->value);
        UnidadeIntegranteAtribuicao::factory()
            ->paraUsuarioUnidade($usuario->id, $this->unidade->id)
            ->create(['atribuicao' => 'COLABORADOR']);

        expect($this->repository->agenteEstaLotadoOuVinculadoNaUnidade($usuario->id, $this->unidade->id))->toBeTrue();
    });

    test('retorna false para atribuição que não é lotação/vinculação', function () {
        $usuario = agenteComNivel(PerfilEnum::PARTICIPANTE->value);
        UnidadeIntegranteAtribuicao::factory()
            ->paraUsuarioUnidade($usuario->id, $this->unidade->id)
            ->create(['atribuicao' => 'GESTOR']);

        expect($this->repository->agenteEstaLotadoOuVinculadoNaUnidade($usuario->id, $this->unidade->id))->toBeFalse();
    });

    test('retorna false quando o vínculo é em outra unidade', function () {
        $usuario = agenteComNivel(PerfilEnum::PARTICIPANTE->value);
        UnidadeIntegranteAtribuicao::factory()
            ->paraUsuarioUnidade($usuario->id, $this->outraUnidade->id)
            ->create(['atribuicao' => 'LOTADO']);

        expect($this->repository->agenteEstaLotadoOuVinculadoNaUnidade($usuario->id, $this->unidade->id))->toBeFalse();
    });

    test('retorna false para usuário inexistente', function () {
        expect($this->repository->agenteEstaLotadoOuVinculadoNaUnidade('00000000-0000-0000-0000-000000000000', $this->unidade->id))->toBeFalse();
    });

    test('não aplica o filtro de perfil Consulta (comportamento pré-existente preservado)', function () {
        $usuario = agenteComNivel(PerfilEnum::CONSULTA->value);
        UnidadeIntegranteAtribuicao::factory()
            ->paraUsuarioUnidade($usuario->id, $this->unidade->id)
            ->create(['atribuicao' => 'LOTADO']);

        expect($this->repository->agenteEstaLotadoOuVinculadoNaUnidade($usuario->id, $this->unidade->id))->toBeTrue();
    });
});
