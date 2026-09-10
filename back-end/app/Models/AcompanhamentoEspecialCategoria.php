<?php

declare(strict_types=1);

namespace App\Models;

/**
 * @property string $id
 * @property string $usuario_id
 * @property string $nome
 * @property string $cor
 */
class AcompanhamentoEspecialCategoria extends ModelBase
{
    protected $table = 'acompanhamento_especial_categorias';

    public $fillable = [
        'usuario_id',
        'nome',
        'cor',
    ];

    public function usuario(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Usuario::class);
    }

    public function entregas(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(AcompanhamentoEspecialEntrega::class, 'categoria_id');
    }
}
