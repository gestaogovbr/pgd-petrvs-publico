import { chaveFiltrosPlanoTrabalho, urlMantemFiltrosPlanoTrabalho } from './plano-trabalho-filtros-sessao.service';

describe('urlMantemFiltrosPlanoTrabalho', () => {
  it('mantém os filtros na lista e nas telas ligadas a ela', () => {
    expect(urlMantemFiltrosPlanoTrabalho('/gestao/plano-trabalho-v2')).toBeTrue();
    expect(urlMantemFiltrosPlanoTrabalho('/gestao/plano-trabalho-v2?context=EXECUCAO')).toBeTrue();
    expect(urlMantemFiltrosPlanoTrabalho('/gestao/plano-trabalho')).toBeTrue();
    expect(urlMantemFiltrosPlanoTrabalho('/gestao/plano-trabalho-v2/consultar/abc')).toBeTrue();
    expect(urlMantemFiltrosPlanoTrabalho('/gestao/plano-trabalho-v2/editar/abc')).toBeTrue();
    expect(urlMantemFiltrosPlanoTrabalho('/gestao/plano-trabalho-v2/novo?clone_de=abc')).toBeTrue();
    expect(urlMantemFiltrosPlanoTrabalho('/gestao/plano-trabalho-v2/tcr/abc')).toBeTrue();
    expect(urlMantemFiltrosPlanoTrabalho('/avaliacao/plano-trabalho')).toBeTrue();
    expect(urlMantemFiltrosPlanoTrabalho('/avaliacao/plano-trabalho/consultar/abc')).toBeTrue();
  });

  it('encerra os filtros ao abrir outra tela', () => {
    expect(urlMantemFiltrosPlanoTrabalho('/home-v2')).toBeFalse();
    expect(urlMantemFiltrosPlanoTrabalho('/home')).toBeFalse();
    expect(urlMantemFiltrosPlanoTrabalho('/gestao/ocorrencia')).toBeFalse();
    expect(urlMantemFiltrosPlanoTrabalho('/gestao/ocorrencia-v2')).toBeFalse();
    expect(urlMantemFiltrosPlanoTrabalho('/gestao/plano-entrega')).toBeFalse();
  });
});

describe('chaveFiltrosPlanoTrabalho', () => {
  it('separa os filtros por usuário', () => {
    expect(chaveFiltrosPlanoTrabalho()).toBe('plano-trabalho-v2:filters');
    expect(chaveFiltrosPlanoTrabalho('user-1')).toBe('plano-trabalho-v2:filters:user-1');
  });
});
