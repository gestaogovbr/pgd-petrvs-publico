import { TestBed } from '@angular/core/testing';
import { HttpContext, HttpErrorResponse, HttpRequest } from '@angular/common/http';
import { Observable, firstValueFrom, throwError } from 'rxjs';

import { errorInterceptor } from './interceptors';
import { SKIP_ERROR_MESSAGE } from './tokens';
import { MessageService } from 'src/app/v2/services/message.service';

/**
 * O toast global de erro não deve duplicar mensagens que a tela já apresenta em
 * outro contexto (ex.: o modal de confirmação do Plano de Entregas). A requisição
 * opta por não exibir o toast via `SKIP_ERROR_MESSAGE`.
 */
describe('errorInterceptor (SKIP_ERROR_MESSAGE)', () => {
  let message: jasmine.SpyObj<MessageService>;

  beforeEach(() => {
    message = jasmine.createSpyObj<MessageService>('MessageService', ['error', 'show']);
    TestBed.configureTestingModule({
      providers: [{ provide: MessageService, useValue: message }],
    });
  });

  function executar(req: HttpRequest<unknown>, erro: HttpErrorResponse): Observable<unknown> {
    const next = () => throwError(() => erro);
    return TestBed.runInInjectionContext(() => errorInterceptor(req, next));
  }

  it('exibe o toast de erro em 422 por padrão', async () => {
    const erro = new HttpErrorResponse({ status: 422, error: { error: 'dados inválidos' } });

    await expectAsync(firstValueFrom(executar(new HttpRequest('GET', '/x'), erro))).toBeRejected();
    expect(message.error).toHaveBeenCalledWith('dados inválidos');
  });

  it('não exibe o toast quando SKIP_ERROR_MESSAGE está definido', async () => {
    const req = new HttpRequest('GET', '/x').clone({
      context: new HttpContext().set(SKIP_ERROR_MESSAGE, true),
    });
    const erro = new HttpErrorResponse({ status: 422, error: { error: 'dados inválidos' } });

    await expectAsync(firstValueFrom(executar(req, erro))).toBeRejected();
    expect(message.error).not.toHaveBeenCalled();
  });

  it('RN24/RN27 - exibe no toast a mensagem do back-end (chave "error") no 422 de datas da Entrega', async () => {
    const msg = 'As novas datas da Entrega devem possuir pelo menos um dia de interseção com o período de vigência dos Planos de Trabalho que possuem contribuição vinculada à Entrega.';
    const erro = new HttpErrorResponse({ status: 422, error: { error: msg } });

    await expectAsync(firstValueFrom(executar(new HttpRequest('PUT', '/x', {}), erro))).toBeRejected();
    expect(message.error).toHaveBeenCalledWith(msg);
  });
});
