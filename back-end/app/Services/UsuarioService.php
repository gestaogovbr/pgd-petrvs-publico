<?php

namespace App\Services;

use App\Enums\Atribuicao;
use App\Enums\UsuarioSituacaoSiape;
use App\Exceptions\DBException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ServerException;
use App\Exceptions\ValidateException;
use App\Facades\SiapeLog;
use App\Models\Unidade;
use App\Models\UnidadeIntegrante;
use App\Models\PlanoEntrega;
use App\Models\Usuario;
use App\Repository\IntegracaoServidorRepository;
use App\Repository\PerfilRepository;
use App\Repository\PlanoEntregaRepository;
use App\Repository\PlanoTrabalhoConsolidacaoRepository;
use App\Repository\PlanoTrabalhoRepository;
use App\Repository\UnidadeIntegranteRepository;
use App\Repository\UnidadeRepository;
use App\Repository\UsuarioRepository;
use App\Repository\SiapeBlackListServidorRepository;
use App\Services\IntegracaoService;
use App\Services\ServiceBase;
use App\Support\VisibilidadePerfilDesenvolvedor;
use App\Services\Siape\DadosExternosSiape;
use App\Services\Sipec\SipecService;
use App\DTOs\Sipec\ServidorSipecDTO;
use App\Services\UnidadeService;
use App\Services\UtilService;
use App\Support\ModalidadePgd;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Ramsey\Uuid\Uuid;
use Throwable;

/**
 * @property-read UnidadeService $unidadeService
 * @property-read IntegracaoService $integracaoService
 * @property UnidadeIntegranteService $UnidadeIntegranteService
 * @property UnidadeIntegranteAtribuicaoService $unidadeIntegranteAtribuicaoService
 * @property NivelAcessoService $nivelAcessoService
 */
class UsuarioService extends ServiceBase
{
    use DadosExternosSiape;

    const LOGIN_GOOGLE = "GOOGLE";
    const LOGIN_MICROSOFT = "AZURE";
    const LOGIN_FIREBASE = "FIREBASE";
    private const USUARIO_EXTERNO = Usuario::USUARIO_EXTERNO;

    protected UsuarioRepository $usuarioRepository;
    protected UnidadeRepository $unidadeRepository;
    protected IntegracaoServidorRepository $integracaoServidorRepository;
    protected PerfilRepository $perfilRepository;
    protected PlanoTrabalhoConsolidacaoRepository $planoTrabalhoConsolidacaoRepository;
    protected PlanoTrabalhoRepository $planoTrabalhoRepository;
    protected PlanoEntregaRepository $planoEntregaRepository;
    protected SiapeBlackListServidorRepository $siapeBlackListServidorRepository;
    protected UnidadeIntegranteRepository $unidadeIntegranteRepository;

    public function __construct() {
        parent::__construct();
        $this->usuarioRepository = app(UsuarioRepository::class);
        $this->unidadeRepository = app(UnidadeRepository::class);
        $this->unidadeIntegranteRepository = app(UnidadeIntegranteRepository::class);
        $this->integracaoServidorRepository = app(IntegracaoServidorRepository::class);
        $this->perfilRepository = app(PerfilRepository::class);
        $this->planoTrabalhoConsolidacaoRepository = app(PlanoTrabalhoConsolidacaoRepository::class);
        $this->planoTrabalhoRepository = app(PlanoTrabalhoRepository::class);
        $this->planoEntregaRepository = app(PlanoEntregaRepository::class);
        $this->siapeBlackListServidorRepository = app(SiapeBlackListServidorRepository::class);
    }

    public function atualizarCodUnidadeAutorizadora(string $codUnidadeAutorizadora, bool $somenteSemCodigo = false): int
    {
        return $this->usuarioRepository->atualizarCodUnidadeAutorizadora($codUnidadeAutorizadora, $somenteSemCodigo);
    }

    private function normalizeModalidadePgd(array &$data): void
    {
        if (array_key_exists('tipo_modalidade_id', $data) && !array_key_exists('modalidade_pgd', $data)) {
            $data['modalidade_pgd'] = $data['tipo_modalidade_id'];
        }

        unset($data['tipo_modalidade_id'], $data['tipo_modalidade'], $data['tipo_modalidade_siape']);

        if (!array_key_exists('modalidade_pgd', $data)) {
            return;
        }

        $data['modalidade_pgd'] = ModalidadePgd::normalize($data['modalidade_pgd']);
    }

    private function normalizeDataNascimento(array &$data): void
    {
        if (!array_key_exists('data_nascimento', $data)) {
            return;
        }

        if ($data['data_nascimento'] === null || $data['data_nascimento'] === '') {
            $data['data_nascimento'] = null;

            return;
        }

        $data['data_nascimento'] = Carbon::parse($data['data_nascimento'])->format('Y-m-d H:i:s');
    }

    private function parseUsuarioExterno(mixed $value): ?bool
    {
        if ($value === null) {
            return null;
        }

        if (is_bool($value)) {
            return $value;
        }

        if (is_int($value)) {
            return $value === self::USUARIO_EXTERNO;
        }

        if (is_string($value)) {
            $value = trim($value);
            if ($value === '') {
                return null;
            }

            if (is_numeric($value)) {
                return ((int) $value) === self::USUARIO_EXTERNO;
            }
        }

        return null;
    }

    private function removerEmailDaRequisicaoSeUsuarioInterno(array &$data, mixed $usuarioExterno): void
    {
        $isExterno = $this->parseUsuarioExterno($usuarioExterno);
        if ($isExterno !== false) {
            return;
        }

        unset($data['email']);
    }

    /**
     * @param object{
     *   id: string,
     *   matriculasiape: string,
     *   emailfuncional: string,
     *   modalidade_pgd: mixed,
     *   nome_servidor: string,
     *   nome_guerra: string,
     *   cod_jornada: mixed,
     *   nome_jornada: mixed,
     *   participa_pgd: mixed,
     *   ident_unica: mixed,
     *   data_modificacao: mixed,
     *   data_nascimento: mixed
     * } $usuario
     * @return void
     */
    public function atualizarServidor($usuario)
    {
        if (empty($usuario->id)) {
            SiapeLog::error("ID do usuário não encontrado para atualização", ['usuario' => (array) $usuario]);
            return;
        }

        SiapeLog::info("Atualizando dados do servidor Matricula: " . $usuario->matriculasiape);

        $this->integracaoService->liberarEmailDuplicadoDefinindoComoNulo($usuario->emailfuncional, $usuario->matriculasiape, $usuario->id);
        $modalidadePgdValida = $this->integracaoService->validarModalidadePgd($usuario->modalidade_pgd);

        $this->usuarioRepository->update($usuario->id, [
            'nome'               => $usuario->nome_servidor,
            'apelido'            => $usuario->nome_guerra,
            'email'              => $usuario->emailfuncional,
            'cod_jornada'        => $usuario->cod_jornada,
            'nome_jornada'       => $usuario->nome_jornada,
            'modalidade_pgd'     => $modalidadePgdValida,
            'participa_pgd'      => $usuario->participa_pgd,
            'ident_unica'        => $usuario->ident_unica,
            'data_modificacao'   => UtilService::asDateTime($usuario->data_modificacao),
            'data_nascimento'    => $usuario->data_nascimento,
        ]);
    }

