<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * #2461 RN45/RN46: marcação individual de uma Entrega para Acompanhamento
 * Especial por um usuário (pivô usuário × entrega).
 */
class PlanoEntregaEntregaAcompanhamento extends ModelBase
{
    protected $table = 'plano_entrega_entrega_acompanhamentos';

    protected $with = [];

    public $fillable = [
        'usuario_id',
        'plano_entrega_entrega_id',
    ];

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class);
    }

    public function planoEntregaEntrega(): BelongsTo
    {
        return $this->belongsTo(PlanoEntregaEntrega::class);
    }
}
