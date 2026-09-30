<?php

namespace Database\Factories;

use App\Models\Audit;
use App\Models\PlanoEntrega;
use App\Models\PlanoEntregaCiencia;
use App\Models\Unidade;
use Illuminate\Database\Eloquent\Factories\Factory;

class PlanoEntregaCienciaFactory extends Factory
{
    protected $model = PlanoEntregaCiencia::class;

    public function definition(): array
    {
        $planoEntrega = PlanoEntrega::factory()->create();

        $audit = Audit::create([
            'event' => 'updated',
            'auditable_type' => PlanoEntrega::class,
            'auditable_id' => $planoEntrega->id,
            'old_values' => ['nome' => 'Nome anterior'],
            'new_values' => ['nome' => 'Nome novo'],
        ]);

        return [
            'id' => $this->faker->uuid(),
            'plano_entrega_id' => $planoEntrega->id,
            'audit_id' => $audit->id,
            'unidade_id' => $planoEntrega->unidade_id,
            'usuario_ciente_id' => null,
            'confirmado_at' => null,
        ];
    }

    public function paraUnidade(string $unidadeId): static
    {
        return $this->state(['unidade_id' => $unidadeId]);
    }

    public function confirmada(string $usuarioId): static
    {
        return $this->state([
            'usuario_ciente_id' => $usuarioId,
            'confirmado_at' => now(),
        ]);
    }
}
