<?php

namespace Database\Seeders;

use App\Models\Usuario;
use App\Models\Entidade;
use App\Models\Perfil;
use App\Models\Unidade;
use App\Models\UnidadeIntegrante;
use App\Models\UnidadeIntegranteAtribuicao;
use Illuminate\Database\Seeder;
use App\Services\NivelAcessoService;
use Illuminate\Support\Facades\Log;
class UsuarioSeeder extends Seeder
{
  /**
   * Run the database seeds.
   *
   * @return void
  */
  public $timenow;
  public $nivelAcessoService;

  public function __construct()
  {
    $this->timenow = now();
    $this->nivelAcessoService = new NivelAcessoService();
  }

  public function run()
  {
    $perfilDesenvolvedorId =$this->nivelAcessoService->getPerfilDesenvolvedor()->id;
    $usuarios_desenvolvedores = [
      [
        'email' => 'geisimar.rech87@gmail.com',
        'nome' => 'Geisimar Rech',
        'cpf' => '01798651106',
        'apelido' => 'Geisimar',
        'perfil_id' => $perfilDesenvolvedorId,
        'modalidade_pgd' => 'presencial',
        'sexo' => 'MASCULINO',
        'is_admin' => true,
      ],
      [
        'email' => 'rickgrana@gmail.com',
        'nome' => 'Ricardo Grana de Lima',
        'cpf' => '74065505291',
        'apelido' => 'Grana',
        'perfil_id' => $perfilDesenvolvedorId,
        'modalidade_pgd' => 'presencial',
        'sexo' => 'MASCULINO',
        'is_admin' => true,
      ],
      [
        'email' => 'guibitar@gmail.com',
        'nome' => 'Guilherme Bitar',
        'cpf' => '01914276167',
        'apelido' => 'Guilherme',
        'perfil_id' => $perfilDesenvolvedorId,
        'modalidade_pgd' => 'presencial',
        'sexo' => 'MASCULINO',
        'is_admin' => true,
      ],
      [
        'email' => 'cimei.teixeira@gmail.com',
        'nome' => 'Cimei Teixeira',
        'cpf' => '48321770100',
        'apelido' => 'Cimei',
        'perfil_id' => $perfilDesenvolvedorId,
        'modalidade_pgd' => 'presencial',
        'sexo' => 'MASCULINO',
        'is_admin' => true,
      ],
      [
        'email' => 'juliane.perini@mds.gov.br',
        'nome' => 'Juliane Helriguel de Melo Perini',
        'cpf' => '78232848120',
        'apelido' => 'Juliane',
        'perfil_id' => $perfilDesenvolvedorId,
        'modalidade_pgd' => 'presencial',
        'sexo' => 'FEMININO',
        'is_admin' => true,
      ],
      [
        'email' => 'thais.brito@economia.gov.br',
        'nome' => 'Thaís Barral de Oliveira Brito',
        'cpf' => '82162492504',
        'apelido' => 'Thais',
        'perfil_id' => $perfilDesenvolvedorId,
        'modalidade_pgd' => 'presencial',
        'sexo' => 'FEMININO',
        'is_admin' => true,
      ],
      [
        'email' => 'bruno.santos@firstbps.com.br',
        'nome' => 'Bruno',
        'cpf' => '11555557759',
        'apelido' => 'Bruno',
        'perfil_id' => $perfilDesenvolvedorId,
        'modalidade_pgd' => 'presencial',
        'sexo' => 'MASCULINO',
        'is_admin' => true,
      ],
      [
        'email' => 'gabriel.s.domingos@gestao.gov.br',
        'nome' => ' Gabriel Marcos da Silva',
        'cpf' => '44239586003',
        'apelido' => 'Gabriel',
        'perfil_id' => $perfilDesenvolvedorId,
        'modalidade_pgd' => 'presencial',
        'sexo' => 'MASCULINO',
        'is_admin' => true,
      ],
      [
        'email' => 'diego.braga@gestao.gov.br',
        'nome' => ' Diego Braga',
        'cpf' => '02559875101',
        'apelido' => 'Diego',
        'perfil_id' => $perfilDesenvolvedorId,
        'modalidade_pgd' => 'presencial',
        'sexo' => 'MASCULINO',
        'is_admin' => true,
      ],
       [
        'email' => 'amanda.melo@gestao.gov.br',
        'nome' => ' Amanda Alves De Melo',
        'cpf' => '01859875246',
        'apelido' => 'Amanda',
        'perfil_id' => $perfilDesenvolvedorId,
        'modalidade_pgd' => 'presencial',
        'sexo' => 'FEMININO',
        'is_admin' => true,
       ],
       [
        'email' => 'rhuan.rodrigues@gestao.gov.br',
        'nome' => ' Rhuan Maciel Rodrigues',
        'cpf' => '13968027469',
        'apelido' => 'Rhuan',
        'perfil_id' => $perfilDesenvolvedorId,
        'modalidade_pgd' => 'presencial',
        'sexo' => 'MASCULINO',
        'is_admin' => true,
       ],
       [
        'email' => 'leon.siqueira@dataprev.gov.br',
        'nome' => ' Leon Siqueira',
        'cpf' => env('CPF_LEON', ''),
        'apelido' => 'Leon',
        'perfil_id' => $perfilDesenvolvedorId,
        'modalidade_pgd' => 'presencial',
        'sexo' => 'MASCULINO',
        'is_admin' => true,
      ],
      [
        'email' => 'lucas.desousa@dataprev.gov.br',
        'nome' => ' Lucas de Sousa',
        'cpf' => env('CPF_LUCAS', ''),
        'apelido' => 'Lucas',
        'perfil_id' => $perfilDesenvolvedorId,
        'modalidade_pgd' => 'presencial',
        'sexo' => 'MASCULINO',
        'is_admin' => true,
      ],
      [
        'email' => 'jose.francelino@dataprev.gov.br',
        'nome' => ' José Davi Viana',
        'cpf' => env('CPF_DAVI', ''),
        'apelido' => 'Davi',
        'perfil_id' => $perfilDesenvolvedorId,
        'modalidade_pgd' => 'presencial',
        'sexo' => 'MASCULINO',
        'is_admin' => true,
      ],
      [
        'email' => env('EMAIL_ALEXANDRE', ''),
        'nome' => 'Alexandre Schlottgen',
        'cpf' => env('CPF_ALEXANDRE', ''),
        'apelido' => 'Alexandre',
        'perfil_id' => $perfilDesenvolvedorId,
        'modalidade_pgd' => 'presencial',
        'sexo' => 'MASCULINO',
        'is_admin' => true,
      ],
      [
        'email' => env('EMAIL_TAYNAH', ''),
        'nome' => 'Taynah Rosa Bastos',
        'cpf' => env('CPF_TAYNAH', ''),
        'apelido' => 'Taynah',
        'perfil_id' => $perfilDesenvolvedorId,
        'modalidade_pgd' => 'presencial',
        'sexo' => 'FEMININO',
        'is_admin' => true,
      ]
    ];

    $cpfsParaExcluir = ['05182319177', '05210244121'];
    Usuario::whereIn('cpf', $cpfsParaExcluir)->delete();

    $usuario = Usuario::onlyTrashed()->where('cpf', '40921185898')->first();
    if ($usuario) {
      $usuario->restore();
    }

    $entidade = Entidade::first();
    // Operação de inserção de usuários desenvolvedores
    if ($entidade) {
        $unidade_pai = Unidade::where('entidade_id', $entidade->id)->first();
    }

    foreach ($usuarios_desenvolvedores as $usuario) {
      try {

        $user = Usuario::where('cpf', $usuario['cpf'])->first() ?? new Usuario();
        $matricula = $user->exists && filled($user->matricula)
          ? $user->matricula
          : str_pad((string) random_int(1000000, 9999999), 7, '0', STR_PAD_LEFT);
        $user->fill([
          'email' => $usuario['email'],
          'nome' => $usuario['nome'],
          'cpf' => $usuario['cpf'],
          'apelido' => $usuario['apelido'],
          'perfil_id' => $usuario['perfil_id'],
          'matricula' => $matricula,
          'uf' => 'DF',
          'sexo' => $usuario['sexo'],
          'modalidade_pgd' => $usuario['modalidade_pgd'] ?? null,
          'data_modificacao' => $this->timenow,
        ]);
        $user->save();
        // EPE-02: is_admin fora do fillable — escrita apenas via caminho autorizado
        $user->setAdminFlag((bool) $usuario['is_admin']);

        if (!$user->lotacoes()->exists() && $unidade_pai) {
          $integrante = UnidadeIntegrante::withTrashed()->firstOrCreate([
            'unidade_id' => $unidade_pai->id,
            'usuario_id' => $user->id,
          ]);
          if ($integrante->trashed()) {
            $integrante->restore();
          }

          $atribuicao = UnidadeIntegranteAtribuicao::withTrashed()->firstOrCreate([
            'atribuicao' => 'LOTADO',
            'unidade_integrante_id' => $integrante->id,
          ]);
          if ($atribuicao->trashed()) {
            $atribuicao->restore();
          }
        }
      } catch (\Exception $e) {
        Log::error('Erro ao semear usuário desenvolvedor', [
          'cpf' => $usuario['cpf'] ?? null,
          'email' => $usuario['email'] ?? null,
          'nome' => $usuario['nome'] ?? null,
          'erro' => $e->getMessage(),
        ]);
        continue;
      }

    }

    try {
      $rafael = Usuario::where('email', 'rafaelstibery@gmail.com')->first();
      if ($rafael) {
        $rafael->update(['cpf' => '05210244121']);
      }

      $gabriel = Usuario::where('email', 'gabriel.s.domingos@gestao.gov.br')->first();
      if ($gabriel) {
        $gabriel->update(['cpf' => '06737232167']);
      }
    } catch (\Exception $e) {
      // Tratar exceção se necessário, mas continuar o processo
    }


    $cpfAlexandre = env('CPF_ALEXANDRE');
    if ($cpfAlexandre) {
      Usuario::where('cpf', $cpfAlexandre)->update(['is_admin' => true]);
    }
  }
}