    public function atualizarMatriculasUsuariosSemMatricula()
    {
        try {
            $usuariosSemMatricula = $this->usuarioRepository->findAllSemMatricula();

            if ($usuariosSemMatricula->isEmpty()) {
                return;
            }

            foreach ($usuariosSemMatricula as $usr) {
                /** @var Usuario $usr */
                $matriculaSiape = $this->integracaoServidorRepository->getMatriculaByCpf(
                    $usr->cpf,
                    CodigoOrgaoService::atual()
                );

                if (!empty($matriculaSiape)) {
                    $this->usuarioRepository->update($usr->id, ['matricula' => $matriculaSiape]);
                    SiapeLog::info(sprintf("Atualizada matrícula do usuário id=%s a partir do SIAPE.", $usr->id));
                } else {
                    SiapeLog::warning(sprintf("Matrícula SIAPE não encontrada para usuário id=%s com CPF %s.", $usr->id, $usr->cpf));
                }
            }
        } catch (Throwable $e) {
            report($e);
            SiapeLog::error(sprintf("Erro ao atualizar matrículas de usuários sem matrícula: %s", $e->getMessage()));
        }
    }

    public function verificaSeUsuarioSoMudouMatricula($cpfCheck, $unidadeExercicioIdCheck, $matriculaNova, $codigoExercicio, array &$matriculasAlteradasNoBatch = []): bool
    {
        if (!empty($cpfCheck) && !empty($unidadeExercicioIdCheck)) {
            $usuarioLotadoMesmaUnidade = $this->usuarioRepository->findByCpfAndLotacao($cpfCheck, $unidadeExercicioIdCheck);

            if (!empty($usuarioLotadoMesmaUnidade) && isset($usuarioLotadoMesmaUnidade->id)) {
                $matriculaAtual = $usuarioLotadoMesmaUnidade->matricula;
                $dadosAtualizacao = ['matricula' => $matriculaNova];
                $integracaoServidor = $this->integracaoServidorRepository->getServidor(
                    $cpfCheck,
                    $matriculaNova,
                    CodigoOrgaoService::atual()
                );
                $matriculaAtual = $usuarioLotadoMesmaUnidade->matricula;
                if ($integracaoServidor && $integracaoServidor->participa_pgd !== null) {
                    $dadosAtualizacao['participa_pgd'] = $integracaoServidor->participa_pgd;
                }

                // Usuario sem matricula: preencher normalmente
                if (empty($matriculaAtual)) {
                    $this->usuarioRepository->update($usuarioLotadoMesmaUnidade->id, $dadosAtualizacao);

                    SiapeLog::info(sprintf('Atualizada matrícula do usuário CPF %s para %s (unidade exercício código %s) sem criar novo usuário.',
                        (string) $cpfCheck,
                        (string) $matriculaNova,
                        (string) $codigoExercicio
                    ));
                    return false;
                }

                // Matricula igual: nada a fazer
                if ($matriculaAtual === $matriculaNova) {
                    return false;
                }

                $chaveBatch = $cpfCheck . '|' . $unidadeExercicioIdCheck;

                // Já alterou matrícula deste CPF+unidade neste batch: criar novo usuário
                if (isset($matriculasAlteradasNoBatch[$chaveBatch])) {
                    SiapeLog::info(sprintf(
                        'CPF %s: matricula existente %s e nova %s ambas ativas na unidade %s. Criando novo usuario para matricula nova.',
                        (string) $cpfCheck,
                        (string) $matriculaAtual,
                        (string) $matriculaNova,
                        (string) $codigoExercicio
                    ));
                    return true;
                }

                // Primeira execução no batch: atualizar matrícula e registrar
                $this->usuarioRepository->update($usuarioLotadoMesmaUnidade->id, $dadosAtualizacao);
                $matriculasAlteradasNoBatch[$chaveBatch] = true;

                SiapeLog::info(sprintf('Atualizada matrícula do usuário CPF %s para %s (unidade exercício código %s) sem criar novo usuário.',
                    (string) $cpfCheck,
                    (string) $matriculaNova,
                    (string) $codigoExercicio
                ));
                return false;
            }
            return true;
        }
        return true;
    }

    public function gerarUsuario($dados, $modalidade, $perfil): Usuario
    {
        $modalidadePgd = $this->integracaoService->validarModalidadePgd($dados['modalidade_pgd'] ?? $modalidade);

        $matriculaNova = UtilService::valueOrDefault($dados['matricula']);

        $email = $dados['emailfuncional'] ?? null;
        $email = is_string($email) ? trim($email) : null;
        $email = $email === '' ? null : $email;

        if ($email !== null) {
            $email = mb_strtolower($email, 'UTF-8');

            $validator = Validator::make(['email' => $email], ['email' => 'email']);

            if ($validator->fails()) {
                SiapeLog::info('E-mail funcional inválido recebido do SIAPE; persistindo null.', [
                    'matricula' => $matriculaNova,
                    'email' => $email,
                ]);
                $email = null;
            }
        }

        return $this->usuarioRepository->newUsuario([
                    'id' => Uuid::uuid4(),
                    'email' => $email,
                    'nome' => UtilService::valueOrDefault($dados['nome']),
                    'cpf' => UtilService::valueOrDefault($dados['cpf']),
                    'matricula' => UtilService::valueOrDefault($dados['matricula']),
                    'apelido' => UtilService::valueOrDefault($dados['apelido']),
                    'telefone' => UtilService::valueOrDefault($dados['telefone'], null),
                    'data_nascimento' => UtilService::valueOrDefault($dados['data_nascimento'], null),
                    'sexo' => UtilService::valueOrDefault($dados['sexo']),
                    'situacao_funcional' => UtilService::valueOrDefault($dados['situacao_funcional'], "DESCONHECIDO"),
                    'perfil_id' => $perfil,
                    'modalidade_pgd' => $modalidadePgd,
                    'exercicio' => UtilService::valueOrDefault($dados['exercicio']),
                    'uf' => UtilService::valueOrDefault($dados['uf'], null),
                    'data_modificacao' => UtilService::asDateTime($dados['data_modificacao']),
                    'ident_unica' => UtilService::valueOrDefault($dados['ident_unica']),
                ]);
    }

