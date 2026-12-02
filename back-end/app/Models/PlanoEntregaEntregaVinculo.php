<?php

namespace App\Models;

use App\Models\ModelBase;
use App\Models\PlanoEntregaEntrega;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * #2495: vínculo entre uma Entrega e outra Entrega de unidade superior/subordinada.
 *
 * @property string $entrega_id
 * @property string $entrega_vinculada_id
 * @property-read PlanoEntregaEntrega|null $entrega
 * @property-read PlanoEntregaEntrega|null $entregaVinculada
 */
class PlanoEntregaEntregaVinculo extends ModelBase
{
  protected $table = 'planos_entregas_entregas_vinculos';

  protected $with = [];

  public $fillable = [ /* TYPE; NULL?; DEFAULT?; */ // COMMENT
    'entrega_id', /* char(36); NOT NULL; */
    'entrega_vinculada_id', /* char(36); NOT NULL; */
    'direcao', /* varchar(20); NULL; */ // SUPERIOR, SUBORDINADA, MESMA_UNIDADE, INDEFINIDA
    //'deleted_at', /* timestamp; */
  ];

  public $fillable_changes = [];

  public $delete_cascade = [];

  // Belongs
  public function entrega(): BelongsTo
  {
    return $this->belongsTo(PlanoEntregaEntrega::class, 'entrega_id');
  }

  public function entregaVinculada(): BelongsTo
  {
    return $this->belongsTo(PlanoEntregaEntrega::class, 'entrega_vinculada_id');
  }
}
