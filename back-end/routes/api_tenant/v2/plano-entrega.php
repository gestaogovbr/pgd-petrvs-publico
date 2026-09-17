<?php

use App\V2\PlanoEntrega\PlanoEntregaController as PlanoEntregaV2;
use App\V2\PlanoEntrega\Entrega\PlanoEntregaEntregaController as PlanoEntregaEntregaV2;
use Illuminate\Support\Facades\Route;

Route::get('plano-entrega/listagem', [PlanoEntregaV2::class, 'index']);
Route::post('plano-entrega', [PlanoEntregaV2::class, 'store']);
Route::get('plano-entrega', [PlanoEntregaV2::class, 'buscarPorUnidade']);
Route::get('plano-entrega/{planoEntregaId}/entrega', [PlanoEntregaV2::class, 'buscarEntregasPorPlano'])->whereUuid('planoEntregaId');
Route::get('plano-entrega/{planoEntregaId}/entrega/{entregaId}', [PlanoEntregaEntregaV2::class, 'show'])->whereUuid('planoEntregaId')->whereUuid('entregaId');
Route::post('plano-entrega/{planoEntregaId}/entrega', [PlanoEntregaEntregaV2::class, 'store'])->whereUuid('planoEntregaId');
Route::put('plano-entrega/{planoEntregaId}/entrega/{entregaId}', [PlanoEntregaEntregaV2::class, 'update'])->whereUuid('planoEntregaId')->whereUuid('entregaId');
Route::get('plano-entrega/{planoEntregaId}', [PlanoEntregaV2::class, 'show'])->whereUuid('planoEntregaId');
