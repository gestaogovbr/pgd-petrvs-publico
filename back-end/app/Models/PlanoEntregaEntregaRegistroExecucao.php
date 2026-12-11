<?php

namespace App\Models;

use Carbon\Carbon;

/**
 * @property string $plano_entrega_entrega_id
 * @property string $usuario_id
 * @property Carbon $periodo_inicio
 * @property Carbon $periodo_fim
 * @property string $realizado_periodo
 * @property string $acumulado
 * @property string|null $detalhamento
 * @property PlanoEntregaEntrega $planoEntregaEntrega
 * @property Usuario|null $usuario
 */
class PlanoEntregaEntregaRegistroExecucao extends ModelBase
{
    protected $table = 'planos_entregas_entregas_registros_execucao';

    protected $with = [];

    public $fillable = [ /* TYPE; NULL?; DEFAULT?; */ // COMMENT
        'plano_entrega_entrega_id', /* char(36); NOT NULL; */
        'usuario_id', /* char(36); NOT NULL; */
        'periodo_inicio', /* date; NOT NULL; */ // Data inicial do período do registro
        'periodo_fim', /* date; NOT NULL; */ // Data final do período do registro
        'realizado_periodo', /* decimal(12,2); NOT NULL; */ // Valor realizado no período (aceita negativo)
        'acumulado', /* decimal(12,2); NOT NULL; */ // Valor acumulado até o período (aceita negativo)
        'detalhamento', /* text; NULL?; */ // Detalhamento do que foi realizado no período
    ];

    public $fillable_changes = [];

    public $delete_cascade = [];

    protected $casts = [
        'periodo_inicio' => 'date',
        'periodo_fim' => 'date',
        'realizado_periodo' => 'decimal:2',
        'acumulado' => 'decimal:2',
    ];

    public function usuario()
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }

    public function planoEntregaEntrega()
    {
        return $this->belongsTo(PlanoEntregaEntrega::class, 'plano_entrega_entrega_id');
    }
}
