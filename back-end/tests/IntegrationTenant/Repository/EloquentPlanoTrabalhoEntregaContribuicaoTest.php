<?php

declare(strict_types=1);

use App\Models\PlanoEntrega;
use App\Models\PlanoEntregaEntrega;
use App\Models\PlanoTrabalho;
use App\Models\PlanoTrabalhoEntrega;
use App\Repository\PlanoTrabalhoEntregaRepository;

/**
 * RN68/RN69: a Entrega do Plano de Entregas não pode ser excluída quando possui
 * contribuições em Planos de Trabalho não-cancelados. Planos de Trabalho
 * cancelados são a ressalva da regra.
 */
describe('EloquentPlanoTrabalhoEntregaReadRepository::possuiContribuicaoEmPlanoNaoCancelado', function () {
    beforeEach(function () {
        $this->repository = app(PlanoTrabalhoEntregaRepository::class);
        $this->plano = PlanoEntrega::factory()->create();
        $this->entregaPE = PlanoEntregaEntrega::factory()->forPlanoEntrega($this->plano)->create();
    });

    it('retorna false quando não há contribuição alguma', function () {
        expect($this->repository->possuiContribuicaoEmPlanoNaoCancelado($this->entregaPE->id))->toBeFalse();
    });

    it('retorna true quando há contribuição em PT não-cancelado', function () {
        $pt = PlanoTrabalho::factory()->ativo()->create();
        PlanoTrabalhoEntrega::factory()->create([
            'plano_trabalho_id' => $pt->id,
            'plano_entrega_entrega_id' => $this->entregaPE->id,
        ]);

        expect($this->repository->possuiContribuicaoEmPlanoNaoCancelado($this->entregaPE->id))->toBeTrue();
    });

    it('retorna false quando a única contribuição está em PT cancelado (RN69)', function () {
        $pt = PlanoTrabalho::factory()->create(['status' => 'CANCELADO']);
        PlanoTrabalhoEntrega::factory()->create([
            'plano_trabalho_id' => $pt->id,
            'plano_entrega_entrega_id' => $this->entregaPE->id,
        ]);

        expect($this->repository->possuiContribuicaoEmPlanoNaoCancelado($this->entregaPE->id))->toBeFalse();
    });

    it('retorna true quando há contribuições em PT cancelado e em PT ativo', function () {
        $ptCancelado = PlanoTrabalho::factory()->create(['status' => 'CANCELADO']);
        PlanoTrabalhoEntrega::factory()->create([
            'plano_trabalho_id' => $ptCancelado->id,
            'plano_entrega_entrega_id' => $this->entregaPE->id,
        ]);

        $ptAtivo = PlanoTrabalho::factory()->ativo()->create();
        PlanoTrabalhoEntrega::factory()->create([
            'plano_trabalho_id' => $ptAtivo->id,
            'plano_entrega_entrega_id' => $this->entregaPE->id,
        ]);

        expect($this->repository->possuiContribuicaoEmPlanoNaoCancelado($this->entregaPE->id))->toBeTrue();
    });

    it('ignora contribuição soft-deleted', function () {
        $pt = PlanoTrabalho::factory()->ativo()->create();
        $contribuicao = PlanoTrabalhoEntrega::factory()->create([
            'plano_trabalho_id' => $pt->id,
            'plano_entrega_entrega_id' => $this->entregaPE->id,
        ]);
        $contribuicao->delete();

        expect($this->repository->possuiContribuicaoEmPlanoNaoCancelado($this->entregaPE->id))->toBeFalse();
    });
});
