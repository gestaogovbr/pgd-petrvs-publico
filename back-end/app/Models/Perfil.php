<?php

namespace App\Models;

use App\Models\ModelBase;
use App\Models\Usuario;
use App\Models\Capacidade;
use App\Cache\PerfilCache;
use BackedEnum;
use App\Traits\InvalidatesPerfilCache;

class Perfil extends ModelBase
{
  use InvalidatesPerfilCache;

  public function invalidarCachePerfil(): void
  {
    PerfilCache::forgetPerfil($this->id, $this->nivelComoInt($this->nivel));
    if ($this->wasChanged('nivel')) {
      PerfilCache::forgetPerfil($this->id, $this->nivelComoInt($this->getOriginal('nivel')));
    }
  }

  private function nivelComoInt(mixed $nivel): int
  {
    return $nivel instanceof BackedEnum ? (int) $nivel->value : (int) $nivel;
  }

  protected $table = 'perfis';

  protected $with = [];

  public $fillable = [ /* TYPE; NULL?; DEFAULT?; */ // COMMENT
    'id', /* char(36); NOT NULL; */
    'nivel', /* int; NOT NULL; */ // Evita que usuários de nível inferior atribuam perfis de nível superior
    'nome', /* varchar(256); NOT NULL; */ // Nome do perfil
    'descricao', /* text; NOT NULL; */ // Descrição do perfil
    //'deleted_at', /* timestamp; */
  ];

  public $fillable_changes = [
    'capacidades'
  ];

  public $delete_cascade = ['capacidades'];

  // Has
  public function usuarios()
  {
    return $this->hasMany(Usuario::class);
  }
  public function capacidades(): \Illuminate\Database\Eloquent\Relations\HasMany
  {
    return $this->hasMany(Capacidade::class);
  }
}
