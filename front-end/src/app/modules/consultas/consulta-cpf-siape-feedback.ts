import { defer, finalize, MonoTypeOperatorFunction, timer } from 'rxjs';

const AVISO_DEMORA_SIAPE_MS = 30_000;
export const MENSAGEM_ESPERA_SIAPE = 'A consulta ao SIAPE está em processamento. Isso pode levar alguns minutos. Aguarde nesta tela.';
export const MENSAGEM_FALHA_SIAPE = 'Não foi possível concluir a operação no SIAPE. Tente novamente em alguns minutos. Caso o problema continue, entre em contato com os administradores do sistema.';

export function acompanharEsperaSiape<T>(mostrarAviso: (visivel: boolean) => void): MonoTypeOperatorFunction<T> {
    return source => defer(() => {
        const aviso = timer(AVISO_DEMORA_SIAPE_MS).subscribe(() => mostrarAviso(true));
        return source.pipe(finalize(() => {
            aviso.unsubscribe();
            mostrarAviso(false);
        }));
    });
}
