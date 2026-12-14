<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;

class SeederController extends Controller
{
    /**
     * BE-003: nome de classe PHP (do PR 2851) — rejeita nomes malformados
     * antes de qualquer uso, inclusive nas mensagens de resposta.
     */
    private const SEEDER_NAME_PATTERN = '/^[A-Za-z_][A-Za-z0-9_]*$/';

    /**
     * BE-003: tenants ids são definidos no painel (ex.: mgi, mgiip, tmgi) e viram
     * nome de banco de dados (tenancy prefix + id), então aceita apenas caracteres
     * seguros: letras, dígitos, underscore e hífen. Um id ou lista separada por
     * vírgula; qualquer outro caractere é rejeitado (antes ia sem validação para
     * exec()). Retorna [ids válidos, id inválido ou null].
     */
    private const TENANT_ID_PATTERN = '/^[A-Za-z0-9_-]{1,64}$/';

    private function validarTenantsIds(mixed $id): array
    {
        // cast do PR 2851: request pode trazer id numérico como int
        $id = is_int($id) ? (string) $id : $id;

        if (!is_string($id) || trim($id) === '') {
            return [[], null];
        }

        $ids = [];
        foreach (array_map('trim', explode(',', $id)) as $umId) {
            if (preg_match(self::TENANT_ID_PATTERN, $umId) !== 1) {
                return [[], $umId];
            }
            $ids[] = $umId;
        }

        return [$ids, null];
    }

    /**
     * BE-003: além do formato, o tenant precisa existir — do contrário o
     * tenants:run lança TenantCouldNotBeIdentifiedById (500 sem contexto).
     */
    private function filtrarTenantsExistentes(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $existentes = [];
        $repository = app(\App\Repository\TenantRepository::class);
        foreach ($ids as $umId) {
            if ($repository->findById($umId) !== null) {
                $existentes[] = $umId;
            }
        }

        return $existentes;
    }

    /**
     * @return \Illuminate\Http\JsonResponse
     */
    public function index()
    {
        $seederPath = database_path('seeders');
        $files = \File::allFiles($seederPath);
        $seeders = [];
        $excluirSeeders = [
            'SeederExcluido1',
            'SeederExcluido2'
        ];

        foreach ($files as $file) {
            $seederName = $file->getFilenameWithoutExtension();
            if (!in_array($seederName, $excluirSeeders)) {
                $seeders[] = $seederName;
            }
        }

        return response()->json($seeders, Response::HTTP_OK);
    }

    /**
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function execute(Request $request)
    {
        $seederName = $request->input('seeder');
        $id = $request->has('id') ? $request->input('id') : null;

        // BE-003 (do PR 2851): nome de seeder com formato de classe válido;
        // mensagem genérica para não refletir o valor enviado.
        if (!is_string($seederName) || preg_match(self::SEEDER_NAME_PATTERN, $seederName) !== 1) {
            return response()->json(['error' => 'Nome de seeder inválido.'], Response::HTTP_BAD_REQUEST);
        }

        $seederClass = "Database\\Seeders\\$seederName";

        if (class_exists($seederClass)) {
            // BE-003: exec() com shell + interpolação de $id permitia command
            // injection. Artisan::call não passa por shell (mais forte que o
            // escapeshellarg do PR, que mantinha o exec); os tenants ids são
            // validados por whitelist e o option force=1 é repassado ao
            // db:seed (confirmaToProceed), substituindo o "echo yes |".
            [$tenantsIds, $idInvalido] = $this->validarTenantsIds($id);
            if ($idInvalido !== null) {
                return response()->json(['error' => 'Identificador de tenant inválido.'], Response::HTTP_BAD_REQUEST);
            }

            $tenantsExistentes = $this->filtrarTenantsExistentes($tenantsIds);
            if ($tenantsIds !== [] && $tenantsExistentes === []) {
                return response()->json(['error' => 'Tenant não encontrado.'], Response::HTTP_BAD_REQUEST);
            }

            $parametros = [
                'commandname' => 'db:seed',
                '--option' => ['class=' . $seederClass, 'force=1'],
            ];
            if ($tenantsIds !== []) {
                $parametros['--tenants'] = $tenantsExistentes;
            }

            $diretorioAtual = getcwd();
            chdir(base_path());
            $exitCode = Artisan::call('tenants:run', $parametros);
            $output = Artisan::output();
            chdir($diretorioAtual);

            if ($exitCode !== 0) {
                return response()->json(['error' => "Falha ao executar o seeder $seederName.", 'output' => $output], Response::HTTP_INTERNAL_SERVER_ERROR);
            }

            return response()->json(['message' => "Seeder $seederName executado com sucesso.", 'output' => $output], Response::HTTP_OK);
        } else {
            return response()->json(['error' => "Seeder $seederName não existe."], Response::HTTP_BAD_REQUEST);
        }
    }
}
