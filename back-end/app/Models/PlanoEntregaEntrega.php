<?php

namespace App\Models;

use App\Casts\AsJson;
use App\Contracts\HasStatusHistory;
use App\Models\ModelBase;
use App\Models\PlanoEntregaEntregaObjetivo;
use App\Models\PlanoEntregaEntregaProcesso;
use App\Models\PlanoEntregaEntregaVinculo;
use App\Models\PlanoTrabalhoEntrega;
use App\Models\PlanoEntrega;
use App\Models\Entrega;
use App\Models\Unidade;
use App\Models\Usuario;
use App\Models\Reacao;
use App\Repository\AcompanhamentoEspecial\Contracts\AcompanhamentoEspecialWriteRepositoryContract;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $numero
 * @property PlanoEntrega $planoEntrega
 * @property Entrega|null $entrega
 * @property Unidade $unidade
 * @property Usuario|null $pontoFocal
 * @property PlanoEntregaEntrega|null $entregaPai
 * @property Collection|PlanoEntregaEntregaObjetivo[] $objetivos
 * @property Collection|PlanoEntregaEntregaProcesso[] $processos
 * @property Collection|PlanoEntregaEntregaVinculo[] $vinculosEntregas
 * @property Collection|PlanoEntregaEntregaProgresso[] $progressos
 */
class PlanoEntregaEntrega extends ModelBase implements HasStatusHistory
{
  protected $table = 'planos_entregas_entregas';
  protected $filhos;

  protected $with = [];

  /** #2499: histórico da situação da entrega registrado via StatusService. */
  public function getStatusFkColumn(): string
  {
    return 'plano_entrega_entrega_id';
  }

  public function getStatusColumn(): string
  {
    return 'situacao';
  }

  public $fillable = [ /* TYPE; NULL?; DEFAULT?; */ // COMMENT
    'data_inicio', /* datetime; NOT NULL; */ // Data inicial da entrega
    'data_fim', /* datetime; */ // Data final da entrega
    'iniciar_automaticamente', /* tinyint; NOT NULL; DEFAULT: 0; */ // Se a entrega deve ser iniciada automaticamente na data prevista
    'descricao', /* varchar(256); NOT NULL; */ // Título (nome curto) da entrega
    'homologado', /* tinyint; NOT NULL; */ // Se a entrega foi ou não homologada
    'situacao', /* enum; NOT NULL; DEFAULT: 'INCLUIDA'; */ // #2499 RN01 - Situação principal no ciclo de vida
    'situacao_anterior_finalizacao', /* enum; NULL; */ // #2499 RN57/RN63-64 - Situação antes da finalização
    'iniciada_em', /* timestamp; NULL; */ // #2499 RN46 - Início efetivo
    'finalizada_em', /* timestamp; NULL; */ // #2499 RN58 - Finalização efetiva
    'meta', /* json; NOT NULL; */ // Meta para a entrega
    'realizado', /* json; */ // Valor realizado da entrega
    'progresso_inicio', /* json; */ // #2486 RN24-C: progresso acumulado ao início do plano (mesma unidade da meta)
    'destinatario', /* varchar(255); */ // Destinatário da entrega
    'progresso_esperado', /* decimal(5,2); DEFAULT: '0.00'; */ // Percentual esperado de progresso do Plano de Entregas
    'progresso_realizado', /* decimal(5,2); DEFAULT: '0.00'; */ // Percentual realizado de progresso do Plano de Entregas
    'unidade_id', /* char(36); NOT NULL; */
    'ponto_focal_id', /* char(36); NULL; */ // Participante responsável (Ponto Focal) pela entrega
    'plano_entrega_id', /* char(36); NOT NULL; */
    'entrega_id', /* char(36); */
    'etiquetas', /* json; */ // Etiquetas da entrega
    'checklist', /* json; */ // Checklist da entrega
    'descricao_meta', /* longtext */ // Descrição da meta da entrega
    'descricao_entrega', /* longtext */ // Descrição (texto longo) da entrega
    'repeticao_ativa', /* tinyint; NOT NULL; DEFAULT: 0; */ // Se a meta deve ser repetida periodicamente
    'repeticao_valor', /* int unsigned; NULL; */ // Valor numérico do intervalo de repetição
    'repeticao_unidade', /* varchar(10); NULL; */ // Unidade de medida: DIA, SEMANA, MES
    //'deleted_at', /* timestamp; */
  ];

