<?php

use App\V2\AcompanhamentoEspecial\AcompanhamentoEspecialController;
use Illuminate\Support\Facades\Route;

Route::get('acompanhamento-especial/marcacoes', [AcompanhamentoEspecialController::class, 'marcacoes']);
Route::get('acompanhamento-especial/categorias', [AcompanhamentoEspecialController::class, 'categorias']);
Route::post('acompanhamento-especial/categorias', [AcompanhamentoEspecialController::class, 'criarCategoria']);
Route::put('acompanhamento-especial/categorias/{id}', [AcompanhamentoEspecialController::class, 'renomearCategoria'])->whereUuid('id');
Route::post('acompanhamento-especial/categorias/{id}', [AcompanhamentoEspecialController::class, 'renomearCategoria'])->whereUuid('id');
Route::delete('acompanhamento-especial/categorias/{id}', [AcompanhamentoEspecialController::class, 'excluirCategoria'])->whereUuid('id');

Route::post('acompanhamento-especial/entregas/{entregaId}', [AcompanhamentoEspecialController::class, 'marcar'])->whereUuid('entregaId');
Route::delete('acompanhamento-especial/entregas/{entregaId}', [AcompanhamentoEspecialController::class, 'desmarcar'])->whereUuid('entregaId');
Route::put('acompanhamento-especial/entregas/{entregaId}/categoria', [AcompanhamentoEspecialController::class, 'associarCategoria'])->whereUuid('entregaId');
Route::post('acompanhamento-especial/entregas/{entregaId}/categoria', [AcompanhamentoEspecialController::class, 'associarCategoria'])->whereUuid('entregaId');

Route::get('acompanhamento-especial', [AcompanhamentoEspecialController::class, 'index']);
