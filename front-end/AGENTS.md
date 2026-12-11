# Guia Codex do Front-End Petrvs

## Verdades do Projeto

- Este diretório é a aplicação Angular 21 do Petrvs-PGD.
- A aplicação usa arquitetura clássica com NgModules, não uma arquitetura standalone-first. Componentes são declarados em feature modules ou no `SharedModule`, e componentes gerados existentes usam explicitamente `standalone: false`.
- O TypeScript está configurado com `strict`, `noImplicitReturns`, `strictTemplates`, `strictInjectionParameters`, `strictInputAccessModifiers` e `strictOutputEventTypes`.
- A UI é construída com Bootstrap 5, Bootstrap Icons, Font Awesome, PrimeNG 21, TinyMCE, FullCalendar, Chart.js, ngx-mask, ngx-drag-drop e ngx-infinite-scroll.
- O build de produção do Angular gera saída em `../back-end/public` e depois executa `postbuild.js`, que atualiza `app.json`, move `index.html` para `back-end/resources/views/angular.blade.php` e escreve informações de build para a aplicação Laravel.
- A aplicação suporta premissas de execução em navegador, modo embarcado/semelhante ao SEI e estilo extensão por meio de globals em `src/environments/environment.ts`, `src/app.json`, `GlobalsService` e assets copiados pelo `angular.json`.
- O caminho raiz `.codex` é um arquivo vazio neste repositório. Não o trate como diretório.

## Contexto Obrigatório

