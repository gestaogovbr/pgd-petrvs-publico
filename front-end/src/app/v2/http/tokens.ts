import { HttpContextToken } from '@angular/common/http';

export const TENANT_ID = new HttpContextToken<string | undefined>(() => undefined);
export const TRACE_ID = new HttpContextToken<string | undefined>(() => undefined);
export const API_VERSION = new HttpContextToken<string>(() => 'v2');

/**
 * Quando `true`, o `errorInterceptor` não exibe o toast global de erro para a
 * requisição. Use nas chamadas cujo erro já é apresentado em outro lugar da tela
 * (ex.: a mensagem de validação do modal de confirmação do Plano de Entregas),
 * evitando a duplicação entre o toast e o contexto que originou o erro.
 */
export const SKIP_ERROR_MESSAGE = new HttpContextToken<boolean>(() => false);
