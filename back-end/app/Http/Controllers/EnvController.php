<?php

namespace App\Http\Controllers;

use App\Exceptions\Contracts\IBaseException;
use App\Models\EnvVariable;
use App\Support\EnvFileContent;
use App\Support\EnvVariableAllowlist;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

class EnvController extends Controller {

    private const NIVEL_ADMINISTRADOR_PAINEL = 1;

    private function isAdministradorPainel(): bool
    {
        return Auth::guard('painel')->user()?->nivel == self::NIVEL_ADMINISTRADOR_PAINEL;
    }

    private function respostaNaoAutorizado()
    {
        return response()->json(['error' => 'Você não tem permissão para acessar variáveis de ambiente.'], 403);
    }

    public function query(Request $request)
    {
        if (!$this->isAdministradorPainel()) {
            return $this->respostaNaoAutorizado();
        }

        try {
            $envVariables = EnvVariable::whereIn('name', EnvVariableAllowlist::nomes())->get();

            $envPath = base_path('.env');

            if (!File::exists($envPath)) {
                return response()->json(['error' => 'Arquivo .env não encontrado.'], 404);
            }

            $envContent = File::get($envPath);

            $envValues = [];
            foreach (explode("\n", $envContent) as $line) {
                if (strpos($line, '=') !== false) {
                    [$key, $value] = explode('=', $line, 2);
                    $envValues[trim($key)] = trim($value);
                }
            }

            // 5. Substitua o valor do banco de dados pelo valor do .env
            foreach ($envVariables as $variable) {
                if (array_key_exists($variable->name, $envValues)) {
                    $variable->value = $envValues[$variable->name];
                }
            }

            // 6. Retorne a resposta com os valores atualizados
            return response()->json(['success' => true, 'data' => $envVariables]);

        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()]);
        } catch (Throwable $e) {
            $dataError = throwableToArrayLog($e);
            Log::error($dataError);
            return response()->json(['error' => "Codigo ".$dataError['code'].": Ocorreu um erro inesperado."]);
        }
    }


    public function update(Request $request)
    {
        if (!$this->isAdministradorPainel()) {
            return $this->respostaNaoAutorizado();
        }

        $request->validate([
            'name' => 'required|string',
            'value' => 'required|string',
        ]);

        if (!EnvVariableAllowlist::permite($request->input('name'))) {
            return response()->json(['error' => 'Variável de ambiente não permitida para alteração.'], 403);
        }

        $envVariable = EnvVariable::where('name', $request->name)->first();

        if (!$envVariable) {
            return response()->json(['error' => 'Env variable not found'], 404);
        }

        $key = $request->input('name');
        $newValue = $request->input('value');
        $envPath = base_path('.env');

        if (!File::exists($envPath)) {
            return response()->json(['error' => 'Arquivo .env não encontrado.'], 404);
        }

        try {
            $envContent = EnvFileContent::upsert(File::get($envPath), $key, $newValue);
        } catch (InvalidArgumentException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        $envVariable->value = $newValue;
        $envVariable->save();

        try {
            File::put($envPath, $envContent);
            Artisan::call('config:clear');
            Log::info('Variável de ambiente alterada pelo painel.', [
                'variavel' => $key,
                'usuario_painel_id' => Auth::guard('painel')->id(),
            ]);
            return response()->json(['success' => "Variável '{$key}' atualizada com sucesso. Novo valor: {$newValue}"]);
        } catch (Throwable $e) {
            $dataError = throwableToArrayLog($e);
            Log::error($dataError);
            return response()->json(['error' => "Codigo ".$dataError['code'].": Ocorreu um erro inesperado."]);
        }
    }
}
