<?php

namespace App\Models;

use App\Enums\StatusEnum;
use App\Contracts\HasStatusHistory;
use App\Contracts\HasOwnership;
use App\Models\Concerns\DefaultStatusColumn;
use App\Models\ModelBase;
use App\Models\Unidade;
use App\Models\Usuario;
use App\Models\PlanoTrabalho;
use App\Models\Programa;
use App\Models\Planejamento;
use App\Models\CadeiaValor;
use App\Models\PlanoEntregaEntrega;
use App\Traits\PreencheCodUnidadeAutorizadora;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property string $nome
 * @property string $planejamento_id
 * @property string $cadeia_valor_id
 * @property string $unidade_id
 * @property string $plano_entrega_id
 * @property string $programa_id
 * @property string $criacao_usuario_id
 * @property \DateTime $data_inicio
 * @property \DateTime|null $data_fim
 * @property \DateTime|null $data_arquivamento
 * @property \DateTime|null $avaliado_at
 * @property Carbon|null $data_agendamento_envio
 * @property Carbon|null $data_envio_api_pgd
 * @property Carbon|null $data_tentativa_envio
 * @property Carbon|null $data_conclusao_envio
 * @property string|null $log_envio
 * @property string|null $cod_unidade_autorizadora
 * @property int $versao_tela
 * @property-read Unidade $unidade
 * @property-read Programa $programa
 * @property-read Usuario $criacaoUsuario
 * @property-read Planejamento|null $planejamento
 * @property-read CadeiaValor|null $cadeiaValor
 * @property-read PlanoEntrega|null $planoEntregaPai
 *
 * Campos computados do contrato de listagem (preenchidos em runtime pelo enriquecimento
 * gerencial e por withCount; não são colunas da tabela).
 * @property int $entregas_count
 * @property int $planos_trabalho_count
 * @property float $esforco_planejado
 * @property float $esforco_realizado
 * @property int $participantes_da_unidade
 * @property int $participantes_de_outras_unidades
 */
class PlanoEntrega extends ModelBase implements HasStatusHistory, HasOwnership
{
    use DefaultStatusColumn, PreencheCodUnidadeAutorizadora;

    public function getStatusFkColumn(): string
    {
        return 'plano_entrega_id';
    }

    /**
     * @return string[]
     */
    public function getOwnerIds(): array
    {
        return array_filter([$this->criacao_usuario_id]);
    }
    protected $table = 'planos_entregas';

    protected $with = [];

    public $fillable = [ /* TYPE; NULL?; DEFAULT?; */ // COMMENT
        'nome', /* varchar(256); NOT NULL; */ // Nome do plano de entregas
        'planejamento_id', /* char(36); */
        'cadeia_valor_id', /* char(36); */
        'unidade_id', /* char(36); NOT NULL; */
        'plano_entrega_id', /* char(36); */
        'data_arquivamento', /* datetime; */ // Data de arquivamento do plano de entregas
        'programa_id', /* char(36); NOT NULL; */
        'criacao_usuario_id', /* char(36); NOT NULL; */
        //'status', /* enum('INCLUIDO','HOMOLOGANDO','ATIVO','CONCLUIDO','AVALIADO','SUSPENSO','CANCELADO'); */// Status atual do plano de entregas
        'data_inicio', /* datetime; NOT NULL; */ // Data inicial do plano de entregas
        'data_fim', /* datetime; */ // Data final do plano de entregas
        'avaliado_at', /* date; data em que o plano teve o status trasicionado para AVALIADO */
        'avaliacao_id', /* char(36); avaliação vigente vinculada ao plano (#2461/#2498) */
        //'deleted_at', /* timestamp; */
        //'numero', /* int; NOT NULL; */// Número do plano de entrega (Gerado pelo sistema)
        'cod_unidade_autorizadora',
        'versao_tela', /* unsigned tinyint; DEFAULT 1; */ // Versão da tela em que o plano foi criado
    ];

    public const STATUSES = [
        'INCLUIDO' => 'Incluído',
        'HOMOLOGANDO' => 'Aguardando homologação',
        'ATIVO' => 'Em execução',
        'CONCLUIDO' => 'Concluído',
        'AVALIADO' => 'Avaliado',
        'SUSPENSO' => 'Suspenso',
        'CANCELADO' => 'Cancelado'
    ];

