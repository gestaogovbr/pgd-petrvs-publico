<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response; // Adicione esta linha
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;

class SeederController extends Controller
{
    private const SEEDER_NAME_PATTERN = '/^[A-Za-z_][A-Za-z0-9_]*$/';
    private const TENANT_ID_PATTERN = '/^[A-Za-z0-9_-]+$/';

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
        $id = is_int($id) ? (string) $id : $id;

        if (!is_string($seederName) || preg_match(self::SEEDER_NAME_PATTERN, $seederName) !== 1) {
            return response()->json(['error' => 'Nome de seeder inválido.'], Response::HTTP_BAD_REQUEST);
        }
        if (!empty($id) && (!is_string($id) || preg_match(self::TENANT_ID_PATTERN, $id) !== 1)) {
            return response()->json(['error' => 'Identificador de tenant inválido.'], Response::HTTP_BAD_REQUEST);
        }

        $seederClass = "Database\\Seeders\\$seederName"; 

        if (class_exists($seederClass)) {
            $diretorioAtual = getcwd();
            chdir(base_path());
            $seedCommand = 'echo yes | php artisan tenants:run db:seed --option=' . escapeshellarg('class=' . $seederClass) . (empty($id) ? '' : ' --tenants=' . escapeshellarg($id));
            exec($seedCommand, $output);
            chdir($diretorioAtual);

            return response()->json(['message' => "Seeder $seederName executado com sucesso.", 'output' => $output], Response::HTTP_OK);
        } else {
            return response()->json(['error' => "Seeder $seederName não existe."], Response::HTTP_BAD_REQUEST);
        }
    }
}
