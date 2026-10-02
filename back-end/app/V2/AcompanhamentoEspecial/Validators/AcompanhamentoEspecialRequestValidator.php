<?php

declare(strict_types=1);

namespace App\V2\AcompanhamentoEspecial\Validators;

use App\V2\AcompanhamentoEspecial\AcompanhamentoEspecialConstantes;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class AcompanhamentoEspecialRequestValidator
{
    /**
     * @return array<string, mixed>
     */
    public static function index(Request $request): array
    {
        $validator = Validator::make($request->all(), [
            'agrupamento' => ['nullable', 'string', 'in:' . AcompanhamentoEspecialConstantes::AGRUPAMENTO_UNIDADE . ',' . AcompanhamentoEspecialConstantes::AGRUPAMENTO_CATEGORIA],
            'unidade_id' => ['nullable', 'uuid'],
            'categoria_id' => ['nullable', 'string'],
            'order_by' => ['nullable', 'string'],
            'order_dir' => ['nullable', 'string', 'in:asc,desc'],
            'filters' => ['sometimes', 'array'],
            'filters.entregaNome' => ['sometimes', 'nullable', 'string', 'max:255'],
            'filters.demandanteHierarquia' => ['sometimes', 'nullable', 'string', 'max:255'],
            'filters.destinatario' => ['sometimes', 'nullable', 'string', 'max:255'],
            'filters.data_inicio' => ['sometimes', 'nullable', 'string', 'max:40'],
            'filters.data_fim' => ['sometimes', 'nullable', 'string', 'max:40'],
            'filters.meta_planejado' => ['sometimes', 'nullable', 'string', 'max:80'],
            'filters.meta_alcancado' => ['sometimes', 'nullable', 'string', 'max:80'],
            'filters.situacao' => ['sometimes', 'nullable', 'string', 'max:40'],
            'filters.plano_rotulo' => ['sometimes', 'nullable', 'string', 'max:255'],
            'filters.categoria_nome' => ['sometimes', 'nullable', 'string', 'max:100'],
        ]);

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        return $validator->validated();
    }

    /**
     * @return array<string, mixed>
     */
    public static function categoria(Request $request): array
    {
        $validator = Validator::make($request->all(), [
            'nome' => ['required', 'string', 'max:' . AcompanhamentoEspecialConstantes::NOME_CATEGORIA_MAX_LENGTH],
            'entrega_id' => ['nullable', 'uuid'],
        ]);

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        $validated = $validator->validated();
        $validated['nome'] = trim((string) $validated['nome']);

        return $validated;
    }

    /**
     * @return array<string, mixed>
     */
    public static function associarCategoria(Request $request): array
    {
        $validator = Validator::make($request->all(), [
            'categoria_id' => ['nullable', 'uuid'],
        ]);

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        return $validator->validated();
    }

    /**
     * @return array<string, mixed>
     */
    public static function marcacoes(Request $request): array
    {
        $validator = Validator::make($request->all(), [
            'entrega_ids' => ['nullable', 'array'],
            'entrega_ids.*' => ['uuid'],
        ]);

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        return $validator->validated();
    }
}
