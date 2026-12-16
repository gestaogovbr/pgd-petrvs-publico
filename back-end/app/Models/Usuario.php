<?php

namespace App\Models;

use App\Casts\AsJson;
use App\Enums\ParticipaPgd;
use App\Enums\PerfilEnum;
use App\Exceptions\ServerException;
use App\Models\Afastamento;
use App\Models\Anexo;
use App\Models\Atividade;
use App\Models\AtividadeTarefa;
use App\Models\Avaliacao;
use App\Models\Change;
use App\Models\Comentario;
use App\Models\Documento;
use App\Models\DocumentoAssinatura;
use App\Models\Entidade;
use App\Models\Favorito;
use App\Models\Integracao;
use App\Models\IntegracaoServidor;
use App\Models\Notificacao;
use App\Models\NotificacaoConfig;
use App\Models\NotificacaoDestinatario;
use App\Models\NotificacaoWhatsapp;
use App\Models\Perfil;
use App\Models\Relations\PerfilBelongsTo;
use App\Models\PlanoEntrega;
use App\Models\PlanoTrabalho;
use App\Models\PlanoTrabalhoConsolidacao;
use App\Models\ProgramaParticipante;
use App\Models\Projeto;
use App\Models\ProjetoHistorico;
use App\Models\ProjetoRecurso;
use App\Models\ProjetoTarefa;
use App\Models\StatusJustificativa;
use App\Models\UnidadeIntegrante;
use App\Models\UnidadeIntegranteAtribuicao;
use App\Services\UtilService;
use App\Support\ModalidadePgd;
use App\Contracts\HasStatusHistory;
use App\Models\Concerns\DefaultStatusColumn;
use App\Traits\AutoUuid;
use App\Traits\HasPermissions;
use App\Traits\MergeRelations;
use App\Traits\PreencheCodUnidadeAutorizadora;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use App\Models\Audit;
use App\Models\Unidade;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Lab404\Impersonate\Models\Impersonate;
use Laravel\Sanctum\HasApiTokens;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;
use Throwable;
use ReflectionObject;

class UsuarioConfig
{
    public $notificacoes;
}

/**
 * @property string $id
 * @property string $nome
 * @property string $email
 * @property string $cpf
 * @property string $matricula
 * @property string $apelido
 * @property string|null $nome_social
 * @property string $telefone
 * @property string $sexo
 * @property string $situacao_funcional
 * @property string $perfil_id
 * @property string|null $modalidade_pgd
 * @property Carbon|null $data_agendamento_envio
 * @property Carbon|null $data_envio_api_pgd
 * @property Carbon|null $data_tentativa_envio
 * @property Carbon|null $data_conclusao_envio
 * @property string|null $log_envio
 * @property string|null $cod_unidade_autorizadora
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\UnidadeIntegrante> $areasTrabalho
 * @property-read \App\Models\UnidadeIntegrante|null $lotacao
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Models\UnidadeIntegrante[] $lotacoes
 * @property-read \App\Models\Perfil|null $perfil
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\UnidadeIntegrante> $unidadesIntegrantes
 * @property-read \App\Models\PlanoTrabalho|null $ultimoPlanoTrabalho
 * @property-read \App\Models\DispensaPlanoTrabalho|null $dispensaPlanoTrabalho
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\PlanoTrabalho> $planosTrabalho
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Models\Unidade[] $unidades
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Models\UnidadeIntegrante[] $curadores
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Models\UnidadeIntegrante[] $colaboracoes
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Models\UnidadeIntegrante[] $gerenciasSubstitutas
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Models\UnidadeIntegrante[] $gerenciasDelegadas
 */
class Usuario extends Authenticatable implements AuditableContract, HasStatusHistory
{
    public const USUARIO_EXTERNO = 1;

    public function getStatusFkColumn(): string
    {
        return 'usuario_id';
    }

    use HasPermissions, HasApiTokens, HasFactory, Notifiable, AutoUuid, MergeRelations, SoftDeletes, Auditable, Impersonate, DefaultStatusColumn, PreencheCodUnidadeAutorizadora;

    // protected $areasTrabalho; // dynamic property

    protected $table = "usuarios";

