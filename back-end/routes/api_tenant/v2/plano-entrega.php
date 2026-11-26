<?php

use App\V2\PlanoEntrega\PlanoEntregaController as PlanoEntregaV2;
use App\V2\PlanoEntrega\Entrega\PlanoEntregaEntregaController as PlanoEntregaEntregaV2;
use App\V2\PlanoEntrega\Entrega\RegistroExecucao\PlanoEntregaEntregaRegistroExecucaoController as RegistroExecucaoV2;
use App\V2\PlanoEntrega\Entrega\Vinculo\VinculoController as VinculoV2;
use App\V2\PlanoEntrega\Entrega\Etiqueta\EtiquetaController as EtiquetaV2;
use App\V2\PlanoEntrega\Entrega\Etapa\EtapaController as EtapaV2;
use App\V2\PlanoEntrega\Log\PlanoEntregaLogController as PlanoEntregaLogV2;
use App\V2\PlanoEntrega\Ciencia\PlanoEntregaCienciaController as PlanoEntregaCienciaV2;
use App\V2\PlanoEntrega\Contribuicao\PlanoEntregaContribuicaoController as PlanoEntregaContribuicaoV2;
use Illuminate\Support\Facades\Route;

Route::get('plano-entrega/listagem', [PlanoEntregaV2::class, 'index']);

// #2461 RN29-RN31: pendências de ciência de alterações do Plano de Entregas.
Route::get('plano-entrega/ciencias', [PlanoEntregaCienciaV2::class, 'index']);
Route::patch('plano-entrega/ciencias/{cienciaId}/confirmar', [PlanoEntregaCienciaV2::class, 'confirmar'])->whereUuid('cienciaId');

Route::post('plano-entrega', [PlanoEntregaV2::class, 'store']);
Route::get('plano-entrega', [PlanoEntregaV2::class, 'buscarPorUnidade']);
Route::get('plano-entrega/avaliacao-pendente', [PlanoEntregaV2::class, 'avaliacaoPendente']);
Route::get('plano-entrega/homologacao-pendente', [PlanoEntregaV2::class, 'homologacaoPendente']);
Route::get('plano-entrega/registro-execucao-atraso', [PlanoEntregaV2::class, 'registroExecucaoAtraso']);
Route::get('plano-entrega/vigentes', [PlanoEntregaV2::class, 'vigentes']);
Route::get('plano-entrega/{planoEntregaId}/entrega', [PlanoEntregaV2::class, 'buscarEntregasPorPlano'])->whereUuid('planoEntregaId');
Route::get('plano-entrega/{planoEntregaId}/entrega/{entregaId}', [PlanoEntregaEntregaV2::class, 'show'])->whereUuid('planoEntregaId')->whereUuid('entregaId');
Route::get('plano-entrega/{planoEntregaId}/entrega/{entregaId}/legado', [PlanoEntregaEntregaV2::class, 'legado'])->whereUuid('planoEntregaId')->whereUuid('entregaId');
Route::get('plano-entrega/{planoEntregaId}/entrega/{entregaId}/registro-execucao-individual', [PlanoEntregaEntregaV2::class, 'registrosExecucaoIndividuais'])->whereUuid('planoEntregaId')->whereUuid('entregaId');
Route::get('plano-entrega/{planoEntregaId}/entrega/{entregaId}/elegiveis-ponto-focal', [PlanoEntregaEntregaV2::class, 'elegiveisPontoFocal'])->whereUuid('planoEntregaId')->whereUuid('entregaId');
Route::post('plano-entrega/{planoEntregaId}/entrega', [PlanoEntregaEntregaV2::class, 'store'])->whereUuid('planoEntregaId');
Route::put('plano-entrega/{planoEntregaId}/entrega/{entregaId}', [PlanoEntregaEntregaV2::class, 'update'])->whereUuid('planoEntregaId')->whereUuid('entregaId');
Route::delete('plano-entrega/{planoEntregaId}/entrega/{entregaId}', [PlanoEntregaEntregaV2::class, 'destroy'])->whereUuid('planoEntregaId')->whereUuid('entregaId');
Route::patch('plano-entrega/{planoEntregaId}/entrega/{entregaId}/ponto-focal', [PlanoEntregaEntregaV2::class, 'definirPontoFocal'])->whereUuid('planoEntregaId')->whereUuid('entregaId');
Route::patch('plano-entrega/{planoEntregaId}/entrega/{entregaId}/iniciar', [PlanoEntregaEntregaV2::class, 'iniciar'])->whereUuid('planoEntregaId')->whereUuid('entregaId');
Route::patch('plano-entrega/{planoEntregaId}/entrega/{entregaId}/pausar', [PlanoEntregaEntregaV2::class, 'pausar'])->whereUuid('planoEntregaId')->whereUuid('entregaId');
Route::patch('plano-entrega/{planoEntregaId}/entrega/{entregaId}/continuar', [PlanoEntregaEntregaV2::class, 'continuar'])->whereUuid('planoEntregaId')->whereUuid('entregaId');
Route::patch('plano-entrega/{planoEntregaId}/entrega/{entregaId}/finalizar', [PlanoEntregaEntregaV2::class, 'finalizar'])->whereUuid('planoEntregaId')->whereUuid('entregaId');
Route::patch('plano-entrega/{planoEntregaId}/entrega/{entregaId}/cancelar-finalizacao', [PlanoEntregaEntregaV2::class, 'cancelarFinalizacao'])->whereUuid('planoEntregaId')->whereUuid('entregaId');

