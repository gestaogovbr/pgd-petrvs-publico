<?php

declare(strict_types=1);

namespace App\Rules;

use Carbon\Carbon;
use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Arr;

/**
 * Valida que a data do atributo é igual ou anterior a uma data de referência.
 *
 * A referência pode ser o nome de um campo irmão (ex.: `data_fim`) — com
 * suporte a campos aninhados (`filters.data_fim`) — ou uma data literal. Isso
 * substitui a regra nativa `before_or_equal:<campo>`, que força o Carbon a tentar
 * parsear o NOME do campo como data antes de resolver o valor, emitindo o warning
 * "DateTime::modify(): Failed to parse time string". Aqui o nome do campo nunca
 * chega ao parser: lemos diretamente o valor do campo irmão a partir dos dados em
 * validação e só usamos o parâmetro como data se o campo não existir.
 */
class BeforeOrEqualField implements ValidationRule, DataAwareRule
{
    /** @var array<string, mixed> */
    private array $data = [];

    public function __construct(
        private readonly string $otherField,
        private readonly string $message = 'A data deve ser igual ou anterior à data de referência.',
    ) {
    }

    /** @param array<string, mixed> $data */
    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        // Campo irmão quando existir; caso contrário, o parâmetro é tratado como
        // uma data literal de referência.
        $other = Arr::has($this->data, $this->otherField)
            ? Arr::get($this->data, $this->otherField)
            : $this->otherField;

        if (blank($value) || blank($other)) {
            return;
        }

        $valueDate = $this->parse($value);
        $otherDate = $this->parse($other);

        if ($valueDate === null || $otherDate === null) {
            return;
        }

        if ($valueDate->gt($otherDate)) {
            $fail($this->message);
        }
    }

    private function parse(mixed $value): ?Carbon
    {
        if (! is_string($value) && ! is_numeric($value)) {
            return null;
        }

        // Quando o campo de referência está ausente, o nome do campo vira "data literal";
        // Carbon::parse emitiria warning antes de lançar. date_parse não emite.
        if (is_string($value) && date_parse($value)['error_count'] > 0) {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (\Throwable) {
            return null;
        }
    }
}