    public function areasTrabalhoWhere($subordinadas, $tabela = ""): string
    {
        $usuario = parent::loggedUser();
        return $this->unidadeRepository->getAreasTrabalhoWhereClause($usuario->id, $subordinadas, $tabela);
    }

    public function atualizarFotoPerfil($tipo, &$usuario, $url)
    {
        $mudou = ($tipo == UsuarioService::LOGIN_GOOGLE ? $usuario->foto_google != $url :
                 ($tipo == UsuarioService::LOGIN_MICROSOFT ? $usuario->foto_microsoft != $url :
                 ($tipo == UsuarioService::LOGIN_FIREBASE ? $usuario->foto_firebase != $url : false)));

        if (!empty($url) && !empty($usuario) && $mudou) {
            $downloaded = $this->downloadImgProfile($url, "usuarios/" . $usuario->id);
            if (!empty($downloaded)) {
                $this->usuarioRepository->updateFotoPerfil($usuario->id, $tipo, $url, $downloaded);

                $usuario->foto_perfil = $downloaded;
                switch ($tipo) {
                    case UsuarioService::LOGIN_GOOGLE:
                        $usuario->foto_google = $url;
                        break;
                    case UsuarioService::LOGIN_MICROSOFT:
                        $usuario->foto_microsoft = $url;
                        break;
                    case UsuarioService::LOGIN_FIREBASE:
                        $usuario->foto_firebase = $url;
                        break;
                }
            }
        }
    }

    public function downloadImgProfile($url, $path)
    {
        if (!Storage::exists($path)) {
            Storage::makeDirectory($path);
        }
        try {
            $contents = file_get_contents($url);
        } catch (Throwable $e) {
        }
        if (!empty($contents)) {
            $name = $path . "/profile_" . md5($contents) . ".jpg";
            if (!Storage::exists($name))
                Storage::put($name, $contents);
            return $name;
        } else {
            return "";
        }
    }

    public function store($dataOrEntity, $unidade, $transaction = true)
    {
        if ($transaction) DB::beginTransaction();
        try {
            $data = (array) $dataOrEntity;
            $action = empty($data['id']) ? ServiceBase::ACTION_INSERT : ServiceBase::ACTION_EDIT;

            if ($action == ServiceBase::ACTION_EDIT) {
                if (!$data['usuario_externo']) unset($data['cpf']);
                $result = $this->update($data, $unidade, $transaction);
                if ($transaction) DB::commit();
                return $result;
            }

            $restoredEntity = $this->validateStore($data, $unidade, $action);

            if ($restoredEntity) {
                if ($restoredEntity instanceof Usuario) {
                    $restoredEntity->restore();
                }
                unset($data['pedagio']);
                if (!empty($data['cpf'])) {
                    $data['cpf'] = UtilService::onlyNumbers($data['cpf']);
                }
                if (!empty($data['telefone'])) {
                    $data['telefone'] = UtilService::onlyNumbers($data['telefone']);
                }
                $this->normalizeModalidadePgd($data);
                $this->normalizeDataNascimento($data);
                $updated = $this->usuarioRepository->update($restoredEntity->id, $data);
                if (!$updated) {
                    throw new DBException("Falha ao reativar o usuário", 500);
                }
                $this->extraStore($updated, $unidade, $action);
                if ($transaction) DB::commit();
                return $updated;
            }

            $data = $this->proxyStore($data, $unidade, $action);
            $entity = $this->usuarioRepository->create($data);
            if (!$entity) {
                throw new DBException("Falha ao inserir o usuário", 500);
            }
            $this->extraStore($entity, $unidade, $action);

            if ($transaction) DB::commit();
            if (method_exists($this, "afterStore")) $this->afterStore($entity, $action);
            return $entity;
        } catch (Throwable $e) {
            if ($transaction) DB::rollback();
            throw $e;
        }
    }

    public function update($data, $unidade, $transaction = true)
    {
        if ($transaction) DB::beginTransaction();
        try {
            if (empty($data['id'])) {
                throw new NotFoundException("ID do usuário não encontrado para atualização");
            }

            $id = $data['id'];
            $data = $this->proxyUpdate($data, $unidade);

            $entity = $this->usuarioRepository->update($id, $data);

            if (!$entity) throw new NotFoundException("Usuário não encontrado");

            if (method_exists($this, "extraUpdate")) $this->extraUpdate($entity, $unidade);
            if ($transaction) DB::commit();
            if (method_exists($this, "afterUpdate")) $this->afterUpdate($entity, $data);
            return $entity;
        } catch (Throwable $e) {
            if ($transaction) DB::rollback();
            throw $e;
        }
    }

    public function destroy($id, $transaction = true)
    {
        if ($transaction) DB::beginTransaction();
        try {
            $entity = $this->usuarioRepository->findById($id);
            if (!$entity) throw new NotFoundException("Id não encontrado");

            $this->removerVinculosUsuario($entity);

            $this->usuarioRepository->delete($id);

            if (method_exists($this, "extraDestroy")) $this->extraDestroy($entity);
            if ($transaction) DB::commit();
            return true;
        } catch (Throwable $e) {
            if ($transaction) DB::rollback();
            throw $e;
        }
    }

    public function extraStore($entity, $unidade, $action)
    {
        if (isset($this->buffer["integrantes"])) {
            foreach ($this->buffer["integrantes"] as &$integrante) {
                $integrante["usuario_id"] = $entity->id;
            }

            $this->UnidadeIntegranteService->salvarIntegrantes($this->buffer["integrantes"]);
        } else {
            $this->buffer["integrantes"] = [];
        }

        if ($action != ServiceBase::ACTION_INSERT)
            $this->unidadeIntegranteAtribuicaoService->checkLotacoes($entity->id);
    }

