<?php

namespace App\Services;

use Google\Client;
use Throwable;

/**
 * Valida ID tokens do login Google.
 *
 * Exige GOOGLE_CLIENT_ID no .env (config/google.php): só aceita tokens cuja
 * audiência (aud) seja igual a esse valor e cujo e-mail esteja verificado.
 */
class GoogleService
{
    private const ERRO_TOKEN_INVALIDO = 'Token do Google inválido.';
    private const ERRO_CLIENT_ID_NAO_CONFIGURADO = 'GOOGLE_CLIENT_ID não configurado.';
    private const ERRO_EMAIL_NAO_VERIFICADO = 'E-mail do Google não verificado.';

    private $client_id;

    private ?Client $client;

    /**
     * @param array|null  $config Configuração com a chave client_id (padrão: config('google'))
     * @param Client|null $client Cliente Google usado na verificação (injetável para testes)
     */
    function __construct($config = null, ?Client $client = null) {
        $gapi_config = $config ?: config('google');
        $this->client_id = $gapi_config['client_id'];
        $this->client = $client;
    }

    /**
     * Obtem a credencial pelo Token id do gapi.
     * Valida assinatura, emissor, expiração e audiência (client_id) e exige e-mail verificado.
     *
     * @param string $token  Token de login do gapi
     * @return array  Claims do token (email, sub, name, picture, ...) ou ["error" => string]
     */
    function verifyToken($token = '')
    {
        if (empty($this->client_id)) {
            return ['error' => self::ERRO_CLIENT_ID_NAO_CONFIGURADO];
        }

        try {
            $payload = $this->getClient()->verifyIdToken((string) $token);
        } catch (Throwable $e) {
            return ['error' => self::ERRO_TOKEN_INVALIDO];
        }

        if (!is_array($payload) || ($payload['aud'] ?? null) !== $this->client_id) {
            return ['error' => self::ERRO_TOKEN_INVALIDO];
        }

        if (empty($payload['email']) || empty($payload['sub'])) {
            return ['error' => self::ERRO_TOKEN_INVALIDO];
        }

        if (!$this->isEmailVerificado($payload)) {
            return ['error' => self::ERRO_EMAIL_NAO_VERIFICADO];
        }

        return $payload;
    }

    private function getClient(): Client
    {
        return $this->client ??= new Client(['client_id' => $this->client_id]);
    }

    private function isEmailVerificado(array $payload): bool
    {
        $verificado = $payload['email_verified'] ?? false;

        return $verificado === true || $verificado === 'true';
    }

    /**
     * Obtem o IP da requisição
     *
     * @param Usuario $usuario Usuário model
     * @param mixed $credencial  Dados retornados do login
     */
    public function fillUsuarioWithCredential(&$usuario, $credencial) {
        $usuario->password = null; //Hash::make($credencial["email"]);
        $usuario->email = $credencial["email"];
        $usuario->nome = $credencial["name"];
        $usuario->id_google = $credencial["sub"];
        $usuario->apelido = $credencial["name"];
    }
}
