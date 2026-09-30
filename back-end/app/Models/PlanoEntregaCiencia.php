<?php

namespace App\Models;

use App\Models\ModelBase;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * #2461 RN28-RN31: Pendência de Ciência de alterações em Plano de Entregas Em Execução.
 *
 * Aponta para o registro de auditoria (audits.id) da edição, permitindo à chefia da
 * unidade imediatamente superior CONFIRMAR (dar ciência) ou REVERTER a alteração.
 *
 * @property string $plano_entrega_id
 * @property int $audit_id
 * @property string $unidade_id
 * @property string|null $usuario_ciente_id
 * @property \DateTime|null $confirmado_at
 * @property-read PlanoEntrega $planoEntrega
 * @property-read Unidade $unidade
 * @property-read Usuario|null $usuarioCiente
 * @property-read Audit $audit
 */
class PlanoEntregaCiencia extends ModelBase
{
    protected $table = 'planos_entregas_ciencias';

    public $fillable = [
        'plano_entrega_id',
        'audit_id',
        'unidade_id',
        'usuario_ciente_id',
        'confirmado_at',
    ];

    protected $casts = [
        'confirmado_at' => 'datetime',
        'audit_id' => 'integer',
    ];

    public function isPendente(): bool
    {
        return $this->confirmado_at === null;
    }

    public function planoEntrega(): BelongsTo
    {
        return $this->belongsTo(PlanoEntrega::class);
    }

    public function unidade(): BelongsTo
    {
        return $this->belongsTo(Unidade::class);
    }

    public function usuarioCiente(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_ciente_id');
    }

    public function audit(): BelongsTo
    {
        return $this->belongsTo(Audit::class, 'audit_id');
    }
}
