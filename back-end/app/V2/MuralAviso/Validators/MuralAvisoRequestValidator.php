<?php

declare(strict_types=1);

namespace App\V2\MuralAviso\Validators;

use App\Enums\MuralAvisoDestinatario;
use App\Rules\AfterOrEqualField;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MuralAvisoRequestValidator
{
    private const MAX_CONTEUDO = 2500;

    private const MESSAGES = [
        'titulo.required' => 'O título é obrigatório.',
        'titulo.max' => 'O título deve ter no máximo 255 caracteres.',
        'conteudo.required' => 'O conteúdo é obrigatório.',
        'conteudo.max' => 'O conteúdo deve ter no máximo :max caracteres.',
        'destinatario.required' => 'O destinatário é obrigatório.',
        'destinatario.in' => 'O destinatário informado é inválido.',
        'data_publicacao.required' => 'A data de publicação é obrigatória.',
        'data_publicacao.date' => 'A data de publicação deve ser uma data válida.',
        'data_expiracao.required' => 'A data de expiração é obrigatória.',
        'data_expiracao.date' => 'A data de expiração deve ser uma data válida.',
    ];

    /**
     * @return array<string, mixed>
     */
    public static function store(Request $request): array
    {
        $limitePublicacao = now()->subMinutes(5)->format('Y-m-d H:i:s');

        return $request->validate([
            'titulo' => ['required', 'string', 'max:255'],
            'conteudo' => ['required', 'string', 'max:' . self::MAX_CONTEUDO],
            'destinatario' => ['required', 'string', Rule::in(array_column(MuralAvisoDestinatario::cases(), 'value'))],
            'tenant_id' => ['nullable', 'string'],
            'data_publicacao' => ['required', 'date', new AfterOrEqualField($limitePublicacao, 'A data de publicação deve ser a partir do momento atual.')],
            'data_expiracao' => ['required', 'date', new AfterOrEqualField('data_publicacao', 'A data de expiração deve ser igual ou posterior à data de publicação.')],
        ], self::MESSAGES);
    }

    /**
     * @return array<string, mixed>
     */
    public static function update(Request $request): array
    {
        $limitePublicacao = now()->subMinutes(5)->format('Y-m-d H:i:s');

        return $request->validate([
            'titulo' => ['required', 'string', 'max:255'],
            'conteudo' => ['required', 'string', 'max:' . self::MAX_CONTEUDO],
            'destinatario' => ['required', 'string', Rule::in(array_column(MuralAvisoDestinatario::cases(), 'value'))],
            'tenant_id' => ['nullable', 'string'],
            'data_publicacao' => ['required', 'date', new AfterOrEqualField($limitePublicacao, 'A data de publicação deve ser a partir do momento atual.')],
            'data_expiracao' => ['required', 'date', new AfterOrEqualField('data_publicacao', 'A data de expiração deve ser igual ou posterior à data de publicação.')],
        ], self::MESSAGES);
    }

    /**
     * @return array<string, mixed>
     */
    public static function index(Request $request): array
    {
        return $request->validate([
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public static function pendentes(Request $request): array
    {
        return $request->validate([
            'incluir_lidos' => ['nullable', 'boolean'],
        ]);
    }
}