    public function atribuicoesGestor(?string $unidadeId, ?string $usuarioId = null)
    {
        $result = ["gestor" => false, "gestorSubstituto" => false, "gestorDelegado" => false];

        if(!$unidadeId)
            return $result;

        $key = [$unidadeId, $usuarioId];
        if ($this->hasBuffer("atribuicoesGestor", $key)) {
            $result = $this->getBuffer("atribuicoesGestor", $key);
        } else {
            $uid = $usuarioId ?? parent::loggedUser()->id;
            $atribuicoes = $this->usuarioRepository->getAtribuicoes($uid, $unidadeId);

            $result = [
                "gestor" => in_array('GESTOR', $atribuicoes),
                "gestorSubstituto" => in_array('GESTOR_SUBSTITUTO', $atribuicoes),
                "gestorDelegado" => in_array('GESTOR_DELEGADO', $atribuicoes)
            ];

            $this->setBuffer("atribuicoesGestor", $key, $result);
        }
        return $result;
    }

    public function isGestorUnidade(string $unidadeId, $incluiDelegado = true): bool
    {
        $bufferKey = [$unidadeId, $incluiDelegado];
        if ($this->hasBuffer("isGestorUnidade", $bufferKey)) {
            return $this->getBuffer("isGestorUnidade", $bufferKey);
        } else {
            $atribuicoes = $this->atribuicoesGestor($unidadeId);
            $isGestor = $atribuicoes['gestor'] || $atribuicoes['gestorSubstituto'] || ($incluiDelegado && $atribuicoes['gestorDelegado']);
            return $this->setBuffer("isGestorUnidade", $bufferKey, $isGestor);
        }
    }

    public function isGestorUnidadeRecursivo(string $unidadeId, ?string $usuarioId = null): bool
    {
        $usuarioId = $usuarioId ?? $this->loggedUser()->id;
        return $this->unidadeRepository->isUsuarioGestorRecursivo($unidadeId, $usuarioId);
    }

    public function isParticipante($planoTrabalho)
    {
        return $planoTrabalho['usuario_id'] == self::loggedUser()->id;
    }

    public function isParticipanteHabilitado(?string $usuarioId = null, ?string $programaId = null): bool
    {
        $key = [$usuarioId, $programaId];
        if ($this->hasBuffer("isParticipanteHabilitado", $key)) {
            return $this->getBuffer("isParticipanteHabilitado", $key);
        }

        $usuarioId = $usuarioId ?? parent::loggedUser()->id;
        $usuario = $this->usuarioRepository->findById($usuarioId);
        $habilitado = $usuario !== null && $usuario->participa_pgd === 'sim';

        return $this->setBuffer("isParticipanteHabilitado", $key, $habilitado);
    }

    public function isIntegrante(string $atribuicao, string $unidadeId, string|null $usuarioId = null): bool
    {
        $result = false;
        $key = [$atribuicao, $unidadeId, $usuarioId];
        if ($this->hasBuffer("isIntegrante", $key)) {
            $result = $this->getBuffer("isIntegrante", $key);
        } else {
            $uid = $usuarioId ?? parent::loggedUser()->id;
            $exists = $this->usuarioRepository->isIntegrante($uid, $unidadeId, $atribuicao);
            $result = $this->setBuffer("isIntegrante", $key, $exists);
        }
        return $result;
    }

    public function isLotadoNaLinhaAscendente(string|null $unidadeId): bool
    {
        $result = false;
        if ($unidadeId == null)
            return $result;
        if ($this->hasBuffer("isLotadoNaLinhaAscendente", $unidadeId)) {
            $result = $this->getBuffer("isLotadoNaLinhaAscendente", $unidadeId);
        } else {
            $linhaAscendente = $this->unidadeService->linhaAscendente($unidadeId);
            foreach ($linhaAscendente as $unidadeId) {
                if ($this->isIntegrante('LOTADO', $unidadeId))
                    $result = true;
            }
            $this->setBuffer("isLotadoNaLinhaAscendente", $unidadeId, $result);
        }
        return $result;
    }

    public function proxyQuery($query, &$data)
    {
        $usuario = parent::loggedUser();
        $where = [];
        $subordinadas = true;

        if ($this->querySolicitaDispensaPlanoTrabalho($data)) {
            $this->aplicarSelectElegivelDispensaPt($data);
        }

        foreach ($data["where"] as $condition) {
            if (is_array($condition) && $condition[0] == "lotacao") {
                $lotacao = $condition;
                $query->whereHas('areasTrabalho', function (Builder $query) use ($condition) {
                    $query->where('unidade_id', $condition[2]);
                });
            } else if (is_array($condition) && $condition[0] == "habilitado") {
                if ($condition[2] == true) {
                    $query->whereHas('participacoesProgramas', function (Builder $query) {
                        $query->where('habilitado', 1);
                    });
                } else {
                    if ($condition[2] != null) {
                        $query->whereHas('participacoesProgramas', function (Builder $query) {
                            $query->where('habilitado', 0);
                        });
                    }

                }
            } else if (is_array($condition) && $condition[0] == "subordinadas") {
                $subordinadas = $condition[2];
            } else if (is_array($condition) && $condition[0] == "atribuicoes") {
                $query->whereHas('unidadesIntegranteAtribuicoes', function (Builder $query) use ($condition) {
                    $query->whereIn('atribuicao', $condition[2]);
                });
            } else if (is_array($condition) && $condition[0] == "situacao") {
                $query->where('situacao_siape', $condition[2]);
            } else if (is_array($condition) && $condition[0] == "dispensa_pt") {
                $hoje = Carbon::today()->toDateString();
                if ($condition[2] === 'Sim') {
                    $query->whereHas('dispensaPlanoTrabalho', function (Builder $q) use ($hoje) {
                        $q->whereDate('data_inicio', '<=', $hoje)
                            ->where(function (Builder $q2) use ($hoje) {
                                $q2->whereNull('data_fim')
                                    ->orWhereDate('data_fim', '>=', $hoje);
                            });
                    });
                } elseif ($condition[2] === 'Não') {
                    $query->whereDoesntHave('dispensaPlanoTrabalho', function (Builder $q) use ($hoje) {
                        $q->whereDate('data_inicio', '<=', $hoje)
                            ->where(function (Builder $q2) use ($hoje) {
                                $q2->whereNull('data_fim')
                                    ->orWhereDate('data_fim', '>=', $hoje);
                            });
                    });
                }
            } else if (is_array($condition) && $condition[0] == "programa_id") {
                if ($condition[2]) {
                    $query->whereHas('participacoesProgramas', function (Builder $query) use ($condition) {
                        $query->where('programa_id', $condition[2]);
                    });
                }
            } else {
                array_push($where, $condition);
            }
        }

        VisibilidadePerfilDesenvolvedor::aplicarEmListagem($query, $usuario);

        if (!$usuario->hasPermissionTo("MOD_USER_TUDO")) {
            $unidadeIds = $usuario->areasTrabalho->pluck('unidade_id')->all();
            $hierarquiaIds = $subordinadas
                ? $this->unidadeRepository->idsNaHierarquiaDe($unidadeIds)
                : $unidadeIds;
            $query->whereHas('lotacoes', function (Builder $q) use ($hierarquiaIds) {
                $q->whereIn('unidade_id', $hierarquiaIds);
            });
        }
        $data["where"] = $where;

        return $data;
    }