    protected $with = ['perfil'];
    protected $appends = ['pedagio', 'modalidade_pgd_label', 'nome_exibicao', 'dispensa_pt_vigente'];
    public $fillable = [ /* TYPE; NULL?; DEFAULT?; */ // COMMENT
        'nome', /* varchar(256); NOT NULL; */ // Nome do usuário
        'email', /* varchar(100); NULL; */ // E-mail do usuário
        'email_verified_at', /* timestamp; */ // Data de verificação do e-mail do usuário
        'cpf', /* varchar(11); NOT NULL; */ // CPF do usuário
        'matricula', /* varchar(50); */ // Matrícula funcional do usuário
        'apelido', /* varchar(100); NOT NULL; */ // Apelido/Nome de guerra
        'nome_social', /* varchar(100); NULL; */ // Nome social do usuário
        'telefone', /* varchar(50); */ // Telefone do usuário
        'sexo', /* enum('MASCULINO','FEMININO'); */ // Sexo do usuário
        'config', /* json; */ // Configurações do usuário
        'notificacoes', /* json; */ // Configurações das notificações (Se envia e-mail, whatsapp, tipos, templates)
        'id_google', /* varchar(50); */ // Id associado com o usuário do login do google
        'perfil_id', /* char(36); */
        'uf', /* char(2); */ // UF do usuário
        'texto_complementar_plano', /* longtext; */ // Campo de mensagem adicional do plano de trabalho
        'situacao_funcional',
        'situacao_siape', /* enum('ATIVO','INATIVO','ATIVO_TEMPORARIO'); NOT NULL; DEFAULT: 'ATIVO'; */ // Situação no SIAPE
        'data_nascimento',
        'nome_jornada', /* varchar(100); NULL */ // Nome da Jornada
        'cod_jornada', /* int; NULL */ // Codigo da Jornada
        'modalidade_pgd', /* varchar(50); NULL */ // Modalidade do usuário no PGD
        'participa_pgd',/* enum('sim','não'); */ // Participação do usuário no PGD
        //'deleted_at', /* timestamp; */
        //'remember_token', /* varchar(100); */
        //'password', /* varchar(255); */// Senha do usuário
        //'url_foto', /* varchar(255); */// URL da foto do usuário (temporário)
        //'foto_perfil', /* text; */// Foto padrão do perfil
        //'foto_google', /* text; */// Foto do G-Suit (Google)
        //'foto_microsoft', /* text; */// Foto do Azure (Microsoft)
        //'foto_firebase', /* text; */// Foto do Firebase (Google, Facebook, Instagram, Twiter, etc...)
        //'id_sei', /* text; */// Id do usuário no SEI
        //'vinculacao', /* enum('SERVIDOR_EFETIVO','SERVIDOR_COMISSIONADO','EMPREGADO','CONTRATADO_TEMPORARIO'); NOT NULL; DEFAULT: 'SERVIDOR_EFETIVO'; */// Vínculo do usuário com a administração
        //'metadados', /* json; */// Metadados do usuário
        'data_modificacao',
        'usuario_externo',
        // 'is_admin' removido do fillable (EPE-02): flag de impersonação não pode
        // ser definida via mass assignment (Usuario/store v1). Escrita apenas por
        // seeders/migrations ou código autorizado (ver setAdminFlag()).
        'pedagio',
        'data_inicial_pedagio',
        'data_final_pedagio',
        'tipo_pedagio',
        'data_ativacao_temporaria', /* date; */
        'cod_unidade_autorizadora',
    ];

    public function proxyFill($dataOrEntity, $unidade, $action)
    {
        $this->fill($dataOrEntity);
        if ($action == 'INSERT') {
            $lotacao_id = optional(array_values(array_filter(
                $dataOrEntity["integrantes"],
                fn($i) => !empty(array_intersect(["LOTADO", "COLABORADOR", "GESTOR_DELEGADO"], $i["atribuicoes"]))
            )))[0]["unidade_id"] ?? null;
            $this->save();
            $vinculoLotacao = $this->unidadesIntegrantes()->save(new UnidadeIntegrante(['unidade_id' => $lotacao_id]));
            $lotacao = $vinculoLotacao->atribuicoes()->save(new UnidadeIntegranteAtribuicao(['atribuicao' => 'LOTADO']));
            if (!$vinculoLotacao || !$lotacao) throw new ServerException("ValidateLotacao", "Erro com a definição da lotação. Usuário não cadastrado!");
        }
        return $dataOrEntity;
    }

    protected $keyType = 'string';

    public $incrementing = false;

