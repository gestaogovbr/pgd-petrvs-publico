<?php

namespace App\Services;

use Google\Client;
use Throwable;

/**
 * Valida ID tokens do login Google.
 *
 * O client_id é o do tenant atual (login_google_client_id, definido no panel-admin).
 * Só aceita tokens cuja audiência (aud) seja igual a esse valor e cujo e-mail esteja verificado.
 */
class GoogleService
{
    private const ERRO_TOKEN_INVALIDO = 'Token do Google inválido.';
    private const ERRO_CLIENT_ID_NAO_CONFIGURADO = 'Google Client ID não configurado para a entidade.';
    private const ERRO_EMAIL_NAO_VERIFICADO = 'E-mail do Google não verificado.';

    private ?string $client_id = null;

    private ?Client $client;

    /**
     * @param array|null  $config Configuração com a chave client_id (padrão: client_id do tenant atual)
     * @param Client|null $client Cliente Google usado na verificação (injetável para testes)
     */
    function __construct(?array $config = null, ?Client $client = null) {
        $this->client_id = $config['client_id'] ?? null;
        $this->client = $client;
    }

    private function getClientId(): string
    {
        return (string) ($this->client_id ?? tenant()?->login_google_client_id ?? '');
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
        $clientId = $this->getClientId();

        if (empty($clientId)) {
            return ['error' => self::ERRO_CLIENT_ID_NAO_CONFIGURADO];
        }

        try {
            $payload = $this->getClient($clientId)->verifyIdToken((string) $token);
        } catch (Throwable $e) {
            return ['error' => self::ERRO_TOKEN_INVALIDO];
        }

        if (!is_array($payload) || ($payload['aud'] ?? null) !== $clientId) {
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

    private function getClient(string $clientId): Client
    {
        return $this->client ?? new Client(['client_id' => $clientId]);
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