Route::get('plano-entrega/{planoEntregaId}/entrega/{entregaId}/registro-execucao', [RegistroExecucaoV2::class, 'index'])->whereUuid('planoEntregaId')->whereUuid('entregaId');
Route::post('plano-entrega/{planoEntregaId}/entrega/{entregaId}/registro-execucao', [RegistroExecucaoV2::class, 'store'])->whereUuid('planoEntregaId')->whereUuid('entregaId');
Route::put('plano-entrega/{planoEntregaId}/entrega/{entregaId}/registro-execucao/{registroId}', [RegistroExecucaoV2::class, 'update'])->whereUuid('planoEntregaId')->whereUuid('entregaId')->whereUuid('registroId');
Route::delete('plano-entrega/{planoEntregaId}/entrega/{entregaId}/registro-execucao/{registroId}', [RegistroExecucaoV2::class, 'destroy'])->whereUuid('planoEntregaId')->whereUuid('entregaId')->whereUuid('registroId');

// #2495: Modal de Gerenciamento de Vínculos da Entrega.
Route::get('plano-entrega/{planoEntregaId}/entrega/{entregaId}/vinculos', [VinculoV2::class, 'index'])->whereUuid('planoEntregaId')->whereUuid('entregaId');
Route::get('plano-entrega/{planoEntregaId}/entrega/{entregaId}/vinculos/navegacao', [VinculoV2::class, 'navegacao'])->whereUuid('planoEntregaId')->whereUuid('entregaId');
Route::patch('plano-entrega/{planoEntregaId}/entrega/{entregaId}/vinculos/planejamento', [VinculoV2::class, 'sincronizarPlanejamento'])->whereUuid('planoEntregaId')->whereUuid('entregaId');
Route::patch('plano-entrega/{planoEntregaId}/entrega/{entregaId}/vinculos/cadeia-valor', [VinculoV2::class, 'sincronizarCadeiaValor'])->whereUuid('planoEntregaId')->whereUuid('entregaId');
Route::patch('plano-entrega/{planoEntregaId}/entrega/{entregaId}/vinculos/entregas', [VinculoV2::class, 'sincronizarEntregas'])->whereUuid('planoEntregaId')->whereUuid('entregaId');