    /**
     * Inclui EXISTS de elegibilidade (chefia titular/substituta em unidade executora)
     * apenas quando a listagem solicita a relação de dispensa.
     */
    private function querySolicitaDispensaPlanoTrabalho(array $data): bool
    {
        foreach ($data['with'] ?? [] as $with) {
            $relation = is_string($with) ? explode(':', $with, 2)[0] : '';
            if ($relation === 'dispensaPlanoTrabalho' || $relation === 'dispensa_plano_trabalho') {
                return true;
            }
        }

        return false;
    }

    private function aplicarSelectElegivelDispensaPt(array &$data): void
    {
        $gestor = Atribuicao::GESTOR->value;
        $substituto = Atribuicao::GESTOR_SUBSTITUTO->value;

        $data['select'] = $data['select'] ?? ['usuarios.*'];
        $data['select'][] = DB::raw(
            "EXISTS (
                SELECT 1
                FROM unidades_integrantes ui
                INNER JOIN unidades_integrantes_atribuicoes uia
                    ON uia.unidade_integrante_id = ui.id AND uia.deleted_at IS NULL
                INNER JOIN unidades u
                    ON u.id = ui.unidade_id AND u.deleted_at IS NULL
                WHERE ui.usuario_id = usuarios.id
                  AND ui.deleted_at IS NULL
                  AND u.executora = 1
                  AND uia.atribuicao IN ('{$gestor}', '{$substituto}')
            ) AS dispensa_pt_elegivel"
        );
    }

    public function proxySearch($query, &$data, &$text)
    {
        $data["where"][] = ["subordinadas", "==", true];
        return $this->proxyQuery($query, $data);
    }

    public function proxyStore(&$data, $unidade, $action)
    {
        $data["with"] = [];
        $data['cpf'] = UtilService::onlyNumbers($data['cpf']);
        $this->normalizeModalidadePgd($data);
        $this->normalizeDataNascimento($data);
        $this->removerEmailDaRequisicaoSeUsuarioInterno($data, $data['usuario_externo'] ?? null);

        unset($data['pedagio']);

        if (!empty($data['telefone']))
            $data['telefone'] = UtilService::onlyNumbers($data['telefone']);

        $this->buffer = ["integrantes" => UtilService::getNested($data, "integrantes")];
        $this->validarPerfil($data);
        $this->validarColaborador($data);
        return $data;
    }

    public function proxyUpdate($data, $unidade)
    {
        if (isset($data["with"])) {
            $data["with"] = [];
        }

        $this->normalizeModalidadePgd($data);
        $this->normalizeDataNascimento($data);

        if (array_key_exists('email', $data)) {
            $usuario = !empty($data['id'] ?? null) ? $this->usuarioRepository->findById($data['id']) : null;
            $this->removerEmailDaRequisicaoSeUsuarioInterno($data, $data['usuario_externo'] ?? ($usuario?->usuario_externo ?? null));
        }

        if (isset($data['cpf'])) {
            $data['cpf'] = UtilService::onlyNumbers($data['cpf']);
        }

        unset($data['pedagio']);
        $this->buffer = ["integrantes" => UtilService::getNested($data, "integrantes")];
        $this->validarPerfil($data);
        $this->validarColaborador($data);
        return $data;
    }

    public function proxyUpdateJson($data, $unidade)
    {
        $field = $data['field'] ?? null;
        if ($field !== 'email') {
            return $data;
        }

        $usuario = !empty($data['id'] ?? null) ? $this->usuarioRepository->findById($data['id']) : null;
        $isExterno = $this->parseUsuarioExterno($usuario?->usuario_externo ?? null);
        if ($isExterno !== false) {
            return $data;
        }

        throw new ValidateException("Apenas usuários externos podem alterar o e-mail.", 422);
    }

    public function extraUpdate($entity, $unidade)
    {
        $this->extraStore($entity, $unidade, ServiceBase::ACTION_EDIT);
    }

    public function proxyRows(&$rows)
    {
        foreach ($rows as $row) {
            $row["regramentos"] = $this->proxyRegramentos($row);
        }
        return $rows;
    }

    public function proxyRegramentos($row){
        return $row["lotacao"]
            ? array_map(fn($p) => $p["nome"], $this->unidadeService->regramentosAscendentes($row["lotacao"]->unidade_id))
            : [];
    }

    public function validateStore(&$data, $unidade, $action)
    {
        if($action == ServiceBase::ACTION_EDIT){
            $user = null;
            if(!empty($data['matricula']) && strlen($data['matricula']) > 50)
                throw new ValidateException("O campo de matrícula deve ter no máximo 50 caracteres", 422);
            if (empty($data["integrantes"][0]))
                throw new ValidateException("Selecione uma unidade!", 422);

            if (!array_key_exists('modalidade_pgd', $data)) {
                $user = $this->usuarioRepository->findById($data["id"]);

                $data['modalidade_pgd'] = $user?->modalidade_pgd;
            }

            if (array_key_exists('email', $data)) {
                $usuario = $user ?? (!empty($data["id"] ?? null) ? $this->usuarioRepository->findById($data["id"]) : null);
                $this->removerEmailDaRequisicaoSeUsuarioInterno($data, $data['usuario_externo'] ?? ($usuario?->usuario_externo ?? null));
            }
        }
        if ($action == ServiceBase::ACTION_INSERT) {
            $isExterno = $this->parseUsuarioExterno($data['usuario_externo'] ?? null);
            if ($isExterno === false) {
                throw new ValidateException("Usuário interno deve ser criado/atualizado via integração SIAPE.", 422);
            }

            if (empty($data["email"]))
                throw new ValidateException("O campo de e-mail é obrigatório", 422);
            if (empty($data["cpf"]))
                throw new ValidateException("O campo de CPF é obrigatório", 422);
            if (empty($data["integrantes"][0]))
                throw new ValidateException("Selecione uma unidade!", 422);

            $alreadyHas = $this->usuarioRepository->findByCpfOrEmail($data['cpf'], $data['email'], $data['id'] ?? null, true);

            if (!empty($alreadyHas)) {
                if ($alreadyHas->deleted_at) {
                    $this->removerVinculosUsuario($alreadyHas);
                    $data["id"] = $alreadyHas->id;
                    $data["cpf"] = $alreadyHas->cpf;
                    $data["email"] = $alreadyHas->email;

                    if (is_null($data['matricula'] ?? null)) {
                        $data['matricula'] = $alreadyHas->matricula;
                    }

                    $data["nome"] = $alreadyHas->nome;
                    $data["apelido"] = $alreadyHas->apelido;
                    $data["data_nascimento"] = $alreadyHas->data_nascimento;

                    if (isset($this->integracaoService)) {
                        $this->integracaoService->liberarEmailDuplicadoDefinindoComoNulo($data['email'], $data['matricula'], $alreadyHas->id);
                    }

                    $alreadyHas->deleted_at = null;
                    return $alreadyHas;
                } else {
                    throw new ValidateException("Já existe um usuário com mesmo e-mail ou CPF no sistema", 422);
                }
            }
            $this->validarPerfil($data);
            $this->validarColaborador($data);
        }
    }

    public function removerVinculosUsuario(&$usuario)
    {
        if (!empty($usuario)) {
            $this->usuarioRepository->removerVinculos($usuario->id);
            $usuario = $usuario->fresh();
        }
    }

    protected function findPerfil($id)
    {
        return $this->perfilRepository->find($id);
    }

    public function validarPerfil($data) : void
    {
        $perfilAutenticado = $this::loggedUser()->perfil;
        if(!isset($data['perfil_id'])){
            return;
        }
        $perfilNovo = $this->findPerfil($data['perfil_id']);

        $perfilAtual = !empty($data['id']) ? $this->getById($data)->perfil_id : null;

        $developer = $this->nivelAcessoService->getPerfilDesenvolvedor();
        if (empty($developer))
            throw new ServerException("ValidateUsuario", "Perfil de Desenvolvedor não encontrado no banco de dados");

        $developerId = $developer->id;
        if ($data['perfil_id'] != $perfilAtual) {
            // EPE-01: a regra de nível vale para TODOS os perfis (inclusive Colaborador,
            // nivel 6) — sem exceção. Atribuir a si/terceiros um perfil de nível menor
            // (mais privilegiado) que o do usuário autenticado é sempre bloqueado.
            if ($perfilNovo->nivel < $perfilAutenticado->nivel)
                throw new ServerException("ValidateUsuario", "Não é possível atribuir perfil superior ao do usuário logado.");
            if ($data["perfil_id"] == $developerId && !$this->isLoggedUserADeveloper())
                throw new ServerException("ValidateUsuario", "Tentativa de alterar o perfil de/para um Desenvolvedor");
            if ($perfilAtual == $developerId && !$this->isLoggedUserADeveloper())
                throw new ServerException("ValidateUsuario", "Tentativa de alterar o perfil de um Desenvolvedor");
        }
    }

    public function validarColaborador($data) : void
    {
        $usuarioExterno = $data['usuario_externo'] ?? null;
        if ($usuarioExterno === null) {
            return;
        }

        if (!isset($data['perfil_id'])) {
            throw new ServerException("ValidateUsuario", "ID do perfil não foi informado.");
        }

        $perfil = $this->findPerfil($data['perfil_id']);
        if (!$perfil) {
            throw new ServerException("ValidateUsuario", "Perfil não encontrado.");
        }

        if ($perfil->nivel < 6 && $usuarioExterno == 1) {
            throw new ServerException("ValidateUsuario", "Usuário externo não pode ter o nível de acesso: " . $perfil->nome);
        }
    }

    public function searchText($data)
    {
        $data = is_array($data) ? $data : [];
        $data['query'] = $data['query'] ?? '';
        $data['fields'] = $data['fields'] ?? [];
        $data['where'] = $data['where'] ?? [];
        $data['orderBy'] = $data['orderBy'] ?? [];

        if (!in_array('usuario_externo', $data['fields'])) {
            $data['fields'][] = 'usuario_externo';
        }

        $subordinadas = true;
        $where = [];
        foreach ($data['where'] as $condition) {
            if (is_array($condition) && ($condition[0] ?? null) === 'subordinadas') {
                $subordinadas = (bool) ($condition[2] ?? true);
                continue;
            }
            $where[] = $condition;
        }
        $data['where'] = $where;

        $condicaoDeletados = array_filter($data['where'], fn ($w) => is_array($w) && ($w[0] ?? null) === 'deleted_at');
        if (empty($condicaoDeletados)) {
            $data['where'][] = ['deleted_at', '==', null];
        }

        $usuario = parent::loggedUser();
        if ($usuario && !$usuario->hasPermissionTo("MOD_USER_TUDO")) {
            $unidadeIds = $usuario->areasTrabalho->pluck('unidade_id')->all();
            $data['where'][] = ['areasTrabalhoFilter', $unidadeIds, $subordinadas];
        }

        $rows = $this->usuarioRepository->search($data);

        $fieldsForOutput = array_values(array_filter($data['fields'], fn ($field) => $field !== 'usuario_externo'));

        $getFieldValue = static fn ($row, string $field) => data_get($row, $field);

        $values = [];
        foreach ($rows as $row) {
            $orderValues = array_map(
                fn ($order) => is_array($order) ? $getFieldValue($row, (string) ($order[0] ?? '')) : null,
                $data['orderBy']
            );

            $values[] = [
                (string) $getFieldValue($row, 'id'),
                array_map(fn ($field) => $getFieldValue($row, $field), $fieldsForOutput),
                $orderValues
            ];
        }

        return $values;
    }

    public function getById($data)
    {
        $id = is_array($data) ? $data['id'] : $data;
        $entity = $this->usuarioRepository->findById($id);

        if ($entity) {
            $rows = [$entity];
            $rows = method_exists($this, 'proxyRows') ? $this->proxyRows($rows) : $rows;
            if ($rows[0] instanceof Usuario) {
                $this->anexarUnidadesVinculadasPorCpf($rows[0]);
            }
            return $rows[0];
        } else {
            throw new NotFoundException("Id não encontrado");
        }
    }

    public function anexarUnidadesVinculadasPorCpf(Usuario $usuario): void
    {
        $cpf = strval($usuario->getAttribute('cpf') ?? '');

        if (empty($cpf)) {
            $usuario->setAttribute('unidades_vinculadas', []);
            return;
        }

        $usuarios = $this->usuarioRepository->findActivesByCpf($cpf);
        if ($usuarios->isEmpty()) {
            $usuario->setAttribute('unidades_vinculadas', []);
            return;
        }

        $unidadesVinculadasPayloadByKey = [];

        foreach ($usuarios as $usuarioPorCpf) {
            if (!$usuarioPorCpf instanceof Usuario) {
                continue;
            }

            $matricula = $usuarioPorCpf->getAttribute('matricula') ?? null;
            $situacaoFuncional = $usuarioPorCpf->getAttribute('situacao_funcional') ?? null;

            $integrantes = $this->unidadeIntegranteRepository
                ->findAllComAtribuicoesAtivasByUsuario(strval($usuarioPorCpf->id));

            foreach ($integrantes as $integrante) {
                if (!$integrante instanceof UnidadeIntegrante) {
                    continue;
                }

                $unidade = $integrante->unidade;
                if ($unidade === null) {
                    continue;
                }

                $key = strval($unidade->id) . '|' . strval($matricula ?? '');

                if (isset($unidadesVinculadasPayloadByKey[$key])) {
                    continue;
                }

                $unidadesVinculadasPayloadByKey[$key] = [
                    'id' => $unidade->id,
                    'sigla' => $unidade->sigla,
                    'unidade_antiga' => (bool) $unidade->unidade_antiga,
                    'situacao_funcional' => $situacaoFuncional,
                    'matricula' => $matricula,
                    'emProcessoDeInativacao' => (bool) $this->siapeBlackListServidorRepository->findByCpfAndOptionalMatricula(
                        $cpf,
                        $matricula
                    ),
                ];
            }
        }

        $unidadesVinculadasPayload = array_values($unidadesVinculadasPayloadByKey);

        usort($unidadesVinculadasPayload, function (array $a, array $b): int {
            $siglaComparison = strval($a['sigla'] ?? '') <=> strval($b['sigla'] ?? '');
            if ($siglaComparison !== 0) {
                return $siglaComparison;
            }
            return strval($a['matricula'] ?? '') <=> strval($b['matricula'] ?? '');
        });

        $usuario->setAttribute('unidades_vinculadas', $unidadesVinculadasPayload);
    }

    public function consultaCpfSiapeXml($cpf)
    {
        return $this->buscaServidor($cpf);
    }

    public function consultaCPFSiape(string $cpf): array
    {
        [$dadosFuncionaisArray, $dadosPessoaisArray] = $this->buscaServidor($cpf);

        $codigoOrgao = CodigoOrgaoService::atual();
        $unidadesPorCodigo = $this->unidadeRepository
            ->findAllByCodigoOrgaoCodigos(
                $codigoOrgao,
                array_values(array_unique(array_map(
                    static fn (array $item): string => (string) ($item['codUorgExercicio'] ?? ''),
                    $dadosFuncionaisArray
                )))
            )
            ->keyBy('codigo');

        $dadosFuncionaisArray = array_map(function($item) use ($unidadesPorCodigo) {
            $unidade = $unidadesPorCodigo->get((string) ($item['codUorgExercicio'] ?? ''));
            $item['unidadeSigla'] = $unidade instanceof Unidade ? $unidade->sigla : null;
            return $item;
        }, $dadosFuncionaisArray);

        return [
            'pessoais'    => $dadosPessoaisArray,
            'funcionais'  => $dadosFuncionaisArray,
        ];
    }

    public function consultaCPFSipec(string $cpf): array
    {
        $sipecService = new SipecService();
        $servidorRaw = $sipecService->buscarServidorPorCpf($cpf);

        if (!$servidorRaw) {
            throw new \Exception("Servidor com CPF {$cpf} não encontrado no SIPEC.");
        }

        $dto = ServidorSipecDTO::fromServidor($servidorRaw);
        $dadosPessoais = $dto['dadosPessoais'];

        $vinculos = array_map(function($vinculo) {
            $item = $vinculo->toDadosFuncionais();
            $unidade = $this->unidadeRepository->findByCodigo($item['codUorgExercicio'] ?? '');
            $item['unidadeSigla'] = $unidade?->sigla;
            return $item;
        }, $dto['vinculos']);

        return [
            'pessoais'    => $dadosPessoais,
            'funcionais'  => $vinculos,
        ];
    }

    public function atualizaPedagio($data)
    {
        $usuario = $this->usuarioRepository->findById($data['usuario_id']);
        if (empty($usuario)) {
            throw new ValidateException("Usuário não encontrado", 422);
        }

        $this->usuarioRepository->update($usuario->id, [
            'data_inicial_pedagio' => Carbon::parse($data['data_inicial_pedagio']),
            'data_final_pedagio' => Carbon::parse($data['data_final_pedagio']),
            'tipo_pedagio' => $data['tipo_pedagio']
        ]);

        return $this->usuarioRepository->findById($data['usuario_id']);
    }

    public function removePedagio($data)
    {
        $usuario = $this->usuarioRepository->findById($data['usuario_id']);
        if (empty($usuario)) {
            throw new ValidateException("Usuário não encontrado", 422);
        }

        $this->usuarioRepository->update($usuario->id, [
            'data_inicial_pedagio' => null,
            'data_final_pedagio' => null,
            'tipo_pedagio' => null
        ]);

        return $this->usuarioRepository->findById($data['usuario_id']);
    }

    public function ativarTemporariamente($data)
    {
        $usuario = $this->usuarioRepository->findById($data['usuario_id']);
        $participanteId = $this->nivelAcessoService->getPerfilParticipante()->id;

        if (empty($usuario)) {
            throw new ValidateException("Usuário não encontrado", 422);
        }

        $this->usuarioRepository->update($usuario->id, [
            'situacao_siape' => UsuarioSituacaoSiape::ATIVO_TEMPORARIO->value,
            'justicativa_ativacao_temporaria' => $data['justificativa'],
            'data_ativacao_temporaria' => Carbon::now(),
            'perfil_id' => $participanteId
        ]);

        return $this->usuarioRepository->findById($data['usuario_id']);
    }

    public function matriculas($cpf) : Collection
    {
        $cpf = strval($cpf ?? '');
        $usuarios = $this->usuarioRepository->findAllByCpf($cpf);

        if ($usuarios->isEmpty()) {
            throw new ValidateException("Nenhum usuário encontrado com o CPF informado.", 404);
        }

        foreach ($usuarios as $usuario) {
            if (!$usuario instanceof Usuario) {
                continue;
            }

            $matricula = $usuario->getAttribute('matricula') ?? null;

            $usuario->setAttribute(
                'emProcessoDeInativacao',
                (bool) $this->siapeBlackListServidorRepository->findByCpfAndOptionalMatricula($cpf, $matricula)
            );
        }

        return $usuarios;
    }

    public function unidadesVinculadas($cpf) : Collection
    {
        $unidades = $this->usuarioRepository->getUnidadesVinculadas($cpf);

        if ($unidades->isEmpty()) {
            throw new ValidateException("Nenhum usuário encontrado com o CPF informado.", 404);
        }

        return $unidades;
    }

    /**
     * Seleciona a unidade atual do usuário na sessão e persiste em {@see Usuario::$config}.
     *
     * @param  array{unidade_id: string, matricula?: string|null}  $data
     * @return array{status: string, unidade: \App\Models\Unidade|null}
     *
     * @throws \Exception Quando o usuário não possui área de trabalho na unidade informada.
     */
    public function selecionaUnidade(Request $request, Usuario $usuarioLogado, array $data): array
    {
        Auth::shouldUse('web');

        $usuario = $this->autenticarPorMatricula($request, $usuarioLogado, $data['matricula'] ?? null);

        $usuario = $this->usuarioRepository->findWithAreaTrabalho($usuario->id, $data['unidade_id']);

        if (!$usuario || !$this->usuarioPossuiAreaTrabalhoNaUnidade($usuario)) {
            throw new \Exception('Unidade não encontrada no usuário');
        }

        $request->session()->put('unidade_id', $data['unidade_id']);

        $this->usuarioRepository->updateConfig($usuario->id, $data['unidade_id']);

        return [
            'status'  => 'OK',
            'unidade' => $this->unidadeRepository->findById($data['unidade_id']),
        ];
    }

    private function autenticarPorMatricula(Request $request, Usuario $usuarioAtual, ?string $matricula): Usuario
    {
        if (empty($matricula)) {
            return $usuarioAtual;
        }

        $usuarioMatricula = $this->usuarioRepository->findByMatricula($matricula);

        if ($usuarioMatricula && $usuarioMatricula->id !== $usuarioAtual->id) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            Auth::guard('web')->loginUsingId($usuarioMatricula->id, remember: false);
            $request->session()->regenerate();

            return $usuarioMatricula;
        }

        return $usuarioAtual;
    }

    private function usuarioPossuiAreaTrabalhoNaUnidade(Usuario $usuario): bool
    {
        return !empty($usuario->areasTrabalho?->first()?->id);
    }

    /**
     * Retorna pendências de chefia para o usuário logado ou para o usuário informado.
     *
     * Agrupa pendências de avaliação e assinatura ligadas às unidades gerenciadas,
     * incluindo unidades subordinadas, e permite filtrar por uma unidade específica
     * quando ela está dentro das unidades gerenciadas pelo usuário.
     *
     * @param string|null $usuarioId ID do usuário alvo; se nulo usa o usuário logado.
     * @param string|null $unidadeId ID da unidade para restringir a busca.
     * @return array{
     *   registrosExecucao:\Illuminate\Support\Collection,
     *   planosTrabalhoAssinatura:\Illuminate\Support\Collection,
     *   planosEntregaAvaliacao:\Illuminate\Support\Collection,
     *   planosEntregaHomologacao:\Illuminate\Support\Collection,
     *   entregasPlanoEntregaExecucao:\Illuminate\Support\Collection
     * }
     */
    public function pendenciasChefe(?string $usuarioId = null, ?string $unidadeId = null)
    {
        $usuario_id = $usuarioId ?? $this->loggedUser()?->id;
        if (!$usuario_id) {
            return [
                'registrosExecucao' => new Collection(),
                'planosTrabalhoAssinatura' => new Collection(),
                'planosEntregaAvaliacao' => new Collection(),
                'planosEntregaHomologacao' => new Collection(),
                'entregasPlanoEntregaExecucao' => new Collection()
            ];
        }

        $diasAvaliacaoRegistroExecucao = config('petrvs.dias-avaliacao-registro-execucao', 21);
        $unidades = $this->unidadeRepository->getUnidadesGerenciadas($usuario_id);

        $unidades_ids = $unidades->pluck('id')->toArray();
        if ($unidadeId && in_array($unidadeId, $unidades_ids, true)) {
            $unidades_ids = [$unidadeId];
        }

        $unidadesFilhas = $this->unidadeRepository->getSubordinadas($unidades_ids);
        $unidadesFilhasIds = $unidadesFilhas->pluck('id')->toArray();

        // 1. Registros de execução aguardando avaliação
        $dataCorte = Carbon::now()->subDays($diasAvaliacaoRegistroExecucao);
        $registrosExecucao = $this->planoTrabalhoConsolidacaoRepository->getPendentesAvaliacao($unidades_ids, $unidadesFilhasIds, $usuario_id, $dataCorte);

        // 2. Planos de trabalho aguardando assinatura
        $planosTrabalhoAssinatura = $this->planoTrabalhoRepository->getPlanosTrabalhoAssinatura($unidades_ids, $unidadesFilhasIds, $usuario_id);

        // 3. Planos de entrega aguardando avaliação
        $planosEntregaAvaliacao = $this->planoEntregaRepository->getPlanosEntregaAvaliacao($unidadesFilhasIds, PlanoEntrega::DATA_MUDANCA_REGRA_PE);

        // 4. Planos de entrega aguardando homologação
        $planosEntregaHomologacao = $this->planoEntregaRepository->getPlanosEntregaHomologacao($unidadesFilhasIds);

        // 5. Entregas de planos de entrega que precisam ter progresso
        $entregasPlanoEntregaExecucao = $this->planoEntregaRepository->getEntregasPlanoEntregaExecucao($unidadesFilhasIds, PlanoEntrega::DATA_MUDANCA_REGRA_PE);

        return [
            'registrosExecucao' => $registrosExecucao,
            'planosTrabalhoAssinatura' => $planosTrabalhoAssinatura,
            'planosEntregaAvaliacao' => $planosEntregaAvaliacao,
            'planosEntregaHomologacao' => $planosEntregaHomologacao,
            'entregasPlanoEntregaExecucao' => $entregasPlanoEntregaExecucao
        ];
    }
}
