<?php

namespace App\Models;

use App\Models\ModelBase;
use App\Models\Perfil;
use App\Models\TipoCapacidade;
use App\Cache\PerfilCache;
use App\Traits\InvalidatesPerfilCache;

class Capacidade extends ModelBase
{
  use InvalidatesPerfilCache;

  public function invalidarCachePerfil(): void
  {
    if ($this->perfil_id !== null) {
      PerfilCache::forgetCapacidades($this->perfil_id);
    }
    if ($this->wasChanged('perfil_id') && $this->getOriginal('perfil_id') !== null) {
      PerfilCache::forgetCapacidades($this->getOriginal('perfil_id'));
    }
  }

  protected $table = 'capacidades';

  protected $with = [];

  public $fillable = [ /* TYPE; NULL?; DEFAULT?; */ // COMMENT
    'id', /* char(36); NOT NULL; */
    'perfil_id', /* char(36); */
    'tipo_capacidade_id', /* char(36); NOT NULL; */
    //'deleted_at', /* timestamp; */
  ];

  // Belongs
  public function perfil()
  {
    return $this->belongsTo(Perfil::class);
  }      //nullable
  public function tipoCapacidade()
  {
    return $this->belongsTo(TipoCapacidade::class);
  }
}