    public const DATA_MUDANCA_REGRA_PE = '2026-01-12';

    public const STATUSES_PENDENTES = [
        'INCLUIDO', 'HOMOLOGANDO', 'ATIVO', 'CONCLUIDO'
    ];

    public $fillable_changes = ["entregas"];

    public $delete_cascade = [];

    protected $casts = [
        'data_agendamento_envio' => 'datetime',
        'data_tentativa_envio' => 'datetime',
        'data_envio_api_pgd' => 'datetime',
    ];

    protected static function booted()
    {
        static::creating(function ($planoEntrega) {
            $planoEntrega->numero = app(\App\Services\TenantSequenceService::class)->nextNumber(\App\Enums\SequenceType::PLANO_ENTREGA);
        });

        static::updating(function (PlanoEntrega $planoEntrega) {
            if ($planoEntrega->isDirty('status') && $planoEntrega->status === StatusEnum::AVALIADO->value) {
                $planoEntrega->avaliado_at = now();
            }
        });
    }

    // Has
    public function statusHistorico(): HasMany
    {
        return $this->hasMany(StatusJustificativa::class, "plano_entrega_id");
    }

    public function latestStatus(): HasOne
    {
        return $this->hasOne(StatusJustificativa::class, "plano_entrega_id")->latestOfMany();
    }

    public function entregas(): HasMany
    {
        return $this->hasMany(PlanoEntregaEntrega::class);
    }

    public function planosEntrega(): HasMany
    {
        return $this->hasMany(PlanoEntrega::class);
    }

    public function planosTrabalho(): HasMany
    {
        return $this->hasMany(PlanoTrabalho::class);
    }

    public function avaliacoes(): HasMany
    {
        return $this->hasMany(Avaliacao::class, 'plano_entrega_id');
    }

    // Belongs
    public function unidade(): BelongsTo
    {
        return $this->belongsTo(Unidade::class);
    }

    public function programa(): BelongsTo
    {
        return $this->belongsTo(Programa::class);
    }

    public function criacaoUsuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'criacao_usuario_id');
    }

    public function criador(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'criacao_usuario_id');
    }

    public function planejamento(): BelongsTo
    {
        return $this->belongsTo(Planejamento::class);
    }

    public function cadeiaValor(): BelongsTo
    {
        return $this->belongsTo(CadeiaValor::class);
    }

    public function planoEntregaSuperior(): BelongsTo
    {
        return $this->belongsTo(PlanoEntrega::class, 'plano_entrega_id');
    }

    public function avaliacao(): BelongsTo
    {
        return $this->belongsTo(Avaliacao::class);
    }

    public function getAuditRelations(): array
    {
        return [
            [
                'model' => \App\Models\PlanoEntregaEntrega::class,
                'foreign_key' => 'plano_entrega_id',
            ],
            [
                'model' => \App\Models\StatusJustificativa::class,
                'foreign_key' => 'plano_entrega_id',
            ],
            [
                'model' => \App\Models\Avaliacao::class,
                'foreign_key' => 'plano_entrega_id',
            ],
            [
                'model' => \App\Models\CadeiaValor::class,
                'foreign_key' => 'id',
                'via' => [
                    'model' => \App\Models\PlanoEntrega::class,
                    'foreign_key' => 'id', // chave primária do próprio PlanoEntrega
                    'local_key' => 'cadeia_valor_id', // coluna que guarda o vínculo
                ]
            ],
            [
                'model' => \App\Models\Planejamento::class,
                'foreign_key' => 'id',
                'via' => [
                    'model' => \App\Models\PlanoEntrega::class,
                    'foreign_key' => 'id',
                    'local_key' => 'planejamento_id',
                ]
            ],
        ];
    }

    /** Plano criado pelas telas v1 (versao_tela = 1), que possui dados legados não tratados pela v2. */
    public function isCriadoNaV1(): bool
    {
        return (int) $this->versao_tela === 1;
    }

    public function identificacaoEnvio(): string
    {
        return 'PE #'.$this->numero;
    }

    public function isEmStatusParaEnvio() {
        if ($this->status instanceof \App\Enums\StatusEnum) {
            $status = $this->status->value;
        } else{
            $status = (string)$this->status;
        }

        return in_array($status, StatusEnum::permitemEnvioPlanoEntrega(), true);
    }
}