    /**
     * The attributes that should be hidden for arrays.
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * The attributes that should be cast to native types.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'data_nascimento' => 'datetime',
        'data_agendamento_envio' => 'datetime',
        'data_tentativa_envio' => 'datetime',
        'data_envio_api_pgd' => 'datetime',
        'notificacoes' => AsJson::class
    ];

    public $delete_cascade = [
        'afastamentos',
        'anexos',
        'assinaturas',
        'atividades',
        'atividadesDemandadas',
        'comentarios',
        'documentos',
        'favoritos',
        'historicosProjeto',
        'integracoes',
        'notificacoesDestinatario',
        'notificacoesEnviadas',
        'notificacoesWhatsapp',
        'participacoesProgramas',
        'planosEntregaCriados',
        'planosTrabalho',
        'planosTrabalhoCriados',
        'projetos',
        'recursosProjeto',
        'statusHistorico',
        'tarefasAtividade',
        'tarefasProjeto',
        'unidadesIntegrantes'
    ];

    // hasOne
    public function gerenciaEntidade()
    {
        return $this->hasOne(Entidade::class, 'gestor_id');
    }

  public function isDeveloper(): bool {
    return $this->perfil?->nivel === 0;
  }

    public function gerenciaSubstitutaEntidade()
    {
        return $this->hasOne(Entidade::class, 'gestor_substituto_id');
    }

    // hasMany
    public function afastamentos()
    {
        return $this->hasMany(Afastamento::class);
    }

    public function anexos()
    {
        return $this->hasMany(Anexo::class);
    }

    public function consolidacoes()
    {
        return $this->hasMany(PlanoTrabalhoConsolidacao::class, 'avaliador_id');
    }

    public function assinaturas()
    {
        return $this->hasMany(DocumentoAssinatura::class);
    }

    public function ultimaAssinatura()
    {
        return $this->hasOne(DocumentoAssinatura::class)->ofMany('data_assinatura', 'max');
    }

    public function avaliacoes()
    {
        return $this->hasMany(Avaliacao::class);
    }

    public function atividades()
    {
        return $this->hasMany(Atividade::class);
    }

    public function atividadesDemandadas()
    {
        return $this->hasMany(Atividade::class, 'demandante_id');
    }

    public function tarefasAtividade()
    {
        return $this->hasMany(AtividadeTarefa::class);
    }

    public function tarefasProjeto()
    {
        return $this->hasMany(ProjetoTarefa::class);
    }

    public function favoritos()
    {
        return $this->hasMany(Favorito::class);
    }

    public function comentarios()
    {
        return $this->hasMany(Comentario::class);
    }

    public function projetos()
    {
        return $this->hasMany(Projeto::class);
    }

    public function recursosProjeto()
    {
        return $this->hasMany(ProjetoRecurso::class);
    }

    public function historicosProjeto()
    {
        return $this->hasMany(ProjetoHistorico::class);
    }

    public function notificacoesEnviadas()
    {
        return $this->hasMany(Notificacao::class, 'remetente_id');
    }

    public function notificacoesWhatsapp()
    {
        return $this->hasMany(NotificacaoWhatsapp::class);
    }

    public function notificacoesDestinatario()
    {
        return $this->hasMany(NotificacaoDestinatario::class);
    }

    public function planosTrabalho(): HasMany
    {
        return $this->hasMany(PlanoTrabalho::class);
    }

    public function ultimoPlanoTrabalho()
    {
        return $this->hasOne(PlanoTrabalho::class)->latestOfMany();
    }

    // ultimo plano de trabalho ativo
    public function ultimoPlanoTrabalhoAtivo()
    {
        return $this->hasOne(PlanoTrabalho::class)->where('status', 'ATIVO')->latestOfMany();
    }

    /**
     * @deprecated
     * Não existe mais a seleção de participantes
     */
    public function participacoesProgramas()
    {
        return $this->hasMany(ProgramaParticipante::class);
    }
    /**
     * @deprecated
     * Não existe mais a seleção de participantes
     */
    public function ultimaParticipacaoPrograma()
    {
        return $this->hasOne(ProgramaParticipante::class)->latestOfMany();
    }

    public function integracoes(): HasMany
    {
        return $this->hasMany(Integracao::class);
    }

    public function planosEntregaCriados()
    {
        return $this->hasMany(PlanoEntrega::class, 'criacao_usuario_id');
    }

    public function planosTrabalhoCriados(): HasMany
    {
        return $this->hasMany(PlanoEntrega::class, 'criacao_usuario_id');
    }

