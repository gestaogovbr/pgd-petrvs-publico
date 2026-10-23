<?php

declare(strict_types=1);

use App\Models\Entrega;
use App\Models\PlanoEntrega;
use App\Models\PlanoEntregaEntrega;
use App\Models\Unidade;
use App\Repository\PlanoEntregaEntrega\Contracts\PlanoEntregaEntregaWriteRepositoryContract;
use Illuminate\Support\Facades\Schema;

describe('EloquentPlanoEntregaEntregaWriteRepository — eager load de unidade', function () {
    beforeEach(function () {
        // A exclusão da Entrega dispara o hook deleting (marcações de acompanhamento
        // especial); garante a tabela no schema de teste.
        if (! Schema::connection('tenant')->hasTable('acompanhamento_especial_entregas')) {
            $this->artisan('migrate', [
                '--path' => 'database/migrations/tenant/2026_09_09_000000_create_acompanhamento_especial_tables.php',
                '--database' => 'tenant',
                '--force' => true,
            ]);
        }

        $this->repository = app(PlanoEntregaEntregaWriteRepositoryContract::class);
        $this->unidade = Unidade::factory()->create();
        $this->plano = PlanoEntrega::factory()->create(['unidade_id' => $this->unidade->id]);
        $this->catalogo = Entrega::factory()->create(['unidade_id' => $this->unidade->id]);
    });

    it('create retorna a entrega com a unidade já carregada', function () {
        $entrega = $this->repository->create([
            'plano_entrega_id' => $this->plano->id,
            'unidade_id' => $this->unidade->id,
            'entrega_id' => $this->catalogo->id,
            'descricao' => 'Entrega teste',
            'descricao_entrega' => 'Título',
            'descricao_meta' => 'Meta',
            'data_inicio' => '2026-01-01',
            'data_fim' => '2026-06-30',
            'meta' => ['quantitativo' => 10],
            'realizado' => ['quantitativo' => 0],
        ]);

        expect($entrega->relationLoaded('unidade'))->toBeTrue()
            ->and($entrega->unidade->id)->toBe($this->unidade->id);
    });

    it('update retorna a entrega com a unidade já carregada', function () {
        $entrega = PlanoEntregaEntrega::factory()->create([
            'plano_entrega_id' => $this->plano->id,
            'unidade_id' => $this->unidade->id,
            'entrega_id' => $this->catalogo->id,
        ]);

        $atualizada = $this->repository->update($entrega->id, ['descricao' => 'Editada']);

        expect($atualizada)->not->toBeNull()
            ->and($atualizada->relationLoaded('unidade'))->toBeTrue()
            ->and($atualizada->unidade->id)->toBe($this->unidade->id)
            ->and($atualizada->descricao)->toBe('Editada');
    });

    it('update retorna null quando a entrega não existe', function () {
        expect($this->repository->update('00000000-0000-0000-0000-000000000000', ['descricao' => 'x']))->toBeNull();
    });

    it('deleteComDependencias faz soft delete da entrega (RN71/RN72)', function () {
        $entrega = PlanoEntregaEntrega::factory()->create([
            'plano_entrega_id' => $this->plano->id,
            'unidade_id' => $this->unidade->id,
            'entrega_id' => $this->catalogo->id,
        ]);

        $this->repository->deleteComDependencias($entrega);

        $this->assertSoftDeleted('planos_entregas_entregas', ['id' => $entrega->id]);
    });
});
