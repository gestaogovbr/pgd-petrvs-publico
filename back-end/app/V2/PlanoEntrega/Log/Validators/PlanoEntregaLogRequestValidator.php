<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Log\Validators;

use App\Rules\AfterOrEqualField;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PlanoEntregaLogRequestValidator
{
    /** @return array<string, mixed> */
    public static function index(Request $request): array
    {
        return $request->validate([
            'page' => ['sometimes', 'integer', 'min:1'],
            'size' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'filters' => ['sometimes', 'array'],
            'filters.usuario_id' => ['sometimes', 'nullable', 'uuid'],
            'filters.usuario_nome' => ['sometimes', 'nullable', 'string', 'max:255'],
            'filters.data_inicio' => ['sometimes', 'nullable', 'date'],
            'filters.data_fim' => ['sometimes', 'nullable', 'date', new AfterOrEqualField('filters.data_inicio', 'A data de fim deve ser igual ou posterior à data de início.')],
            'filters.event' => ['sometimes', 'nullable', 'string', Rule::in(['created', 'updated', 'deleted'])],
            'filters.search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'filters.modelo' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);
    }
}