    public function unidadesIntegrantes(): HasMany
    {
        return $this->hasMany(UnidadeIntegrante::class, 'usuario_id', 'id');
    }

    public function unidadeIntegranteAtribuicoes($unidadeId)
    {
        return $this->hasManyThrough(UnidadeIntegranteAtribuicao::class, UnidadeIntegrante::class)->where('unidade_id', $unidadeId)->get();
    }

    public function unidadesIntegranteAtribuicoes()
    {
        return $this->hasManyThrough(UnidadeIntegranteAtribuicao::class, UnidadeIntegrante::class);
    }

    public function statusHistorico()
    {
        return $this->hasMany(StatusJustificativa::class, "usuario_id");
    }

    public function documentos()
    {
        return $this->hasMany(Documento::class);
    }

    // belongsTo
    public function perfil(): BelongsTo
    {
        $perfil = $this->newRelatedInstance(Perfil::class);

        return new PerfilBelongsTo($perfil->newQuery(), $this, 'perfil_id', $perfil->getKeyName(), 'perfil');
    }

    /**
     * Exclui Perfil Desenvolvedor que não participa do PGD. Participante do PGD
     * permanece nas contagens e listagens.
     */
    public function scopeSemPerfilDesenvolvedor(Builder $query): Builder
    {
        return $query->where(function (Builder $visibilidade) {
            $visibilidade->where('participa_pgd', ParticipaPgd::SIM->value)
                ->orWhereDoesntHave('perfil', function (Builder $perfil) {
                    $perfil->where('nivel', PerfilEnum::DESENVOLVEDOR->value);
                });
        });
    }

    public function unidades(): BelongsToMany
    {
        return $this->belongsToMany(Unidade::class, 'unidades_integrantes', 'usuario_id', 'unidade_id');
    }

    // Others relationships
    public function gerenciaTitular(): HasOne
    {
        return $this->hasOne(UnidadeIntegrante::class)->has('gestor');
    }

    public function gerencias(): HasMany
    {
        return $this->hasMany(UnidadeIntegrante::class)->has('gestor');
    }

    public function gerenciasSubstitutas(): HasMany
    {
        return $this->hasMany(UnidadeIntegrante::class)->has('gestorSubstituto');
    }

