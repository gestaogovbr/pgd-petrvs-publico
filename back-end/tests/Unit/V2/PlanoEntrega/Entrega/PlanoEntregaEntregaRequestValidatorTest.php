<?php

namespace Tests\Unit\V2\PlanoEntrega\Entrega;

use App\V2\PlanoEntrega\Entrega\Validators\PlanoEntregaEntregaRequestValidator;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

uses(TestCase::class);

/**
 * Testes do RequestValidator da Modal Dados da Entrega.
 *
 * Cada teste está ancorado nas Regras de Negócio (RN01-RN60) do card
 * "Modal Dados da Entrega". Os testes foram escritos exclusivamente a partir
 * das regras, NÃO a partir da implementação atual — servindo para revelar
 * desacordos entre a API desenvolvida e o regramento.
 */

/**
 * Payload base considerado válido conforme as regras.
 * Nomes de campos seguem o contrato atual da API V2.
 */
function payloadEntregaValido(array $overrides = []): array
{
    return array_merge([
        'descricao_entrega' => 'Relatório elaborado',
        'descricao' => 'Elaboração do relatório trimestral de acompanhamento.',
        'data_inicio' => '2026-01-01',
        'data_fim' => '2026-06-30',
        'iniciar_automaticamente' => false,
        'tipo_meta' => 'QUANTIDADE',
        'meta_valor' => 20,
        'progresso_inicio' => 5,
        'descricao_meta' => 'Percentual de servidores capacitados em relação ao total previsto.',
        'repeticao_ativa' => false,
        'repeticao_valor' => null,
        'repeticao_unidade' => null,
        'demandante_id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
        'destinatario' => 'Diretoria de Gestão de Pessoas',
    ], $overrides);
}

function validarRequest(array $payload): array
{
    $request = Request::create('/', 'POST', $payload);

    return PlanoEntregaEntregaRequestValidator::store($request);
}