- Leia `../AGENTS.md` antes de alterar este diretório.
- Use a skill Codex `petrvs-angular-ui` para trabalho em UI Angular, services, rotas, forms, testes, lint ou build.
- Inspecione a feature afetada em `src/app/modules` e os itens compartilhados relevantes em `src/app/components`, `src/app/services`, `src/app/dao` e `src/app/models` antes de editar.
- Para telas ou services ligados ao SIAPE em `modules/siape`, `modules/consultas`, `modules/rotinas/integracao` ou DAOs/models `siape-*`, use também a orientação SIAPE do repositório/skills.
- Para autorização visível ao usuário, contexto tenant/unidade ou mudanças de contrato com o back-end, inspecione a rota/resource/service correspondente em `../back-end` quando o comportamento do front-end depender disso.
- Angular **21** (`@angular/core` ^21). Siga as convenções da versão estável atual em [angular.dev](https://angular.dev), não as de versões anteriores.
- TypeScript em modo `strict` (`strictTemplates`, `strictInjectionParameters`, `strictInputAccessModifiers`, `strictOutputEventTypes`, `noImplicitReturns`).
- Design system: **GovBR-DS** — `@govbr-ds/core` ^3.7, `@govbr-ds/webcomponents` e `@govbr-ds/webcomponents-angular` ^2.1.
- Build de produção gera saída para o Laravel (`postbuild.js` atualiza `app.json` e `angular.blade.php`). Não versione artefatos gerados sem necessidade da tarefa.

## Angular moderno (obrigatório)

Use a última versão estável do Angular (hoje a 21 deste repositório) e as APIs atuais documentadas em:

- [Style guide](https://angular.dev/style-guide)
- [Signals](https://angular.dev/guide/signals)
- [Control flow](https://angular.dev/guide/templates/control-flow)
- [Components](https://angular.dev/guide/components)
- [Dependency injection](https://angular.dev/guide/di)
- [Reactive forms](https://angular.dev/guide/forms/reactive-forms)
- [HttpClient](https://angular.dev/guide/http)

Regras para código novo:

- Componentes, directives e pipes **standalone**. `standalone: false` e NgModules não são o padrão de feature nova.
- `inject()` em vez de construtor para DI. `ChangeDetectionStrategy.OnPush` em pages e componentes.
- Estado de UI com `signal` / `computed` / `linkedSignal`. Não introduza `BehaviorSubject` só para estado local.
- Templates com `@if`, `@for` (sempre com `track`), `@switch`, `@defer`. Não use `*ngIf` / `*ngFor` / `*ngSwitch` em código novo.
- Inputs/outputs novos com `input()`, `output()` e `model()` quando houver two-way. Evite `@Input` / `@Output` em componente novo.
- Formulários reativos **tipados** (`FormGroup`, `FormControl<T>`, `NonNullableFormBuilder`). Sem `FormHelperService` legado.
- HTTP com `HttpClient` + interceptors funcionais (`provideHttpClient(withInterceptors(...))`). Clients v2 em `infra/*.client.ts`.
- Encerrar subscriptions com `takeUntilDestroyed` (ou `DestroyRef`). Prefira `firstValueFrom` a `toPromise`.
- Rotas com `loadComponent` / `loadChildren` e `providers` no `routes.ts` do módulo. Sem `AuthGuard` + `ConfigResolver` de feature module legado em rota nova.
- Nomes de arquivo: pages `*.page.ts`; componentes `*.component.ts`; clients `*.client.ts`; use cases `*.usecase.ts`; facades `*.facade.ts`.

Não copie `PageListBase`, `PageFormBase`, `PageFrameBase`, `SharedModule`, `editable-form`, `grid`/`filter`/`columns` ou `NavigateService` como modelo de tela nova. Telas v1 só são referência para regra de negócio, não para estrutura.

## GovBR Design System (padrão de UI)

Toda tela nova ou migrada usa GovBR. Documentação: [gov.br/ds](https://www.gov.br/ds/) e [componentes](https://www.gov.br/ds/components).

- Importe `WebcomponentsAngularModule` e use os web components Angular (`br-button`, `br-select`, `br-input` via classe `.br-input`, `br-modal` + `br-scrim`, `br-message`, `br-card`, `br-loading`, `br-textarea`, etc.).
- Tokens e CSS vêm de `@govbr-ds/core`. Não adicione tema PrimeNG, Bootstrap como design system, nem CSS global “paralelo” ao GovBR.
- Classes utilitárias GovBR/DS (`text-weight-semi-bold`, `text-up-0x`, `bg-gray-10`, `br-mainpanel`) em vez de utilitários Bootstrap de layout de produto (exceto grid `row`/`col-*` já adotado nas pages v2).
- Ícones: o conjunto já usado nas pages v2 (Font Awesome em botões GovBR) deve permanecer consistente na feature; não misture PrimeIcons.
- Textos de interface em português. Termos de domínio configuráveis passam por `lex.translate(...)`.
- Mensagens de sistema: `MessageService` v2 (`src/app/v2/services/message.service.ts`), que encapsula `br-message`.
- Wrapper extra em `src/app/v2/components/` só quando o mesmo `br-*` for usado em ≥2 módulos ou a integração com reactive forms exigir. Uso único: o web component direto.

### `br-select` (webcomponents 2.1.x)

- Valor `''` não é selecionável. Filtros “Todos” usam `TODOS_SENTINEL` e `SelectTodosSentinelDirective` (`src/app/v2/domain/select-option.ts`).
- Options que dependem do valor do `FormControl` devem ser **método** (reavaliado no CD), não `computed`.
- Marque `selected: valor === atual` em cada option.
- Não faça `setValue` depois que as options ainda não existirem; grave o valor no control **antes** de publicar as options.
- Evite `emitEvent: false` quando a validação async do `br-select` precisar atualizar o status do form.
- Não existe `br-input type="date"`: use `<input type="date">` dentro de `<div class="br-input">`.

### `br-table` (webcomponents 2.6.x)

- **Scroll da página travado ao passar o mouse sobre a tabela:** o `.br-table-scroll` interno tem `overflow: auto` + `overscroll-behavior: contain` e prende o wheel mesmo sem excedente vertical. Em toda `br-table` que exibe todas as linhas da página (`[heightRows]` = nº de linhas, ou `visible-rows` ≥ total), aplique `page-scroll`:

  ```html
  <br-table page-scroll [heightRows]="linhasDaPagina()" ...>
  ```

  ```ts
  import { BrTablePageScrollDirective } from 'src/app/v2/components/br-table-page-scroll/br-table-page-scroll.directive';
  // imports: [WebcomponentsAngularModule, BrTablePageScrollDirective]
  ```

  A diretiva libera o eixo vertical para a página e mantém o horizontal na tabela. Não use em tabela com scroll vertical interno intencional (altura fixa e muitas linhas). Não crie `::part(scroll-container)` por tela.
- Linha expandida cortada pela shell da tabela: `expanded-height-fix` (`BrTableExpandedHeightFixDirective`, `src/app/v2/components/br-table-expanded-fix/`).
- Tabelas existentes com o override manual `::part(scroll-container)` (`agentes-publicos/ui/list.page.scss`, `contribuicoes-modal.component.scss`) podem migrar para `page-scroll`.

## Acessibilidade (obrigatório)

Toda entrega de UI deve ser utilizável por teclado e por leitor de tela. Base normativa:

- [WCAG 2.2](https://www.w3.org/TR/WCAG22/) nível **AA** — referência operacional: [How to Meet WCAG](https://www.w3.org/WAI/WCAG22/quickref/).
- [eMAG](https://www.gov.br/governodigital/pt-br/acessibilidade-e-usuario/emag) (Modelo de Acessibilidade em Governo Eletrônico).
- [WAI-ARIA 1.2](https://www.w3.org/TR/wai-aria-1.2/) e [ARIA Authoring Practices](https://www.w3.org/WAI/ARIA/apg/).
- Lei Brasileira de Inclusão (Lei 13.146/2015) e recomendações de acessibilidade digital do Gov.br.

Práticas:

- HTML semântico (`header`, `nav`, `main`, `button`, `label`, `table` com `th` quando for tabela de dados). Não use `div` clicável no lugar de `button`/`a`.
- Todo controle tem nome acessível: `<label for>`, `aria-label` ou `aria-labelledby`. Placeholder não substitui label.
- Foco visível e ordem de tab coerente. Modais (`br-modal`/`br-scrim`) prendem o foco enquanto abertos e devolvem o foco ao gatilho ao fechar.
- Não transmita informação só por cor. Contraste de texto e de interface no mínimo AA.
- Imagens informativas têm `alt` descritivo; decorativas têm `alt=""`.
- Estados de carregamento, vazio e erro são anunciáveis (`role="status"` / `role="alert"` / `br-message` / `br-loading` com `aria-label`).
- Tabelas e listas longas: cabeçalhos, `track` estável no `@for`, e paginação acionável por teclado.
- Movimento e autoatualização não disparam sem controle do usuário; respeite `prefers-reduced-motion` em animações próprias.
- Teste no teclado (Tab, Shift+Tab, Enter, Espaço, Esc) o fluxo que você alterou. Se a mudança afetar formulário, modal ou tabela, verifique com leitor de tela (NVDA/VoiceOver) ou justifique a lacuna.
- Prefira os padrões a11y já embutidos nos componentes GovBR a widgets customizados.

Não declare a tarefa de UI concluída se o fluxo principal não for operável só com teclado ou se controles novos não tiverem nome acessível.

## Arquitetura de feature (v2)

Estrutura: `domain/` → `application/` → `infra/` → `ui/`, com `routes.ts` e `public-api.ts`. Ver `docs/arquitetura/modulos-v2.md`.

- `ui` não importa `infra` nem services v1 (`AuthService`, `ServerService`, DAOs). Use facades/use cases do módulo ou facades em `src/app/v2/application/` quando existirem.
- HTTP: `*.client.ts` no módulo (não `*-api.service.ts`). Interceptors `authTenantVersionInterceptor` e `errorInterceptor`.
- Providers do módulo no `routes.ts`, não `providedIn: 'root'`, salvo serviço transversal de verdade.
- Import cross-module só via `public-api.ts`.

Permissões: `auth.hasPermissionTo(...)` na UI não substitui autorização no back-end. Não esconda só o botão e considere o recurso seguro.

Tenant/unidade: headers `X-ENTIDADE`, `X-PETRVS-UNIDADE` e token seguem o interceptor v2. Premissas de lotação, SIAPE e perfil devem bater com o back-end.

Não grave secrets ou tokens novos em `localStorage`. Auth continua centralizada.

## Dados e templates

- Templates seguros: sem `[innerHTML]` ou bypass de sanitizer sem fonte e risco explícitos.
- Datas: preserve o contrato ISO já usado nas APIs v2; formate na UI (`pt-BR`).
- Evite `any` em fronteiras novas; tipar o payload assim que o contrato existir.
- Layout estável: loading, vazio e erro não podem empurrar o conteúdo de forma imprevisível.

## Comandos

- Rode comandos de front-end somente dentro do container Node:
  `docker exec petrvs_node sh -lc "cd /usr/src/app && <command>"`
- Não rode `npm`, `ng`, builds, lint, testes ou e2e diretamente no host.
- Se o container Node estiver ausente ou parado, siga a orientação Docker do `AGENTS.md` raiz e mantenha a execução de comandos containerizada.
- Instalar dependências:
  `docker exec petrvs_node sh -lc "cd /usr/src/app && npm install"`
- Iniciar servidor de desenvolvimento:
  `docker exec petrvs_node sh -lc "cd /usr/src/app && npm start"`
- Build de produção para os arquivos públicos do Laravel:
  `docker exec petrvs_node sh -lc "cd /usr/src/app && npm run build"`
- Build de desenvolvimento para os arquivos públicos do Laravel:
  `docker exec petrvs_node sh -lc "cd /usr/src/app && npm run build-dev"`
- Lint:
  `docker exec petrvs_node sh -lc "cd /usr/src/app && npm run lint"`
- Testes unitários:
  `docker exec petrvs_node sh -lc "cd /usr/src/app && npm test"`
- E2E:
  `docker exec petrvs_node sh -lc "cd /usr/src/app && npm run e2e"`

## Mapa da Aplicação

- `src/app/app.module.ts`: NgModule raiz, providers globais, locale `pt-BR`, interceptor HTTP e tema PrimeNG.
- `src/app/app-routing.module.ts`: rotas de topo e feature modules lazy-loaded, em sua maioria protegidos por `AuthGuard`.
- `src/app/shared/shared.module.ts`: módulo de UI compartilhada. Declare e exporte componentes reutilizáveis do Petrvs aqui quando forem de fato compartilhados.
- `src/app/components`: primitivas de UI do Petrvs, como `grid`, `filter`, `columns`, `pagination`, `toolbar`, `editable-form`, `input-*`, `tabs`, `accordion`, `map`, `kanban`, `document-preview`, `json-viewer` e componentes de ação/status.
- `src/app/modules`: feature modules agrupados por domínio: `cadastros`, `configuracoes`, `gestao`, `relatorios`, `siape`, `rotinas`, `logs`, `panel`, `home`, `login`, `uteis` e áreas de suporte/consulta.
- `src/app/modules/base`: classes base de página usadas por telas CRUD e relatórios.
- `src/app/dao`: services de acesso a dados do front-end. A maioria dos DAOs de entidade estende `DaoBaseService<T>`.
- `src/app/models`: models de entidade. A maioria das entidades persistentes estende `Base`.
- `src/app/services`: services transversais para autenticação, chamadas ao servidor, navegação, diálogos, lookups, forms, utilitários, calendários, relatórios, globals e helpers de domínio.
- `src/assets/scss` e `src/styles.scss`: temas globais. O Bootstrap é escopado sob `.petrvs` e variantes de tema usam `data-bs-theme`.

## Arquitetura de Features

- Mantenha código de feature dentro do módulo de domínio existente. Adicione um novo domínio somente quando houver uma fronteira real de navegação ou responsabilidade.
- Prefira o formato de feature já estabelecido:
  `feature.module.ts`, `feature-routing.module.ts`, `feature-list/feature-list.component.*`, `feature-form/feature-form.component.*`, além de componentes filhos especializados quando necessário.
- Mantenha pastas de componentes em kebab-case e preserve nomes de arquivos Angular:
  `*.component.ts`, `*.component.html`, `*.component.scss`, `*.component.spec.ts`.
- Use `standalone: false` em novos componentes, salvo se a feature ao redor for convertida intencionalmente e todas as declarações/imports de módulo forem tratados.
- Faça lazy-load de feature modules a partir de `app-routing.module.ts`; defina rotas filhas de telas no routing module da feature.
- Use `AuthGuard`, `ConfigResolver`, `runGuardsAndResolvers: 'always'` e `data: { title: ..., modal: true }` de forma consistente com as rotas próximas.
- Rotas modais de criação/edição/consulta devem seguir o padrão existente `new`, `:id/edit` e `:id/consult` quando a tela for semelhante a CRUD.

## Padrões de CRUD

- Models geralmente devem estender `Base`, inicializar campos declarados e chamar `this.initialization(data)` no construtor.
- DAOs geralmente devem estender `DaoBaseService<Model>`, passar o nome da collection do back-end para `super`, configurar `inputSearchConfig.searchFields` e implementar `dataset()` quando a entidade for usada em templates/relatórios/exportações.
- Páginas de lista geralmente devem estender `PageListBase<Model, DaoService>` e definir `title`, `code`, `filter`, `filterWhere`, `join`, `orderBy`, `rowsLimit`, options e permissões do grid.
- Páginas de formulário geralmente devem estender `PageFormBase<Model, DaoService>`, definir `form` por meio de `FormHelperService.FormBuilder`, implementar `loadData`, `initializeData`, `saveData` e opcionalmente `titleEdit` ou `formValidation`.
- Editores embarcados ou filhos devem usar `PageFrameBase` quando precisarem funcionar tanto como modais baseados em rota quanto como fragmentos de formulário aninhados.
- Relatórios devem seguir os padrões `PageReportBase` / `PageReportFilterBase` já presentes em `modules/base` e `modules/relatorios`.
- Ao adicionar uma entidade de primeira classe, verifique se `EntityService` precisa de entrada para label, ícone, metadata de table/campo, lookup de DAO, links de auditoria/logs ou comportamento de rota de seleção.

## Forms e Templates

- Prefira reactive forms por meio de `FormHelperService.FormBuilder`; validators devem retornar `null` ou uma string de erro voltada ao usuário.
- Use os componentes compartilhados `input-*` em vez de markup Bootstrap cru para forms normais do Petrvs.
- Use `editable-form` em telas de criação/edição/consulta, com `initialFocus`, `(submit)="onSaveData()"` e `(cancel)="onCancel()"` quando aplicável.
- Use `grid`, `filter`, `columns`, `column`, `pagination` e `toolbar` em telas de lista.
- Mantenha templates seguros para dados vindos do servidor. Evite escrita direta no DOM, `[innerHTML]` ou bypass de sanitizer, salvo quando a fonte dos dados e o risco estiverem explicitamente compreendidos.
- Use `lex.translate(...)` quando labels fizerem parte de nomenclatura de entidade/domínio que pode variar por entidade configurada.
- Mantenha classes de Bootstrap Icons (`bi ...`) e Font Awesome consistentes com telas próximas.

## GovBR-DS `br-select` (@govbr-ds/webcomponents 2.1.x) — Gotchas

Comportamentos conhecidos do web component `br-select` que causam bugs sutis:

- **Valor `''` não é selecionável**: uma option com `value: ''` (ex.: "Todos"/"Todas") é tratada internamente como "sem seleção" (`filter(Boolean)` descarta). Em toggles repetidos o estado dessincroniza e o select trava. Para filtros, use o valor sentinela `TODOS_SENTINEL` (`src/app/v2/domain/select-option.ts`) como value da opção "Todos", e aplique a directive `SelectTodosSentinelDirective` (`src/app/v2/domain/select-todos-sentinel.directive.ts`) no `br-select` para manter a opção sentinela e traduzir para "sem filtro" ao consultar.
- **Options via `computed` que leem FormControl não reagem**: um `computed` só recalcula quando signals lidos mudam; `FormControl.value` não é signal. Para options que dependem do valor do control (marcar `selected`), use um **método** (reavaliado a cada CD) em vez de `computed`. Padrão de referência: `statusOptions` (getter) no `plano-trabalho-v2/list.page`.
- **Marcar `selected` na option**: o `br-select` deriva a exibição das options; sempre marque `selected: valor === atual` nas options, senão o valor inicial não aparece ao trocar a lista.
- **Valor setado antes das options existirem é descartado**: `setValue` programático antes de o `[options]` propagar ao componente faz o `br-select` descartar o valor (option inexistente). Solução: setar o valor no control **antes** de publicar as options no signal — o `handleOptionsChange` do componente re-casa o valor preservado. Ver `carregarUnidades` em `plano-trabalho-v2/new.page` e `edit.page`.
- **`setValue` com `emitEvent: false` + validação async**: o `FormValidityValidator` (aplicado automaticamente a `br-select[formControlName]` na 2.1.x) valida de forma assíncrona. Setar valor com `emitEvent: false` suprime `statusChanges`, deixando signals derivados do status (ex.: `formStatus`) dessincronizados e botões travados. Prefira setar sem `emitEvent: false` quando precisar revalidar, ou sincronize o signal manualmente.
- **`type="date"` não existe em `br-input`**: use `<input type="date">` nativo dentro de `<div class="br-input">`.

## Dados e API

- Prefira DAOs e `ServerService` em vez de chamadas diretas com `HttpClient`. `ServerService` centraliza URLs base, credenciais, token XSRF, `X-PETRVS`, unidade selecionada, headers de entidade, batching e normalização de erros do back-end.
- Preserve os nomes de collection do back-end esperados pelos endpoints de `DaoBaseService`, como `api/<Collection>/query`, `get-by-id`, `search-text`, `search-key`, upload/download e delete.
- Use `QueryOptions` e `QueryContext` para queries paginadas de grids/listas; inclua `join`, `leftJoin`, `fields`, `where`, `orderBy` e `limit` deliberadamente.
- Tenha cuidado com comportamento sensível a unidade/tenant. A unidade selecionada é enviada em `X-PETRVS`; premissas de UI sobre unidade, lotação, gestor, servidor, SIAPE ou permissões de perfil devem corresponder à autorização do back-end.
- Preserve o comportamento de `dateToIso8601` / `iso8601ToDate` em DAOs e `UtilService` ao tocar em serialização de datas.
- Evite introduzir novos `any` em fronteiras que podem ser modeladas. Se um payload do back-end ainda for dinâmico, estreite-o localmente com um type/interface assim que for prático.

## Autenticação, Permissões e Navegação

- Use `AuthGuard` para rotas autenticadas e `data.permission` em rotas quando a própria tela exigir uma capacidade.
- Use `auth.hasPermissionTo(...)` em templates/componentes para visibilidade de ações, mas não trate botões ocultos como a única camada de autorização.
- Use `NavigateService` (`go`) para navegação da aplicação, metadata de modais, params codificados, rotas de retorno e resultados de modal.
- Use `DialogService` para alerts, confirmações, manuseio de modais, top alerts e overlays de spinner.
- Não armazene novos secrets ou tokens sensíveis em local storage. O armazenamento de token de autenticação existente é centralizado em `AuthService`.

## RxJS e Async

- Mantenha fluxos observables tipados. Prefira `Observable<T>`, `Subject<T>` e tipos explícitos de callback/resultado para código novo.
- Para novas conversões assíncronas, prefira helpers atuais do RxJS, como `firstValueFrom`, quando fizerem sentido; mantenha o estilo local ao modificar um método existente que já usa promises ou subscriptions de forma consistente.
- Gerencie subscriptions com cuidado em componentes de longa duração. Use fluxos curtos de rota/componente ou teardown explícito ao adicionar streams persistentes.
- Preserve o comportamento de `catchError` no `ServerService` e em services que normalizam erros de API para forms/grids.

## Estilo Visual e UI

- Reutilize componentes compartilhados e padrões Bootstrap/PrimeNG existentes antes de adicionar novas primitivas de UI.
- Mudanças globais de CSS devem ser raras. Prefira SCSS de componente, salvo quando a regra pertencer de fato ao theming `.petrvs` ou layout compartilhado.
- Respeite a configuração Bootstrap escopada em `src/styles.scss`; estilos globais da aplicação ficam aninhados sob `.petrvs`.
- Preserve variáveis de tema para os modos `blue`, `light` e `dark` ao alterar cores.
- Use layouts estáveis para grids, toolbars, filtros, forms modais e cards repetidos, para que o conteúdo não salte ao carregar, filtrar ou mudar permissões.
- Textos visíveis ao usuário devem estar em português e corresponder ao service de vocabulário/nomenclatura quando o termo de domínio for configurável.

## Testes

- Testes unitários usam Jasmine/Karma por meio do Angular CLI.
- Specs existentes frequentemente são testes de criação/smoke; para mudanças de comportamento, adicione expectativas focadas em validação, construção de query, gating por permissão, mapeamento de dados ou interações com services.
- Prefira `HttpClientTestingModule`, `RouterTestingModule` e DAOs/services mockados para testes de componente/service que não devem tocar o back-end.
- Ao alterar componente compartilhado, service, comportamento base de DAO, guard, fluxo de auth, navegação ou form helper, amplie os testes além da feature imediata porque o alcance é maior.
- E2E está configurado com Protractor para cobertura legada. Não introduza outro framework de E2E salvo pedido explícito.

## Portão de Qualidade

- Para mudanças de código, rode primeiro o teste ou comando de lint relevante mais estreito; depois rode verificações mais amplas quando o código tocado for compartilhado ou de alto risco.
- No mínimo, considere `npm run lint` para mudanças TypeScript/template e `npm run build` para mudanças em rotas/módulos/configuração de build.
- Lembre-se de que `npm run build` escreve em `../back-end/public` e `../back-end/resources/views/angular.blade.php`; evite versionar saída gerada sem relação, salvo quando a tarefa exigir.
- Não versione secrets, valores de `.env`, certificados gerados, dumps locais ou assets gerados sem relação com a tarefa.
- Preserve mudanças do usuário na working tree. Não reverta edições não relacionadas.

## Perfis Codex

- Use `petrvs-angular-ui` para implementação normal em Angular, refactors, debug, testes, lint e build neste diretório.
- Use `petrvs-siape-integracao` junto com a skill Angular para SIAPE, gestores, servidores, unidades, lotação, blacklist ou fluxos de logs de integração que toquem o front-end.
- Use `petrvs-code-review` ao revisar mudanças de front-end antes de merge, especialmente para segurança, permissões, performance, contexto tenant/unidade, testes e manutenibilidade.
- Use `petrvs-tech-docs` ao criar ou atualizar documentação técnica relacionada à arquitetura do front-end, rotas, contratos de API ou notas de release.