// #2431 RN41: Gestão das etiquetas da Entrega (bloco Organização da Entrega).
Route::get('plano-entrega/{planoEntregaId}/entrega/{entregaId}/etiquetas/disponiveis', [EtiquetaV2::class, 'disponiveis'])->whereUuid('planoEntregaId')->whereUuid('entregaId');
Route::patch('plano-entrega/{planoEntregaId}/entrega/{entregaId}/etiquetas', [EtiquetaV2::class, 'sincronizar'])->whereUuid('planoEntregaId')->whereUuid('entregaId');

// #2431 RN42-44: Gestão das etapas (to-do list) da Entrega (bloco Organização da Entrega).
Route::get('plano-entrega/{planoEntregaId}/entrega/{entregaId}/etapas', [EtapaV2::class, 'index'])->whereUuid('planoEntregaId')->whereUuid('entregaId');
Route::patch('plano-entrega/{planoEntregaId}/entrega/{entregaId}/etapas', [EtapaV2::class, 'sincronizar'])->whereUuid('planoEntregaId')->whereUuid('entregaId');

Route::patch('plano-entrega/{id}/enviar-homologacao', [PlanoEntregaV2::class, 'enviarHomologacao'])->whereUuid('id');
Route::patch('plano-entrega/{id}/cancelar-homologacao', [PlanoEntregaV2::class, 'cancelarHomologacao'])->whereUuid('id');
Route::patch('plano-entrega/{id}/homologar', [PlanoEntregaV2::class, 'homologar'])->whereUuid('id');
Route::patch('plano-entrega/{id}/enviar-avaliacao', [PlanoEntregaV2::class, 'enviarAvaliacao'])->whereUuid('id');
Route::patch('plano-entrega/{id}/cancelar-envio-avaliacao', [PlanoEntregaV2::class, 'cancelarEnvioAvaliacao'])->whereUuid('id');
Route::get('plano-entrega/{id}/notas-avaliacao', [PlanoEntregaV2::class, 'notasAvaliacao'])->whereUuid('id');
Route::patch('plano-entrega/{id}/avaliar', [PlanoEntregaV2::class, 'avaliar'])->whereUuid('id');
Route::patch('plano-entrega/{id}/cancelar-avaliacao', [PlanoEntregaV2::class, 'cancelarAvaliacao'])->whereUuid('id');
Route::patch('plano-entrega/{id}/arquivar', [PlanoEntregaV2::class, 'arquivar'])->whereUuid('id');
Route::patch('plano-entrega/{id}/desarquivar', [PlanoEntregaV2::class, 'desarquivar'])->whereUuid('id');
Route::put('plano-entrega/{id}', [PlanoEntregaV2::class, 'update'])->whereUuid('id');
Route::delete('plano-entrega/{id}', [PlanoEntregaV2::class, 'excluir'])->whereUuid('id');

Route::get('plano-entrega/{planoEntregaId}/logs/modelos', [PlanoEntregaLogV2::class, 'modelos'])->whereUuid('planoEntregaId');
Route::get('plano-entrega/{planoEntregaId}/logs', [PlanoEntregaLogV2::class, 'index'])->whereUuid('planoEntregaId');


// #2461: definição das contribuições dos participantes (matriz Entrega × Participante).
Route::get('plano-entrega/{planoEntregaId}/contribuicoes', [PlanoEntregaContribuicaoV2::class, 'index'])->whereUuid('planoEntregaId');
Route::put('plano-entrega/{planoEntregaId}/contribuicoes', [PlanoEntregaContribuicaoV2::class, 'salvar'])->whereUuid('planoEntregaId');

Route::get('plano-entrega/{planoEntregaId}/legado', [PlanoEntregaV2::class, 'legado'])->whereUuid('planoEntregaId');
Route::get('plano-entrega/{planoEntregaId}', [PlanoEntregaV2::class, 'show'])->whereUuid('planoEntregaId');
