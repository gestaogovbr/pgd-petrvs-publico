<?php

declare(strict_types=1);

namespace App\Exceptions;

use Exception;
use Symfony\Component\HttpFoundation\Response;

/**
 * Erro de validação de domínio que, além da mensagem (`{"error": <string>}`),
 * carrega os erros estruturados por contexto (`{"errors": { <chave>: [<mensagens>] }}`).
 *
 * Permite que o cliente renderize os erros diretamente, sem parsear uma string
 * delimitada. Mantém o campo `error` para compatibilidade com os consumidores que
 * já leem apenas a mensagem (ex.: toast global).
 */
class DomainValidationException extends ValidateException
{
    /**
     * @param array<string, list<string>> $errors contexto (ex.: id da Entrega) => mensagens
     */
    public function __construct(
        string $message = '',
        private readonly array $errors = [],
        int $code = Response::HTTP_UNPROCESSABLE_ENTITY,
        ?Exception $previous = null,
    ) {
        parent::__construct($message, $code, $previous);
    }

    /**
     * @return array<string, list<string>>
     */
    public function getErrors(): array
    {
        return $this->errors;
    }
}