  public $fillable_changes = ['objetivos', 'processos', 'comentarios', 'reacoes', 'produtos'];

  // Casting
  protected $casts = [
    'meta' => AsJson::class,
    'realizado' => AsJson::class,
    'progresso_inicio' => AsJson::class,
    'checklist' => AsJson::class,
    'etiquetas' => AsJson::class,
    'situacao' => \App\Enums\EntregaSituacao::class,
    'situacao_anterior_finalizacao' => \App\Enums\EntregaSituacao::class,
    'iniciada_em' => 'datetime',
    'finalizada_em' => 'datetime',
  ];

  public $delete_cascade = ['comentarios', 'reacoes', 'progressos', 'produtos'];

  protected static function booted(): void
  {
    static::deleting(function (self $entrega): void {
      app(AcompanhamentoEspecialWriteRepositoryContract::class)
        ->deleteMarcacoesDaEntrega($entrega->id);
    });
  }

  // HasMany
  public function progressos()
  {
    return $this->hasMany(PlanoEntregaEntregaProgresso::class, 'plano_entrega_entrega_id');
  }
  public function objetivos(): HasMany
  {
    return $this->hasMany(PlanoEntregaEntregaObjetivo::class, 'entrega_id');
  }  //ok
  public function processos(): HasMany
  {
    return $this->hasMany(PlanoEntregaEntregaProcesso::class, 'entrega_id');
  }  //ok
  public function comentarios()
  {
    return $this->hasMany(Comentario::class);
  }
  public function entregasPlanoTrabalho()
  {
    return $this->hasMany(PlanoTrabalhoEntrega::class);
  }
  public function reacoes()
  {
    return $this->hasMany(Reacao::class);
  }
  // Belongs
  public function planoEntrega(): BelongsTo
  {
    return $this->belongsTo(PlanoEntrega::class);
  }
  public function entrega(): BelongsTo
  {
    return $this->belongsTo(Entrega::class);
  }      //nullable
  public function unidade(): BelongsTo
  {
    return $this->belongsTo(Unidade::class, 'unidade_id');
  }
  public function pontoFocal(): \Illuminate\Database\Eloquent\Relations\BelongsTo
  {
    return $this->belongsTo(Usuario::class, 'ponto_focal_id');
  }        //nullable

  public function statusHistorico(): \Illuminate\Database\Eloquent\Relations\HasMany
  {
    return $this->hasMany(StatusJustificativa::class, 'plano_entrega_entrega_id');
  }

  /**
   * Rows da tabela de vínculos onde esta entrega é a vinculada (entrega_vinculada_id) —
   * as entregas que apontam para ela (hierarquia: filhas; #2495: donas ad-hoc).
   */
  public function vinculosComoVinculada(): HasMany
  {
    return $this->hasMany(PlanoEntregaEntregaVinculo::class, 'entrega_vinculada_id');
  }

  /** #2495: vínculos desta entrega com entregas de unidades superiores/subordinadas. */
  public function vinculosEntregas(): HasMany
  {
    return $this->hasMany(PlanoEntregaEntregaVinculo::class, 'entrega_id');
  }

  public function produtos()
  {
    return $this->hasMany(PlanoEntregaEntregaProduto::class, 'entrega_id');
  }

  public function setPontoFocalIdAttribute($value)
  {
    $this->attributes['ponto_focal_id'] = empty($value) ? null : $value;
  }
}
