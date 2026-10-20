<?php

namespace App\Models;

use App\Models\ModelBase;
use App\Models\PlanoEntrega;
use App\Models\PlanoEntregaEntrega;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * #2461: contribuição planejada pela chefia de um participante em uma entrega do
 * Plano de Entregas (célula da matriz Entrega × Participante).
 *
 * @property float $percentual
 * @property-read PlanoEntrega|null $planoEntrega
 * @property-read PlanoEntregaEntrega|null $entrega
 * @property-read Usuario|null $usuario
 */
class PlanoEntregaContribuicao extends ModelBase
{
  protected $table = 'planos_entregas_contribuicoes';

  protected $with = [];

  public $fillable = [ /* TYPE; NULL?; DEFAULT?; */ // COMMENT
    'percentual', /* decimal(6,2); NOT NULL; */ // Percentual de contribuição planejado
    'plano_entrega_id', /* char(36); NOT NULL; */
    'plano_entrega_entrega_id', /* char(36); NOT NULL; */
    'usuario_id', /* char(36); NOT NULL; */
    //'deleted_at', /* timestamp; */
  ];

  public $fillable_changes = [];

  public $delete_cascade = [];

  protected $casts = [
    'percentual' => 'float',
  ];

  // Belongs
  public function planoEntrega(): BelongsTo
  {
    return $this->belongsTo(PlanoEntrega::class, 'plano_entrega_id');
  }
  public function entrega(): BelongsTo
  {
    return $this->belongsTo(PlanoEntregaEntrega::class, 'plano_entrega_entrega_id');
  }
  public function usuario(): BelongsTo
  {
    return $this->belongsTo(Usuario::class, 'usuario_id');
  }
}
