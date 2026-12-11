<?php

namespace App\Services;

use App\Exceptions\ServerException;
use App\Facades\SiapeLog;
use App\Models\UnidadeIntegranteAtribuicao;
use App\Models\Unidade;
use App\Models\UnidadeIntegrante;
use App\Models\IntegracaoServidor;
use App\Models\Usuario;
use App\Repository\UnidadeIntegranteAtribuicaoRepository;
use App\Repository\UnidadeIntegranteRepository;
use App\Repository\UnidadeRepository;
use App\Repository\UsuarioRepository;
use App\Services\ServiceBase;
use App\Services\Siape\Unidade\Integracao;
use App\Support\VisibilidadePerfilDesenvolvedor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * @property UsuarioService $usuarioService
 * @property UnidadeService $unidadeService
 */
class UnidadeIntegranteService extends ServiceBase
{
  private UsuarioRepository $usuarioRepository;
  public function __construct($collection = null)
  {
     parent::__construct($collection);
     $this->usuarioRepository = app(UsuarioRepository::class);
  }

  public function carregarIntegrantes($unidadeId, $usuarioId)
  {
    $result = [];
    /** @var Unidade|null $unidade */
    $unidade = empty($unidadeId) ? null : Unidade::with('integrantes.usuario.perfil')->find($unidadeId);
    /** @var Usuario|null $usuario */
    $usuario = empty($usuarioId) ? null : Usuario::find($usuarioId);

    /** @phpstan-ignore-next-line */
    $dataModificacao = $usuario ? ($usuario->integracaoServidor instanceof IntegracaoServidor ? $usuario->integracaoServidor->data_modificacao : '') : '';

    if (!empty($unidadeId) && empty($unidade)) throw new ServerException("ValidateIntegrante", "Unidade não encontrada no banco");
    if (!empty($usuarioId) && empty($usuario)) throw new ServerException("ValidateIntegrante", "Usuário não encontrado no banco");

    $ocultaDesenvolvedor = $unidade !== null
      && !VisibilidadePerfilDesenvolvedor::podeVer(self::loggedUser());

    foreach (($unidade ? $unidade->integrantes ?? [] : $usuario->unidadesIntegrantes ?? []) as $vinculo) {

      $unidadeOuUsuarioDoVinculo = $unidade ? $vinculo->usuario : $vinculo->unidade;

      if ($ocultaDesenvolvedor && VisibilidadePerfilDesenvolvedor::deveOcultar($vinculo->usuario)) {
        continue;
      }

      if(empty($unidadeOuUsuarioDoVinculo)){
        Log::alert("Usuario ou unidade com vinculo inválido no banco de dados",[$vinculo]);
        continue;
      }

      $result[$unidadeOuUsuarioDoVinculo->id] = [
        "id" => $unidade ? $vinculo->usuario->id : $vinculo->unidade->id,
        "matricula" => $unidade ? $vinculo->usuario->matricula : null,
        "usuario_nome" => $unidade ? ($vinculo->usuario->nome_social ?? $vinculo->usuario->nome) : null,
        "usuario_apelido" => $unidade ? $vinculo->usuario->apelido : null,
        "usuario_url_foto" => $unidade ? $vinculo->usuario->url_foto : null,
        "unidade_nome" => $usuario ? $vinculo->unidade->nome : null,
        "unidade_sigla" => $usuario ? $vinculo->unidade->sigla : null,
        "unidade_codigo" => $usuario ? $vinculo->unidade->codigo : null,
        "atribuicoes" => $vinculo->usuario->unidadeIntegranteAtribuicoes($vinculo->unidade->id)->map(fn ($a) => $a->atribuicao),
        'data_modificacao' => $dataModificacao,
        'usuario_externo' => $unidade ? $vinculo->usuario->usuario_externo : false,
        'regramentos' => $usuario ? $this->unidadeService->regramentosAscendentes($vinculo->unidade->id) : [],
      ];
    }
    return ['rows' => array_values(array_filter($result, fn ($vinculo) => count($vinculo["atribuicoes"]) > 0))];
  }

  private function trataUsuarioExcluido(string $usuarioId, Unidade $unidade)
  {
    $usuario = $this->usuarioRepository->findById($usuarioId, true);

    if($usuario->usuario_externo == 1){
      SiapeLog::error('Usuário externo excluído não pode ser integrante de uma unidade', ['usuario' => $usuario, 'unidade' => $unidade]);
      throw new ServerException("ValidateIntegrante", "Usuário externo excluído não pode ser integrante de uma unidade");
    }
    SiapeLog::info('Usuário excluído restaurado', ['usuario' => $usuario, 'unidade' => $unidade]);
    $this->usuarioRepository->restore($usuario->id);
  }

  
  public function salvarIntegrantes(array $vinculos, bool $transaction = true, bool $preservarAtribuicoesExistentes = false): array
  {
    $result = [];
    foreach ($vinculos as $vinculo) {
      try {
        /** @var Usuario|null $usuario */
        $usuario = $this->usuarioRepository->findById($vinculo["usuario_id"]);
        $unidade = Unidade::where('id', $vinculo["unidade_id"])->whereNull('data_inativacao')->first();

        if(($vinculo['_status'] ?? null) === 'DELETE') continue;
        
        if (empty($usuario)) {
          $this->trataUsuarioExcluido($vinculo["usuario_id"], $unidade);
        }
        
        if (empty($unidade)) {
            SiapeLog::error('Unidade não encontrada ou está inativada ao processar vínculo', ['vinculo' => $vinculo]);
            throw new ServerException("ValidateIntegrante", "Unidade não encontrada ou está inativada. Por favor, remova o vínculo.");
        }
        
        //FIXME Isso aqui não deveria estar aqui.
        if (!empty($vinculo['_metadata']['perfil_id'])) $this->usuarioService->update(['id' => $usuario->id, 'perfil_id' => $vinculo['_metadata']['perfil_id']], $unidade);

        
      } catch (Throwable $e) {
        report($e);
        throw $e;
      }
    }
    try {
        /** @var Integracao $integracao */
        $integracao = app(Integracao::class, [
            'vinculos' => $vinculos,
            'unidadeIntegranteRepository' => app(UnidadeIntegranteRepository::class),
            'unidadeIntegranteAtribuicaoRepository' => app(UnidadeIntegranteAtribuicaoRepository::class),
            'usuarioRepository' => app(UsuarioRepository::class),
            'unidadeRepository' => app(UnidadeRepository::class),
            'preservarAtribuicoesExistentes' => $preservarAtribuicoesExistentes,
        ]);
        $integracao->setTransaction($transaction); 
        $integracao->processar();
        $alteracoesFinais = $integracao->getAtribuicoesFinais();
        array_merge($result, $alteracoesFinais);
    } catch (Throwable $e) {
        report($e);
        throw $e;
    }
    return $result;
  }

  /**
   * @deprecated não utilizar essa função, será descontinuada.
   *
   * @param array $atribuicoes
   * @param string|null $nome
   * @return void
   */
  public function validarAtribuicoes($atribuicoes, ?string $nome = null)
  {
    if (count(array_intersect(['GESTOR', 'GESTOR_SUBSTITUTO', 'GESTOR_DELEGADO'], $atribuicoes)) > 1) throw new ServerException("ValidateIntegrante", "A um mesmo servidor $nome só pode ser atribuída uma função de gestor, para uma mesma Unidade!");
  }
}
