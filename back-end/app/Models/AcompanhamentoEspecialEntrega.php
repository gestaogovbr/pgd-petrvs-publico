<?php

declare(strict_types=1);

namespace App\Models;

/**
 * @property string $id
 * @property string $usuario_id
 * @property string $plano_entrega_entrega_id
 * @property string|null $categoria_id
 * @property bool $marcado
 * @property PlanoEntregaEntrega|null $entrega
 * @property AcompanhamentoEspecialCategoria|null $categoria
 */
class AcompanhamentoEspecialEntrega extends ModelBase
{
    protected $table = 'acompanhamento_especial_entregas';

    public $fillable = [
        'usuario_id',
        'plano_entrega_entrega_id',
        'categoria_id',
        'marcado',
    ];

    protected $casts = [
        'marcado' => 'boolean',
    ];

    /**
     * SoftDeletes herdado de ModelBase fica desabilitado: a tabela não possui deleted_at.
     */
    public static function bootSoftDeletes(): void
    {
    }

    /**
     * SoftDeletes herdado de ModelBase fica desabilitado: a tabela não possui deleted_at.
     */
    public function initializeSoftDeletes(): void
    {
    }

    protected function performDeleteOnModel()
    {
        $query = $this->setKeysForSaveQuery($this->newModelQuery());
        $this->exists = false;

        return $query->getQuery()->delete();
    }

    public function usuario(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Usuario::class);
    }

    public function entrega(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(PlanoEntregaEntrega::class, 'plano_entrega_entrega_id');
    }

    public function categoria(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(AcompanhamentoEspecialCategoria::class, 'categoria_id');
    }
}