    public function gerenciasDelegadas(): HasMany
    {
        return $this->hasMany(UnidadeIntegrante::class)->has('gestorDelegado');
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasOne
     */
    public function lotacao()
    {
        return $this->hasOne(UnidadeIntegrante::class)->has('lotado');
    }

    public function curadores()
    {
        return $this->hasMany(UnidadeIntegrante::class)->has('curador');
    }

    public function curador()
    {
        return $this->hasOne(UnidadeIntegrante::class)->has('curador');
    }

    public function lotacoes()
    {
        return $this->hasMany(UnidadeIntegrante::class)->has('lotado');
    }

    //public function areasTrabalho() { return $this->hasMany(UnidadeIntegrante::class)->has('lotado')->orHas('colaborador'); }
    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function areasTrabalho()
    {
        return $this->hasMany(UnidadeIntegrante::class)->has('atribuicoes');
    }

    public function colaboracoes()
    {
        return $this->hasMany(UnidadeIntegrante::class)->has('colaborador');
    }

    public function colaboracao()
    {
        return $this->hasOne(UnidadeIntegrante::class)->has('colaborador');
    } // unidade com a qual possui TCR

    public function getNomeExibicaoAttribute(): string
    {
        return $this->nome_social ?? $this->nome ?? '';
    }

    public function getNomeCompletoTcrAttribute(): string
    {
        if (empty($this->nome_social)) {
            return $this->nome ?? '';
        }

        return $this->nome_social . " (" . $this->nome . ')';
    }

    public function getModalidadePgdLabelAttribute(): string
    {
        return ModalidadePgd::label($this->modalidade_pgd ?? null);
    }


    public function integracaoServidor()
    {
        return $this->hasOne(IntegracaoServidor::class, 'cpf', 'cpf');
    }

   /**
     * @deprecated
     * Será removido essa dependência
     */
    public function getUrlFotoAttribute($value)
    {
        $url = "/assets/images/profile.png";
        try {
            $url = empty($this->foto_perfil) ? "/assets/images/profile.png" : UtilService::downloadUrl($this->foto_perfil);
        } catch (Throwable $e) {
            $url = "/assets/images/profile.png";
        }
        return $url;
    }

    public function getPedagioAttribute(){
        if ($this->data_final_pedagio) {
            return Carbon::parse($this->data_final_pedagio)->isFuture();
        }
        return false;
    }

    public function dispensaPlanoTrabalho()
    {
        return $this->hasOne(DispensaPlanoTrabalho::class, 'usuario_id');
    }

    public function getDispensaPtVigenteAttribute(): bool
    {
        // Evita N+1: só avalia quando a relação foi eager-loaded (ex.: listagem de usuários).
        if (!$this->relationLoaded('dispensaPlanoTrabalho')) {
            return false;
        }

        $dispensa = $this->dispensaPlanoTrabalho;

        return $dispensa instanceof DispensaPlanoTrabalho && $dispensa->isVigente();
    }

    public function getDispensaPtElegivelAttribute(): bool
    {
        if (!array_key_exists('dispensa_pt_elegivel', $this->attributes)) {
            return false;
        }

        return (bool) $this->attributes['dispensa_pt_elegivel'];
    }

    public function getConfigAttribute($value)
    {
        $config = new UsuarioConfig();
        return array_merge_recursive((array)$config, (array)json_decode(empty($value) ? "[]" : $value));
    }

    public function setConfigAttribute($value)
    {
        $this->attributes['config'] = json_encode($value);
    }

    public function getNotificacoesAttribute($value)
    {
        $notificacoes = new NotificacaoConfig();
        return array_replace_recursive((array)$notificacoes, (array)json_decode(empty($value) ? "[]" : $value));
    }

    public function setNotificacoesAttribute($value)
    {
        $this->attributes['notificacoes'] = json_encode($value);
    }

    public function getChangesAttribute()
    {
        return Change::where('user_id', $this->id)->get()->toArray() ?? [];
        //Não pode ser usado um relacionamento do Laravel porque as tabelas estão em bancos distintos
    }

    public function getUnidadesAtribuicoesAttribute()
    {
        $result = [];
        $unidadesIntegrantes = $this->unidadesIntegrantes;
        if (!empty($unidadesIntegrantes)) {
            foreach ($unidadesIntegrantes as $vinculo) {
                $atribuicoes = $vinculo->atribuicoes->toArray();
                if (count($atribuicoes) > 0) $result[$vinculo->unidade_id] = array_map(fn($a) => $a["atribuicao"], $atribuicoes);
            }
        }
        return $result;
    }

    public function auditsExterno(): MorphMany
    {
        return $this->morphMany(Audit::class, 'auditable')->with('user')->where('auditable_type', 'App\Models\Usuario')->limit(3);
    }

    public function setMatriculaAttribute($value)
    {
        if (!is_null($value)) {
            $this->attributes['matricula'] = $value;
        }
    }

    public function identificacaoEnvio(): string
    {
        $matricula = trim((string) ($this->matricula ?? ''));

        if ($matricula !== '') {
            return 'Participante #'.$matricula;
        }

        return 'Participante';
    }

    public function canImpersonate(): bool
    {
        return $this->is_admin == 1;
    }

    /**
     * Define a flag de administração (impersonação) fora do mass assignment.
     * Único caminho autorizado para escrever `is_admin` em runtime (EPE-02).
     */
    public function setAdminFlag(bool $isAdmin): void
    {
        $this->forceFill(['is_admin' => $isAdmin])->save();
    }

    public function impersonateGuard()
    {
        return 'sanctum';
    }

    public static function getTiposIndisponibilidades()
    {
        return [
            '1' => 'Art 10, §2º, INC SEGES/SPGRT nº 24/2024- Primeiro ano do Estágio Probatório.',
            '2' => 'Art 10, §3º, INC SEGES/SPGRT nº 24/2024- Movimentação entre órgãos há menos de 6 (seis) meses.'
        ];
    }

    public function deleteCascade()
    {
        foreach ($this->delete_cascade as $relationName) {
            $relation = $this->{Str::camel($relationName)}();
            $relationType = (new ReflectionObject($relation))->getShortName();
            if (in_array($relationType, ["HasMany", "HasOne"])) {
                $relatedModel = $relation->getRelated();
                $children = $relatedModel::where($relation->getForeignKeyName(), $this->id)->get();
                foreach ($children as $child) {
                    if (method_exists($child, 'deleteCascade')) $child->deleteCascade();
                }
            }
        }

        $this->delete();
    }

    public function matriculas()
    {
        return $this->hasMany(
            self::class,
            'cpf',
            'cpf'
        );
    }
}