describe('PlanoEntregaEntregaRequestValidator - Modal Dados da Entrega', function () {

    // ── Campos obrigatórios (RN04) ──────────────────────────────────────

    describe('RN04 - obrigatoriedade dos campos', function () {

        test('valida com sucesso quando todos os campos obrigatórios estão preenchidos', function () {
            $validado = validarRequest(payloadEntregaValido());

            expect($validado)->toHaveKeys([
                'descricao_entrega', 'descricao', 'data_inicio', 'data_fim',
                'meta_valor', 'descricao_meta', 'demandante_id', 'destinatario',
            ]);
        });

        test('RN04 - Nome da Entrega é obrigatório', function () {
            $payload = payloadEntregaValido();
            unset($payload['descricao_entrega']);
            validarRequest($payload);
        })->throws(ValidationException::class);

        test('RN04 - Descrição da Entrega é obrigatória', function () {
            $payload = payloadEntregaValido();
            unset($payload['descricao']);
            validarRequest($payload);
        })->throws(ValidationException::class);

        test('RN04 - Início previsto é obrigatório', function () {
            $payload = payloadEntregaValido();
            unset($payload['data_inicio']);
            validarRequest($payload);
        })->throws(ValidationException::class);

        test('RN04 - Fim previsto é obrigatório', function () {
            $payload = payloadEntregaValido();
            unset($payload['data_fim']);
            validarRequest($payload);
        })->throws(ValidationException::class);

        test('RN04 - Meta é obrigatória', function () {
            $payload = payloadEntregaValido();
            unset($payload['meta_valor']);
            validarRequest($payload);
        })->throws(ValidationException::class);

        test('RN04 - Descrição da Meta é obrigatória', function () {
            $payload = payloadEntregaValido();
            unset($payload['descricao_meta']);
            validarRequest($payload);
        })->throws(ValidationException::class);

        test('RN04 - Demandante é obrigatório', function () {
            $payload = payloadEntregaValido();
            unset($payload['demandante_id']);
            validarRequest($payload);
        })->throws(ValidationException::class);

        test('RN04 - Destinatário é obrigatório', function () {
            $payload = payloadEntregaValido();
            unset($payload['destinatario']);
            validarRequest($payload);
        })->throws(ValidationException::class);

        test('RN04.I - Toggle Iniciar Automaticamente NÃO é obrigatório', function () {
            $payload = payloadEntregaValido();
            unset($payload['iniciar_automaticamente']);
            $validado = validarRequest($payload);

            expect($validado)->toBeArray();
        });

        test('RN04.II - Configuração de Repetição NÃO é obrigatória (toggle desligado)', function () {
            $payload = payloadEntregaValido();
            unset($payload['repeticao_ativa'], $payload['repeticao_valor'], $payload['repeticao_unidade']);
            $validado = validarRequest($payload);

            expect($validado)->toBeArray();
        });
    });

    // ── Nome da Entrega (RN05) ──────────────────────────────────────────

    describe('RN05 - Nome da Entrega (texto simples, máx 200)', function () {

        test('RN05 - aceita exatamente 200 caracteres', function () {
            $validado = validarRequest(payloadEntregaValido([
                'descricao' => str_repeat('a', 200),
            ]));

            expect($validado['descricao'])->toHaveLength(200);
        });

        test('RN05 - rejeita 201 caracteres', function () {
            validarRequest(payloadEntregaValido([
                'descricao' => str_repeat('a', 201),
            ]));
        })->throws(ValidationException::class);
    });

    // ── Descrição da Entrega (RN07) ─────────────────────────────────────

    describe('RN07 - Descrição da Entrega (texto simples, multilinha, máx 500)', function () {

        test('RN07 - aceita exatamente 500 caracteres', function () {
            $validado = validarRequest(payloadEntregaValido([
                'descricao_entrega' => str_repeat('a', 500),
            ]));

            expect($validado['descricao_entrega'])->toHaveLength(500);
        });

        test('RN07 - rejeita 501 caracteres', function () {
            validarRequest(payloadEntregaValido([
                'descricao_entrega' => str_repeat('a', 501),
            ]));
        })->throws(ValidationException::class);

        test('RN07 - aceita múltiplas linhas', function () {
            $validado = validarRequest(payloadEntregaValido([
                'descricao_entrega' => "Linha 1\nLinha 2\nLinha 3",
            ]));

            expect($validado['descricao_entrega'])->toContain("\n");
        });
    });

    // ── Datas / RN09, RN12, RN15 ────────────────────────────────────────

    describe('RN09/RN12/RN15 - Datas de início e fim', function () {

        test('RN15 - aceita fim igual ao início', function () {
            $validado = validarRequest(payloadEntregaValido([
                'data_inicio' => '2026-01-01',
                'data_fim' => '2026-01-01',
            ]));

            expect($validado['data_fim'])->toBe('2026-01-01');
        });

        test('RN15 - aceita fim posterior ao início', function () {
            $validado = validarRequest(payloadEntregaValido([
                'data_inicio' => '2026-01-01',
                'data_fim' => '2026-12-31',
            ]));

            expect($validado)->toBeArray();
        });

        test('RN15 - rejeita fim anterior ao início', function () {
            validarRequest(payloadEntregaValido([
                'data_inicio' => '2026-06-30',
                'data_fim' => '2026-01-01',
            ]));
        })->throws(ValidationException::class);

        test('RN09 - rejeita data de início inválida', function () {
            validarRequest(payloadEntregaValido([
                'data_inicio' => 'nao-e-data',
            ]));
        })->throws(ValidationException::class);
    });

    // ── Tipo de meta (RN24-A) ───────────────────────────────────────────

    describe('RN24-A - Tipo de meta restrito a Quantidade e Percentual', function () {

        test('RN24-A - aceita QUANTIDADE', function () {
            $validado = validarRequest(payloadEntregaValido(['tipo_meta' => 'QUANTIDADE']));
            expect($validado['tipo_meta'])->toBe('QUANTIDADE');
        });

        test('RN24-A - aceita PORCENTAGEM', function () {
            $validado = validarRequest(payloadEntregaValido(['tipo_meta' => 'PORCENTAGEM']));
            expect($validado['tipo_meta'])->toBe('PORCENTAGEM');
        });

        test('RN24-A - tipo de meta é obrigatório', function () {
            $payload = payloadEntregaValido();
            unset($payload['tipo_meta']);
            validarRequest($payload);
        })->throws(ValidationException::class);

        test('RN24-A - rejeita tipo VALOR (não cadastrável no fluxo v2)', function () {
            validarRequest(payloadEntregaValido(['tipo_meta' => 'VALOR']));
        })->throws(ValidationException::class);

        test('RN24-A - rejeita tipo QUALITATIVO (não cadastrável no fluxo v2)', function () {
            validarRequest(payloadEntregaValido(['tipo_meta' => 'QUALITATIVO']));
        })->throws(ValidationException::class);
    });

    // ── Meta (RN22, RN23) ───────────────────────────────────────────────

    describe('RN22/RN23 - Meta (numérico positivo, até 2 casas decimais, sem %)', function () {

        test('RN22 - aceita inteiro positivo', function () {
            $validado = validarRequest(payloadEntregaValido(['meta_valor' => 20]));
            expect((float) $validado['meta_valor'])->toBe(20.0);
        });

        test('RN22 - aceita uma casa decimal', function () {
            $validado = validarRequest(payloadEntregaValido(['meta_valor' => 20.5]));
            expect((float) $validado['meta_valor'])->toBe(20.5);
        });

        test('RN22 - aceita duas casas decimais', function () {
            $validado = validarRequest(payloadEntregaValido(['meta_valor' => 20.55]));
            expect((float) $validado['meta_valor'])->toBe(20.55);
        });

        test('RN22 - rejeita três casas decimais', function () {
            validarRequest(payloadEntregaValido(['meta_valor' => 20.555]));
        })->throws(ValidationException::class);

        test('RN22 - rejeita valor zero (não positivo)', function () {
            validarRequest(payloadEntregaValido(['meta_valor' => 0]));
        })->throws(ValidationException::class);

        test('RN22 - rejeita valor negativo', function () {
            validarRequest(payloadEntregaValido(['meta_valor' => -5]));
        })->throws(ValidationException::class);

        test('RN23 - rejeita símbolo percentual (%)', function () {
            validarRequest(payloadEntregaValido(['meta_valor' => '20%']));
        })->throws(ValidationException::class);
    });

    // ── Progresso ao início deste plano (RN24-C/D) ──────────────────────

    describe('RN24-C/D - Progresso ao início (numérico positivo, até 1 casa decimal)', function () {

        test('RN24-D - aceita zero', function () {
            $validado = validarRequest(payloadEntregaValido(['progresso_inicio' => 0]));
            expect((float) $validado['progresso_inicio'])->toBe(0.0);
        });

        test('RN24-D - aceita uma casa decimal', function () {
            $validado = validarRequest(payloadEntregaValido(['progresso_inicio' => 12.5]));
            expect((float) $validado['progresso_inicio'])->toBe(12.5);
        });

        test('RN24-C - progresso ao início é obrigatório', function () {
            $payload = payloadEntregaValido();
            unset($payload['progresso_inicio']);
            validarRequest($payload);
        })->throws(ValidationException::class);

        test('RN24-D - rejeita valor negativo', function () {
            validarRequest(payloadEntregaValido(['progresso_inicio' => -1]));
        })->throws(ValidationException::class);

        test('RN24-D - rejeita duas casas decimais', function () {
            validarRequest(payloadEntregaValido(['progresso_inicio' => 12.55]));
        })->throws(ValidationException::class);
    });

    // ── Descrição da Meta (RN25) ────────────────────────────────────────

    describe('RN25 - Descrição da Meta (texto simples, multilinha, máx 200)', function () {

        test('RN25 - aceita exatamente 200 caracteres', function () {
            $validado = validarRequest(payloadEntregaValido([
                'descricao_meta' => str_repeat('a', 200),
            ]));

            expect($validado['descricao_meta'])->toHaveLength(200);
        });

        test('RN25 - rejeita 201 caracteres', function () {
            validarRequest(payloadEntregaValido([
                'descricao_meta' => str_repeat('a', 201),
            ]));
        })->throws(ValidationException::class);
    });

    // ── Repetição da Meta (RN31-34) ─────────────────────────────────────

    describe('RN31-34 - Configuração da Repetição da Meta', function () {

        test('RN32 - valor de repetição obrigatório quando toggle ativo', function () {
            validarRequest(payloadEntregaValido([
                'repeticao_ativa' => true,
                'repeticao_valor' => null,
                'repeticao_unidade' => 'MES',
            ]));
        })->throws(ValidationException::class);

        test('RN32 - unidade de repetição obrigatória quando toggle ativo', function () {
            validarRequest(payloadEntregaValido([
                'repeticao_ativa' => true,
                'repeticao_valor' => 1,
                'repeticao_unidade' => null,
            ]));
        })->throws(ValidationException::class);

        test('RN33 - valor de repetição deve ser inteiro positivo (rejeita zero)', function () {
            validarRequest(payloadEntregaValido([
                'repeticao_ativa' => true,
                'repeticao_valor' => 0,
                'repeticao_unidade' => 'MES',
            ]));
        })->throws(ValidationException::class);

        test('RN33 - valor de repetição rejeita decimal', function () {
            validarRequest(payloadEntregaValido([
                'repeticao_ativa' => true,
                'repeticao_valor' => 1.5,
                'repeticao_unidade' => 'MES',
            ]));
        })->throws(ValidationException::class);

        test('RN34 - aceita unidade DIA', function () {
            $validado = validarRequest(payloadEntregaValido([
                'repeticao_ativa' => true,
                'repeticao_valor' => 1,
                'repeticao_unidade' => 'DIA',
            ]));
            expect($validado['repeticao_unidade'])->toBe('DIA');
        });

        test('RN34 - aceita unidade SEMANA', function () {
            $validado = validarRequest(payloadEntregaValido([
                'repeticao_ativa' => true,
                'repeticao_valor' => 1,
                'repeticao_unidade' => 'SEMANA',
            ]));
            expect($validado['repeticao_unidade'])->toBe('SEMANA');
        });

        test('RN34 - aceita unidade MES', function () {
            $validado = validarRequest(payloadEntregaValido([
                'repeticao_ativa' => true,
                'repeticao_valor' => 1,
                'repeticao_unidade' => 'MES',
            ]));
            expect($validado['repeticao_unidade'])->toBe('MES');
        });

        test('RN34 - rejeita unidade fora da lista (ex: ANO)', function () {
            validarRequest(payloadEntregaValido([
                'repeticao_ativa' => true,
                'repeticao_valor' => 1,
                'repeticao_unidade' => 'ANO',
            ]));
        })->throws(ValidationException::class);
    });

    // ── Demandante (RN44/RN45) e Destinatário (RN47) ────────────────────

    describe('RN44-48 - Demandante e Destinatário', function () {

        test('RN44/RN45 - Demandante deve ser identificador de unidade (uuid)', function () {
            validarRequest(payloadEntregaValido([
                'demandante_id' => 'não-é-uuid',
            ]));
        })->throws(ValidationException::class);

        test('RN47 - Destinatário aceita exatamente 100 caracteres', function () {
            $validado = validarRequest(payloadEntregaValido([
                'destinatario' => str_repeat('a', 100),
            ]));

            expect($validado['destinatario'])->toHaveLength(100);
        });

        test('RN47 - Destinatário rejeita 101 caracteres', function () {
            validarRequest(payloadEntregaValido([
                'destinatario' => str_repeat('a', 101),
            ]));
        })->throws(ValidationException::class);
    });
});
