<?php

namespace App\Models;

use App\Casts\AsJson;
use App\Models\ModelBase;
use App\Models\Usuario;
use App\Models\TipoAvaliacao;
use App\Models\AvaliacaoEntregaChecklist;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Avaliacao extends ModelBase
{
  protected $table = 'avaliacoes';

  protected $with = [];

  public $fillable = [ /* TYPE; NULL?; DEFAULT?; */ // COMMENT
    'nota', /* json; NOT NULL; */ // Nota da avaliação
    'justificativa', /* text; */ // Comentário referente à avaliação, pelo avaliador
    'tipo_avaliacao_id', /* char(36); NOT NULL; */
    'data_avaliacao', /* datetime; NOT NULL; */ // Data e hora da avaliação
    'justificativas', /* json; NOT NULL; DEFAULT: 'json_array()'; */ // Justificativas
    'avaliador_id', /* char(36); NOT NULL; */
    'plano_trabalho_consolidacao_id', /* char(36); */
    'plano_entrega_id', /* char(36); */
    'tipo_avaliacao_id', /* char(36); NOT NULL; */
    'tipo_avaliacao_nota_id', /* char(36); NOT NULL; */
    'recurso', /* text; */ // Recurso contra a nota atribuída, pelo avaliado
    'data_recurso', /* datetime; */ // Data do recurso
    'cancelada_em', /* datetime; */ // Data e hora do cancelamento da avaliação (RN68.IV)
    'cancelada_por_id', /* char(36); */ // Usuário responsável pelo cancelamento (RN68.IV)
    'justificativa_cancelamento', /* text; */ // Justificativa do cancelamento (RN68.III)
    //'deleted_at', /* timestamp; */
  ];

  public $delete_cascade = [
    "entregas_checklist"
  ];

  public $fillable_relations = [
    "entregas_checklist"
  ];

  // Casting
  protected $casts = [
    'nota' => AsJson::class,
    'justificativas' => AsJson::class,
  ];

  // Has
  public function entregasChecklist(): HasMany
  {
    return $this->hasMany(AvaliacaoEntregaChecklist::class);
  }
  // Belongs
  public function avaliador(): BelongsTo
  {
    return $this->belongsTo(Usuario::class);
  }

  public function canceladaPor(): BelongsTo
  {
    return $this->belongsTo(Usuario::class, 'cancelada_por_id');
  }
  public function tipoAvaliacao(): BelongsTo
  {
    return $this->belongsTo(TipoAvaliacao::class);
  }

  public function tipoAvaliacaoNota(): BelongsTo
  {
    return $this->belongsTo(TipoAvaliacaoNota::class);
  }

  public function planoEntrega(): BelongsTo
  {
    return $this->belongsTo(PlanoEntrega::class);
  }
  public function planoTrabalhoConsolidacao(): BelongsTo
  {
    return $this->belongsTo(PlanoTrabalhoConsolidacao::class);
  }

  public function isFromConsolidacao(): bool
  {
    return !empty($this->plano_trabalho_consolidacao_id);
  }

  public function isFromPlanoEntrega(): bool
  {
    return !empty($this->plano_entrega_id);
  }

  /** #2498 RN68.II: avaliação invalidada por cancelamento, preservada no histórico. */
  public function isCancelada(): bool
  {
    return !empty($this->cancelada_em);
  }
}
