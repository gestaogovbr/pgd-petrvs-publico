## 3.3.6 18/12/2026

### Corrigido
- **Login gov.br**: corrige o erro 500 no retorno da autenticação ao usar HTTPS na chamada ao endpoint de token.

## 3.3.5 17/12/2026

### Modificado
- **Atualização do Laravel para 13.48.0**: atualização do framework (`laravel/framework` 10 → 13.48.0) e do ecossistema de dependências compatíveis (`laravel/sanctum` 4.5, `laravel/horizon` 5.52, `laravel/tinker` 3.2, `vladimir-yuldashev/laravel-queue-rabbitmq` 15.0, `maatwebsite/excel` 4.0, `phpoffice/phpspreadsheet` 5.13, `barryvdh/laravel-dompdf` 3.1, `owen-it/laravel-auditing` 14.0, `nesbot/carbon` 3.15, `symfony/html-sanitizer` 8.2, `pestphp/pest` 4.7, `phpunit/phpunit` 12.5 e `larastan/larastan` 3.16), com remoção do `spatie/laravel-ignition` em favor do handler nativo.
- **Compatibilidade com Laravel 13, Carbon 3 e PhpSpreadsheet 5**: implementação de `rehashPasswordIfRequired` em `PainelUsuarioProvider`, remoção de `Sanctum::ignoreMigrations()` em `AuthServiceProvider`, tipagem estrita de retorno (`Enumerable` / `array`) e tratamento de datas nulas nas classes de exportação Excel (`App\Exports`), ajuste de retorno inteiro em `CHDBrutaCalculator` para Carbon 3 e migração do `phpunit.xml` para o schema do PHPUnit 12.

### Corrigido
- **Atualização de segurança do PHP para 8.4.29**: imagens Docker e plataforma do Composer atualizadas para `php:8.4.29-apache`, aplicando as correções de segurança da release de 17/12/2026.
- **Exportação CSV no PHP 8.4**: parâmetro `$escape` informado explicitamente em `fputcsv()` no `CsvExporter`, eliminando aviso de depreciação do PHP 8.4.

## 3.3.4 15/12/2026

### Adicionado
- **Melhorias na Tela Específica do Plano de Trabalho**: percentual de alcance exibido abaixo do texto nos cabeçalhos dos blocos de planejamento e execução; coluna Trabalho Planejado passa a mostrar o total planejado e o percentual da CH planejada por linha; botões Registrar e Excluir no estilo terciário do padrão GovBR; bloco de Adicionar contribuição movido para acima das ocorrências.
- **Alerta de ocorrência já registrada no período**: ao cadastrar uma ocorrência, o sistema verifica se o agente já possui ocorrência com alguma data no período informado e exibe um aviso com o motivo e as datas da existente, permitindo cancelar ou prosseguir com o cadastro.
- **Reenvio semanal de envios ao PGD sem sucesso**: novo job agendado (`ReenviarEnviosAntigosJob`, sábados às 02:00, em todos os tenants) que reenfileira os envios de Participantes, Planos de Entregas e Planos de Trabalho sem sucesso há mais de 24 horas, processados em lotes de 100.

### Modificado
- **Filtros da listagem de Planos de Trabalho**: novo filtro "Minhas Pendências", que reúne os planos com pendências do usuário contabilizadas na Home (registro de execução em atraso e, para chefias, assinatura e avaliação), com novo endpoint `plano-trabalho/minhas-pendencias`; os atalhos de pendências da Home passam a abrir a listagem com esse filtro ativo; os filtros de pendências passam a respeitar a unidade da sessão; o filtro "Arquivados" vira "Mostrar Arquivados" e passa a incluir os planos arquivados junto aos demais (antes exibia apenas os arquivados); os filtros são mantidos enquanto a navegação permanece nas telas de Plano de Trabalho e descartados ao sair delas; reorganização do layout dos filtros.
- **Tipo de ocorrência "Feriado municipal/distrital/estadual"** passa a se chamar "Feriado municipal/distrital/estadual/federal"; migração unifica os registros duplicados nos tenants já semeados, repontando as ocorrências existentes para o novo tipo.
- **Resiliência no envio ao PGD**: os jobs de exportação (`ExportarItemJob` e derivados) passam a usar um circuit breaker — ao detectar API indisponível ou timeout, os envios seguintes deixam de chamar a API por 30 minutos e são reagendados; os reagendamentos ocorrem a cada 30 minutos em uma nova fila de retry (`pgd_queue_retry`, configurada no Horizon, na fila e nas definições do RabbitMQ), limitados a 10 execuções por item, com o número da tentativa registrado nos logs.
- **Login com Google**: o id_token passa a ser verificado (assinatura, emissor e expiração), exigindo audiência igual ao `GOOGLE_CLIENT_ID` e e-mail verificado; o login é recusado quando o `GOOGLE_CLIENT_ID` não está configurado, agora obrigatório nos templates de `.env`.
- **Dependências atualizadas**: laravel/framework 10.50.5; league/commonmark 2.10.12 e phpseclib 3.0.59.

### Corrigido
- **Consulta CPF SIAPE**: a tela avisa quando a consulta ou a sincronização demora e diferencia a ausência de dados funcionais de falhas de comunicação com o SIAPE.
- **Cadastros duplicados no MTE**: a atualização consolida os registros afetados no cadastro correto e preserva os vínculos existentes.
- **Usuários com Perfil Desenvolvedor nas contagens e listagens**: usuários com Perfil Desenvolvedor que não participam do PGD deixam de ser contabilizados nos indicadores (Resumo da Equipe e Planos Vigentes da Home, Painel Gerencial de Modalidades e Teletrabalho no Exterior, Indicadores de Gestão e Relatório de Agentes) e deixam de aparecer nas listagens e seleções de usuários (busca por nome/matrícula, lotados e integrantes da unidade, aniversariantes e em férias na Home) para os demais perfis; continuam visíveis apenas para o Perfil Desenvolvedor e o Perfil Administrador Master. Desenvolvedores que participam do PGD permanecem visíveis e contabilizados normalmente.
- **Indicador "Participantes do PGD sem Plano de Trabalho vigente hoje" na Home**: o indicador passa a considerar apenas agentes lotados ou vinculados na unidade, com plano de trabalho vigente independentemente da unidade do plano (antes a contagem filtrava pela unidade do plano); a query de participantes PGD passa a ser a fonte única de verdade — participa_pgd = 'sim', perfil diferente de Consulta e vínculo de lotação/vinculação na unidade.
- **E_WARNING e E_DEPRECATED**: limpa os logs de observabilidade
- **Migração de `entrega_pai_id` para vínculos de entregas**: entregas pai órfãs (apontando para entrega inexistente) deixam de ser migradas, evitando violação da FK de vínculos; todos os pares originais são preservados na tabela `_backup_entrega_pai_id`, usada pelo rollback para restaurar a coluna.

## 3.3.3 08/12/2026

### Adicionado
- **Agrupamento de envios ao PGD**: novo agrupador (`PlanoEntregaEnvioAgrupador`) para os agendamentos de envio do Plano de Entregas disparados por alterações em Entregas e Registros de Execução — enquanto houver um envio do PE pendente e ainda não iniciado, novas alterações no mesmo PE não agendam outro job, que passa a ler o estado atualizado no processamento; operações em lote (clonar PE, sincronizar vínculos/etiquetas, início automático) passam a gerar um único envio pendente por PE em vez de N jobs
- **Camada de cache para consulta de perfis**: nova camada de cache (`PerfilCache`) para as consultas de perfis, com invalidação automática em alterações de perfil, usuário, capacidades e tipos de capacidade, reduzindo consultas repetidas ao banco nas verificações de permissão e listagens

### Modificado
- **Desempenho da Árvore Institucional**: as 4 queries de esforço do painel passam a restringir a agregação de esforço executado ao escopo das entregas vinculadas aos nós (antes agregavam todas as contribuições do tenant por chamada), com novos índices de desempenho (`unidades_integrantes_atribuicoes`, `planos_trabalhos_entregas` no tenant e `sessions (tenant_id, last_activity)` no central para limpeza de sessões), acelerando o carregamento da árvore
- **Desempenho do esforço executado**: a agregação de esforço (`esforcoExecutadoPteJoinSql`) passa a aceitar escopo por Planos de Entregas ou por Entrega, aplicado nas consultas de indicadores do plano, resumo e participantes da entrega; novo índice de cobertura em `planos_trabalhos_consolidacoes_contribuicoes` substitui o índice implícito da FK
- **Desempenho da listagem de Planos de Trabalho**: a ordenação por hierarquia de unidade passa a usar subconsulta distinta em JOIN (antes recalculava `fn_obter_unidade_hierarquia` para cada plano)
- **Envio do Plano de Entrega**: o gancho `aoIniciarProcessamento` libera a marca de envio pendente do PE antes da leitura para envio, garantindo que alterações feitas a partir daí agendem um novo envio; a verificação de elegibilidade no builder checa primeiro o status do PE (verificação barata), evitando carregar programa/unidade à toa
- **Log de queries lentas**: a geração de EXPLAIN passa a ser opcional (`slow_query.explain`, desabilitado por padrão) e o listener não registra mais as próprias queries EXPLAIN como queries lentas

## 3.3.2 04/12/2026

### Corrigido
- **Nome social na ordenação de nomes (Plano de Entregas v2)**: as listas de participantes por entrega, contribuições individuais (RN75), participantes com registro individual, participantes por plano e agentes elegíveis a Ponto Focal passam a ordenar alfabeticamente pelo nome social quando existir (antes ordenavam pelo nome civil mesmo exibindo o nome social); a busca de elegíveis a Ponto Focal também passa a localizar o agente pelo nome social. A ordenação anterior por `u.nome`, coluna não presente na lista do `SELECT`, gerava erro de SQL na versão do MySQL em produção com o modo `ONLY_FULL_GROUP_BY`/restrição de `ORDER BY`

## 3.3.1 04/12/2026

### Corrigido
**Registros de Execução da Entrega**: correção na migração dos snapshots legados — valores de `acumulado`/`realizado_periodo` acima da capacidade da coluna `decimal(12,2)` são   cortados ao máximo possível (log `valor_cortado`) e o `realizado` gravado como JSON duplo-escapado, comum na base legada, volta a ser decodificado (antes era zerado e descartado)

## 3.3.0 03/12/2026

### Adicionado
- **Nova tela geral de Planos de Entregas**: listagem redesenhada seguindo o padrão visual GovBR, com filtros de texto, situação, unidade e período, ordenação por colunas, busca por ID prioritário e filtro de planos arquivados; filtros, ordenação e página são mantidos ao voltar para a listagem
- **Nova tela de criação e edição de Plano de Entregas**: formulário com nome, unidade executora, período e regramento, com validação de datas contra o regramento e confirmação antes de salvar alterações em plano em execução
- **Nova tela específica da Entrega**: consulta completa da entrega com resumo executivo, dados, organização, histórico e ações próprias, substituindo a navegação por modais da versão anterior
- **Ciclo de vida da Entrega**: cada entrega passa a ter situação própria (Incluída, Em andamento, Pausada, Finalizada), com situações complementares de atraso derivadas das datas e ações de Iniciar, Pausar (com justificativa), Continuar, Finalizar e Cancelar finalização
- **Início automático de Entregas**: a entrega inicia automaticamente na data prevista quando o plano está em execução
- **Registros de Execução da Entrega**: nova tela de execução por período, com registro do valor realizado e do acumulado, validação por tipo de meta
- **Ponto Focal da Entrega**: a chefia pode designar e remover o Ponto Focal responsável pelo acompanhamento de cada entrega
- **Acompanhamento Especial integrado**: o acompanhamento individual de entregas passa a ser feito diretamente na Tela Específica do Plano de Entregas, e a tela de Acompanhamento Especial abre a consulta da nova versão
- **Contribuições dos participantes**: nova matriz Entrega × Participante ("Definir Contribuições dos Participantes") no Plano de Entregas, que pode ser usada como referência inicial ao criar um Plano de Trabalho
- **Vínculos da Entrega**: novo modal de gerenciamento de vínculos com itens do Planejamento Institucional, da Cadeia de Valor e com entregas de unidades superiores e subordinadas, substituindo o antigo campo de entrega superior
- **Pendência de ciência de alterações**: edições em Plano de Entregas em execução geram pendência informativa de ciência para a chefia da unidade superior, com página dedicada ("Ciências de Alteração") e contador na Home
- **Avaliação do Plano de Entregas na nova tela**: bloco de avaliação com nota atribuída, ação de avaliar com justificativa obrigatória em notas de descumprimento, cancelamento da avaliação e exibição no histórico
- **Indicadores gerenciais do Plano**: bloco de indicadores com quantidade de entregas, média de alcance, participantes, vinculações e esforço planejado/realizado, também apresentados na listagem geral
- **Histórico e auditoria**: histórico de ações do Plano e da Entrega com responsável e data, incluindo tramitações, avaliações e ciências
- **Dados legados**: planos criados na versão anterior mantêm o acesso aos dados originais em seção dedicada nas novas telas
- **Home**: pendências de Plano de Entregas (homologação, registros de execução, avaliações e ciências) e atalhos passam a direcionar para as novas telas, com os planos correspondentes já filtrados

### Modificado
- Menu: o acesso aos Planos de Entregas passa a ser um item único ("Planos de Entregas") sem submenu, direcionando para a nova tela
- As telas antigas de Plano de Entregas (gestão, execução e avaliação) deixam de estar acessíveis; qualquer link direto redireciona automaticamente para a nova tela

## 3.2.7 23/11/2026

### Adicionado
- Relatório de Planos de Trabalho detalhado: nova situação de avaliação **Dispensado** para os períodos avaliativos sem avaliação que foram dispensados por ocorrência, disponível também como opção de filtro

### Corrigido
- Ambiente de execução atualizado para PHP 8.4.28, aplicando as correções críticas de segurança da versão de 19/11/2026 (incluindo CVE-2026-115560, CVE-2026-126714 e CVE-2026-129289)
- Plano de Trabalho encerrado antecipadamente volta a permitir o registro de execução nos períodos avaliativos anteriores à data de encerramento; contribuições de períodos posteriores ao encerramento continuam bloqueadas
- Avaliação de Plano de Trabalho: períodos avaliativos dispensados de avaliação por ocorrência deixam de ser contabilizados como pendência de avaliação e de aparecer em "Aguardando minha avaliação" e nas consultas de consolidações a avaliar

## 3.2.6 16/11/2026

### Adicionado
- Listagem de PTs: status **Pronto para Execução** nos PTs homologados com data de início maior que o dia de hoje.

### Corrigido
- SIAPE: ao forçar a carga geral, a sincronização dos servidores e das unidades passa a ser executada após o término da busca dos dados, com mensagens que informam as etapas e o tempo de processamento.
- Listagem de PTs: chefia vê apenas os colaboradores/lotados nas suas respectivas unidades chefiadas; filtros são persistidos.
- Painéis Gerenciais: os campos de data de início e fim passam a ser selecionados em um único campo através de um intervalo
- Painéis Gerenciais: o filtro de período deixa de apresentar datas incorretas em alguns meses, causadas por diferença de fuso horário do navegador

### Modificado
- Consulta individual ao SIAPE: as mensagens passam a distinguir ausência de dados funcionais, falhas na consulta e problemas na leitura do retorno, com orientações para cada situação e avisos por matrícula quando faltam informações de participação ou modalidade PGD.
- Atualizada versão do Design System do GovBR para 2.6.0


## 3.2.5 09/11/2026

### Corrigido
- Campo de meta dos PEs agora está sendo exibido corretamente
- Obeservabilidade: alterações na tipagem e nas regras de autenticação de request para evitar logs E_DEPRECATED e E_WARNING
- Model `HistoricoExecutoraUnidade` não deriva mais de `ModelBase`, pois não tem tabela `deleted_at`, que causava o erro de SQL 42S22

## 3.2.4 03/11/2026

### Corrigido
- Plano de Entregas: o cadastro deixa de falhar com erro inesperado quando a unidade organizacional selecionada não existe ou foi removida, exibindo uma mensagem clara sobre o problema
- A validação de datas de início em ocorrências, planos de trabalho e painéis deixa de gerar avisos de PHP (E_WARNING DateTime::modify) nos logs
- Plano de Trabalho encerrado antecipadamente volta a poder ser arquivado: os períodos avaliativos posteriores ao encerramento deixam de ser contabilizados como pendência de avaliação
- Plano de Trabalho: ao salvar uma contribuição de execução, a resposta passa a trazer as relações de entrega (entrega do plano de trabalho e entrega do plano de entregas) e a linha editada deixa de aparecer incompleta na tela

### Modificado
- Em caso de erro inesperado durante um cadastro, a mensagem exibida ao usuário deixa de conter detalhes técnicos do erro e passa a incluir um código de referência para acompanhamento do suporte
- Aumenta o limite da descrição dos REs para 10 mil caracteres

## 3.2.3 26/10/2026

### Corrigido
- A carga individual do SIAPE passa a atualizar a hierarquia de unidades já cadastradas como raiz quando o SIAPE informa uma unidade superior
- Quando a unidade superior não é encontrada, a carga registra a pendência e continua a processar as demais unidades

## 3.2.3 26/10/2026

### Adicionado
- Plano de Trabalho: a execução deixa de ficar presa ao planejamento. Cada período avaliativo passa a ter as suas próprias contribuições, copiadas do planejamento quando o plano entra em execução, e o participante pode incluir, alterar e excluir contribuições durante o período
- Mural de Avisos: o botão de acesso volta a ficar disponível na Home

### Modificado
- Trabalho Executado passa a ser contabilizado por período avaliativo, e não mais pelo total do plano; o painel da árvore institucional passa a somar os períodos a partir de "Aguardando Avaliação", considerando o percentual sobre a carga horária de cada período
- A conclusão do período passa a exigir que todas as contribuições tenham o trabalho executado registrado e solicita justificativa própria quando a carga horária executada divergir da planejada
- Publicação de avisos no mural fica limitada a 3 avisos por mês por emissor (Órgão Central e tenant), na criação e na edição
- Avisos vigentes passam a ser ordenados com os do Órgão Central primeiro e os mais recentes no topo; os já lidos vão para o final e são destacados visualmente
- Gestão de avisos do mural passa a ser restrita ao configurador: avisos globais e avisos emitidos pelo Órgão Central não aparecem para gestão nem podem ser alterados ou excluídos pelo tenant

### Corrigido
- Planejamento volta a ser imutável após a ativação do Plano de Trabalho
- Conclusão do período avaliativo deixa de falhar por erro no agendamento de envio à API do PGD
- Criação de Plano de Trabalho deixa de falhar no navegador com a resposta cortada pelo proxy de produção: o Apache volta a enviar o tamanho da resposta, e o plano gravado deixa de aparecer como erro

### Removido
- Telas antigas de planos de trabalho
- Recursos e tabelas que não eram mais utilizados

## 3.2.2 21/10/2026

### Corrigido
- Ambiente de execução atualizado para PHP 8.4.27, fechando as vulnerabilidades críticas de execução remota de código CVE-2026-109618 e CVE-2026-109619

### Modificado
- Bibliotecas de planilha atualizadas para acompanhar o PHP 8.4.27: OpenSpout 4.32.0, PhpSpreadsheet 1.30.7 e Laravel Excel 3.1.70

## 3.2.1 13/10/2026

### Modificado
- Painel de Modalidades: valores percentuais passam a ser exibidos acima de cada barra (rótulos de dados), com formatação no padrão brasileiro, tanto na tela quanto na exportação em PDF
- Relatórios passam a exportar em segundo plano.
- Relatório de Entregas: a coluna "Planejamento Institucional" passa a apresentar expressamente o item do Planejamento Institucional vinculado à entrega
- Relatório de Entregas: a coluna "Cadeia de Valor" passa a apresentar expressamente o processo da Cadeia de Valor vinculado à entrega
- Relatório de Entregas: quando uma entrega possui mais de um vínculo de Planejamento Institucional e/ou de Cadeia de Valor, os vínculos adicionais são apresentados em linhas subsequentes, mantendo a identificação da entrega em cada linha
- Relatório de Entregas: a quantidade de linhas de uma entrega corresponde à maior quantidade de vínculos entre Planejamento Institucional e Cadeia de Valor; em cada linha é apresentado o vínculo correspondente de cada coluna e, quando uma coluna tem menos vínculos que a outra, a célula exibe "Idem", indicando a manutenção do vínculo já apresentado

### Corrigido
- Relatório de Entregas: colunas "Participantes envolvidos" e "Planos de Trabalho vinculados" deixam de contabilizar Planos de Trabalho cancelados
- Relatório de Entregas: adicionados ícones informativos nas colunas "Participantes envolvidos" e "Planos de Trabalho vinculados" explicando o critério de contagem (uma única vez por entrega)
- Relatório de Entregas: ao abrir os relatórios de Agentes Públicos e de Planos de Trabalho pelos hiperlinks das colunas, a unidade raiz é selecionada automaticamente com a opção "Unidades Subordinadas" marcada, exibindo todos os registros vinculados à entrega
- Relatório de Entregas: corrigida a base de unidade considerada para a entrega, evitando metadados obsoletos ao reabrir a navegação entre relatórios

## 3.2.0 02/10/2026

### Adicionado
- Adição do Relatório de Lacunas de Planos de Entrega
- Ao alterar o código do órgão no tenant, a integração com o SIAPE permite formar a nova estrutura organizacional no mesmo ambiente, preservando as unidades e o histórico da estrutura anterior mesmo quando os códigos das unidades se repetem
- Unidades da estrutura anterior passam a ser identificadas na seleção de unidades, facilitando a distinção entre os vínculos antigos e os da nova estrutura
- Ao alterar a unidade autorizadora no tenant, planos de trabalho, planos de entrega e agentes públicos passam a receber o novo código; registros novos já nascem com o código vigente
- Os envios à API do PGD passam a gravar e utilizar o código da unidade autorizadora de cada registro
- Novas opções de motivo de ocorrência (afastamento): prestação de serviço ao TRE como mesário; alistamento ou recadastramento eleitoral; júri e outros serviços obrigatórios por lei; acidente em serviço ou doença profissional; participação em competição desportiva nacional; e convocação para integrar representação desportiva nacional

### Modificado
- Liberação de Plano de Entregas para homologação restrita ao gestor titular ou substituto da unidade do plano; agentes apenas lotados na unidade não podem mais executar essa ação
- O envio de planos de trabalho à API do PGD fica mais estável, concluindo as etapas na ordem correta (participante, planos de entrega vinculados e o próprio plano)

### Corrigido
- Corrigida falha que podia impedir a criação de novos registros quando as sequências numéricas do tenant estavam ausentes, recompondo os contadores a partir dos dados existentes
- A carga individual do SIAPE passa a atualizar corretamente a modalidade e a participação no PGD quando há mudança de matrícula, associando os dados ao vínculo correspondente do agente público
- A modalidade e a participação no PGD continuam atualizadas quando o SIAPE retorna dados pessoais válidos e após a sincronização final, evitando divergências entre o Petrvs e o SouGov Líder
- Planos de Trabalho encerrados antecipadamente deixam de gerar pendências falsas de avaliação para a chefia: períodos avaliativos posteriores à data de encerramento não são mais contabilizados como aguardando avaliação
- Tela do Plano de Trabalho passa a exibir todas as ocorrências do período avaliativo, incluindo afastamentos de recesso/compensação que antes ficavam ocultos
- Carga horária fracionada do Plano de Trabalho passa a ser enviada corretamente à API do PGD
- Mensagem de timeout deixa de aparecer indevidamente quando o envio à API do PGD já havia sido concluído com sucesso

## 3.1.6 28/09/2026

### Adicionado
- **Melhorias na Tela Inicial (Home)**: novo visual no padrão gov.br organizado em Destaques do Usuário, da Unidade e Outros, com pendências separadas por Planos de Entregas e de Trabalho, indicadores da unidade, cartões de lacuna, aniversariantes e participantes em férias

### Modificado
- Contadores dos cartões da Home e os atalhos correspondentes passam a usar o mesmo critério, mantendo consistência entre o número exibido e a listagem aberta pelo hiperlink

### Corrigido
- O filtro "Unidades Subordinadas" deixou de retornar erro de permissão nos painéis de indicadores para usuários com atribuição na unidade selecionada que não fossem seus gestores

## 3.1.5 25/09/2026

### Adicionado
- A tela de CPFs indisponíveis passa a exibir quantos dias faltam para a inativação, com alertas visuais para os últimos cinco dias e para prazos vencidos

### Modificado
- A carga automática do SIAPE passa a confirmar individualmente servidores que deixaram de aparecer na listagem e inicia o prazo de 30 dias somente quando a ausência é confirmada
- O ciclo de inativação e reativação passa a considerar CPF e matrícula, preservando vínculos válidos de usuários com mais de uma matrícula e removendo pendências quando o vínculo volta a ser informado pelo SIAPE
- A atualização de servidores pelo SIAPE ficou mais segura: se a carga vier incompleta, o sistema mantém os dados válidos anteriores e evita um volume excessivo de consultas
- Permitida inclusão e exclusão de registro de contribuição após início da execução. 

### Corrigido
- Relatório de Entregas: coluna "Alcançado" passa a refletir o valor consolidado da entrega, corrigindo casos em que aparecia zerada ou defasada; indicadores qualitativos deixam de exibir 0 e os valores preservam as casas decimais
- Base de cálculo de entregas alinhada entre o painel "Alinhamento Institucional" e o Relatório de Entregas: o relatório passa a considerar a unidade demandante da entrega, e o painel deixa de contar entregas de planos excluídos e passa a usar interseção de períodos
- Corrigida falha na sincronização individual do SIAPE que podia impedir a atualização das unidades e manter lotações desatualizadas
- A integração SIAPE passa a carregar as configurações diretamente pelo tenant, evitando falhas em execuções agendadas ou via linha de comando sem contexto de domínio
- Correção de erro que não permitia baixar relatórios de PT;

## 3.1.4 21/09/2026

### Corrigido
- Ao editar o planejamento de uma entrega vinculada a outra unidade no Plano de Trabalho, o vínculo com a unidade sumia da tela
- Assinaturas simultâneas do mesmo Plano de Trabalho (lentidão do sistema + retentativa) geravam assinaturas e períodos avaliativos duplicados
- A tela de Ocorrências não carregava e travava quando havia muitos agentes públicos
- Relatório de Planos de Trabalho permite a exportação de unidades com muitos planos de trabalho.

### Modificado
- O filtro de agente público passa a ser paginado com busca no servidor

## 3.1.3 15/09/2026

### Corrigido
- A integração com o SIAPE preserva o vínculo com a unidade anterior como colaborador ao transferir a lotação do agente público
- A migração da chave composta de unidades trata códigos duplicados, mantendo o código original da unidade ativa mais recente e diferenciando os demais com um sufixo

### Modificado
- Ocultado painel gerencial "Abrangência do PGD"

## 3.1.2 14/09/2026

### Adicionado
- **Cadeia de Valor nos Elementos de Planejamento**: novo campo "Estrutura" no cadastro (Planejamento Institucional / Cadeia de Valor), com os elementos agrupados por estrutura na listagem
- Vínculo de tipo de elemento aos processos da Cadeia de Valor, com novo formulário de cadastro de processo e exibição do "Tipo" nas informações gerais da árvore
- **Relatório de Lacunas de Planos de Trabalho**: consulta de períodos sem PT em execução/concluído para participantes do PGD (dias úteis), com filtros de unidade, período e subordinadas, colunas de lotação, quantidade de dias, dispensa de PT e ocorrências, filtros por coluna no padrão dos demais relatórios e exportação em Excel
- **Dispensa de Plano de Trabalho** : formalização no cadastro do agente público (data de início obrigatória e data de fim opcional), com elegibilidade para chefia titular/substituta de unidade executora, histórico de operações, encerramento da dispensa, exibição no Relatório de Agentes Públicos e consideração dos períodos dispensados no Relatório de Lacunas

### Modificado
- Tela de tipos de objetivo renomeada para "Elementos Institucionais"
- Árvores do Planejamento Institucional e da Cadeia de Valor unificadas em uma visualização compartilhada (mesma experiência de painel lateral, detalhamento de entregas e navegação)
- Nome do planejamento e da cadeia passam a ser exibidos como subtítulo no cabeçalho do card da árvore
- Periodicidades Bimestral, Trimestral e Semestral descontinuadas na configuração de consolidação dos regramentos
- Atualizada versão do Design System do GovBR para 2.1.3
- Navegação dos relatórios de Planos de Trabalho passa a oferecer a escolha entre Planos de Trabalho Cadastrados e Lacunas de Planos de Trabalho

### Corrigido
- Descrição dos agendamentos mensais no painel ajustada para exibir corretamente o dia do mês e o horário da execução

## 3.1.1 01/09/2026

### Adicionado
- Adicionado Relatório de Entregas

### Modificado
- Relatórios: indicador de progresso durante a exportação para Excel, com mensagem de erro em caso de falha
- Relatórios: altura do grid ajustada para melhor aproveitamento da tela
- Relatórios: filtros por coluna com inputs dimensionados à largura de cada coluna

### Corrigido
- Corrigido o filtro de unidades que ficava carregando indefinidamente, causado por uma alteração no comportamento da busca de unidades após um merge
- Mensagem "Documento não encontrado para este plano de trabalho" não é mais mostrada indevidamente em PTs com status rascunho
- Relatório de Planos de Trabalho: labels de status alinhados com a v2 (Rascunho, Execução), filtros de ID, Duração, Status e Modalidade, e situação de execução pendente na view detalhada
- Relatório de Agentes Públicos: filtro por coluna "Participante do PGD"

## 3.1.0 28/08/2026

### Adicionado
- **Módulo de Painéis Gerenciais** com quatro painéis de indicadores para acompanhamento da gestão:
  - **Alinhamento e Avaliações**: indicadores de alinhamento institucional e desempenho das avaliações por unidade
  - **Conformidade**: indicadores de conformidade dos Planos de Trabalho e Planos de Entrega com os status esperados
  - **Modalidades**: distribuição de modalidades de trabalho por unidade com detalhamento hierárquico
  - **Abrangência do PGD**: indicadores de adesão ao PGD com série histórica consolidada mensalmente
- Navegação hierárquica (drill-down/drill-up) em todos os painéis, permitindo aprofundar nos dados das unidades subordinadas
- Consulta histórica no painel Abrangência do PGD com seleção de período por unidade
- Exportação em PDF dos painéis gerenciais
- Dados consolidados recursivamente por hierarquia de unidades em todos os painéis
- Job agendado (último dia do mês) para consolidação dos dados de adesão ao PGD
- Seletor de unidade com busca e carregamento sob demanda
- Botão "Saiba mais" nos gráficos com navegação para os relatórios correspondentes (Planos de Trabalho, Planos de Entrega, Agentes Públicos, Unidades) com filtros pré-aplicados ao contexto visualizado
- Redirecionamento pós-login para Painéis Gerenciais para Adm Master, Adm Negocial e Chefias com atribuição em unidades autorizadoras ou instituidoras
- **Mural de Avisos**: administradores podem publicar avisos (para todos os tenants ou um tenant específico) que são exibidos aos usuários em um modal após o login, com data de publicação e expiração, limite de 2.500 caracteres, pré-visualização e confirmação de leitura
- **Nova Tela Home** apresentada como página inicial para os perfis elegíveis, composta por:
  - Filtro de unidade e toggle "Unidades Subordinadas", com atualização automática dos componentes dependentes
  - Pendências do usuário (assinaturas, registros de execução e avaliações de PE/PT) com atalhos para as telas correspondentes já filtradas
  - Indicadores rápidos: Unidades Executoras com Plano de Entregas vigente e Participantes com Plano de Trabalho vigente
  - Atalhos para Painel Gerencial, Meu Plano de Entregas Vigente e Meu Plano de Trabalho Vigente
  - Indicadores da unidade: Participantes do PGD, Capacidade da Equipe e Contribuições dos Participantes
  - Aniversariantes do dia e participantes em férias, obtidos do SIAPE e das ocorrências
  - Filtro de unidade conforme o perfil: participante vê apenas lotação/vinculação (padrão na lotação); demais perfis veem as unidades com atribuição e suas subordinadas (padrão na unidade mais alta da hierarquia)
- Endpoint `GET /api/v2/unidade/minhas` que retorna as unidades do usuário logado e, opcionalmente, suas subordinadas na cadeia hierárquica, com cache
- Usuário Alexandre Schlottgen adicionado ao seeder de usuários

### Modificado
- Rota da API `GET /api/v2/unidade` alterada para suportar paginação e filtro por termo

### Corrigido
- Delegados conseguiam assinar TCR de Plano de Trabalho indevidamente
- Delegados não conseguiam visualizar dados de usuários vinculados (colaboradores) na mesma unidade
- Usuários com múltiplas matrículas SIAPE não conseguiam visualizar ou editar o próprio cadastro
- Filtro "Meus subordinados" na listagem de Planos de Trabalho considerava vínculos já removidos
- Telas de assinatura e avaliação de Planos de Trabalho consideravam vínculos de chefia já removidos como ativos
- Chefias não conseguiam criar ocorrências para subordinados de unidades gerenciadas
- Erro no login via Azure quando a entidade não existe

## 3.0.13 24/08/2026

### Adicionado
- Exibição da CHD Bruta no bloco Informações Gerais do Plano de Trabalho
- Controle de permissões na visualização e edição de usuários: apenas quem possui permissão e está na mesma hierarquia de unidades pode visualizar ou editar outros agentes públicos. Alteração de perfil não pode ser feita pelo próprio usuário nem atribuir nível superior ao seu
- Tela de árvore da cadeia de valor com visualização hierárquica dos processos, painel lateral com resumo de unidades, esforço, pessoas e entregas, e modal de detalhamento com filtros por unidade e entrega
- Cancelamento de Plano de Trabalho para Adm Master e Adm Negocial (quando substituto ou delegado na unidade do PT), incluindo planos concluídos ou com consolidações finalizadas

### Corrigido
- Atribuições de usuários não eram salvas ou removidas corretamente ao editar pelo formulário
- Falha na migração da versão 2 para a 3 em ambientes com charset legado ao unificar descrições de atividades
- Relatório de Carga Individual do SIAPE era exibido sem conteúdo
- Adm Master não conseguia visualizar todos os Planos de Trabalho na listagem
- Exclusão de registros de execução do Plano de Entrega


## 3.0.12 14/08/2026

### Adicionado
- Permissão para gestor delegado excluir Plano de Entrega não homologado da própria unidade
- Cache para desonerar o banco em requisições para tenant

### Modificado
- Reorganização interna da verificação de permissões nos Planos de Trabalho para melhor manutenção do código

### Corrigido
- Erro ao consultar Relatórios de Envio
- Carga individual do SIAPE restrita ao CPF e às matrículas consultadas, evitando alterações em outros servidores durante a sincronização
- Corrigida permissão que permitia gestor delegado homologar Plano de Entrega de unidade subordinada
- Alterar dominio de tenant não removia dominio anterior


## 3.0.11 09/08/2026

### Adicionado
 - Mensagens específicas de impedimento no arquivamento de Planos de Trabalho, informando o motivo pelo qual o plano não pode ser arquivado (prazo de recurso, pendências de encerramento, períodos avaliativos pendentes)
 - Adiciona a opção de desarquivar para PTs arquivados

### Modificado
 - Prazo de bloqueio de arquivamento por recurso alterado de 30 para 20 dias após a avaliação

### Modificado
 - Relatório de Agentes Públicos: renomeadas colunas (Nome→Agente Público, Matrícula SIAPE→Matrícula Siape, Seleção→Regramento, Lotado→Lotação, Modalidade do último PT→Modalidade do PT do Dia), removidas colunas Jornada e Perfil, adicionadas colunas Participante do PGD, Plano de Trabalho do Dia (com link para tela V2) e Status do PT do Dia; perfil Participante visualiza apenas seus próprios dados; acesso bloqueado para perfil Consulta

### Corrigido
 - Correção de clonagem do Plano de entregas
 - Correção na assinatura de TCR
 - Corrigida coluna Nome no Relatório de Agentes Públicos que não retornava dados
 - Corrigida assinatura do TCR que permitia múltiplos gestores assinarem o mesmo plano

## 3.0.10 31/07/2026

### Adicionado
- Migração dos indicadores de horas para a API V2 com novo endpoint `POST /api/v2/indicadores/horas`, incluindo cálculo corrigido de dias úteis com feriados religiosos, exclusão de usuários deletados e tratamento de afastamentos com hora
- Botão "Históricos de Execução" visível na tela de avaliação do Plano de Entrega

### Corrigido
- Arquivamento automático de Planos de Entregas e Planos de Trabalho: planos que não estavam concluídos e avaliados eram arquivados indevidamente pelo job diário, e voltavam a ser arquivados mesmo após desarquivamento manual

## 3.0.9 23/07/2026

### Adicionado
- Novo módulo de acompanhamento dos objetivos do planejamento institucional 

### Modificado
- Relatório de Unidades: coluna "Tipo" dividida em "Instituidora" e "Executora", e adicionada coluna "PE Vigente" com hiperlink para o Plano de Entregas em execução
- Ocorrências: descrição não é mais obrigatória na criação de uma ocorrência

## 3.0.8 17/07/2026

### Corrigido
- Corrigida a carga individual do SIAPE para cadastrar servidores mesmo quando a unidade de exercício não é informada, sem interromper a sincronização
- Corrigida a comparação de modalidade no Relatório de Agentes para tratar nomes normalizados e evitar divergências indevidas
- Corrigindo permissões de assinaturas de forma  que chefia substituta assine PT de delegado e impedindo que delegados avaliem registros de execução
- Corrigida validação de duração do Plano de Entrega que permitia criação com duração superior ao limite configurado no regramento para alguns perfis
- Planos de trabalho permaneciam “Em execução” após avaliação.

## 3.0.7 10/07/2026

### Adicionado
- Tag "Aguardando Avaliação" na listagem de Planos de Trabalho v2, indicando planos com períodos concluídos pendentes de avaliação
- Ícone "Plano do Dia" na coluna Período da listagem de PT v2, destacando planos vigentes na data atual
- Envio de Planos de Trabalho e Planos de Entrega cancelados

### Corrigido
- Validação do pertencimento do PT ao usuário via CPF, não mais via uuid
- Corrigida detecção de inconsistências em Planos de Trabalho: a verificação de registros de execução preenchidos agora consulta a tabela de atividades em vez de snapshots
- Corrigido filtro "Código Unidade" na lista de unidades indisponíveis que não funcionava corretamente
- Exigência de justificativa no PT quando modalidade do usuário do servidor for inconsistente

## 3.0.6 03/07/2026

### Adicionado
- Exibição da carga horária total no bloco Planejamento do Plano de Trabalho v2
- Filtro "Meus subordinados" na consulta de planos de trabalho, permitindo que chefias visualizem planos dos subordinados de todas as unidades sob sua gestão, com ações de assinatura e avaliação restritas à unidade de execução do plano
- **Dispensa automática de períodos avaliativos**: períodos completamente cobertos por ocorrências de afastamento são automaticamente dispensados de avaliação. Quando todos os períodos não-dispensados estão avaliados, o PT é concluído automaticamente; ao remover/editar ocorrência que desfaz uma dispensa, o PT é reaberto
- **Módulo de Ocorrências V2 standalone** (desacoplado do Plano de Trabalho): CRUD independente com listagem paginada server-side, filtro por agente público, seleção de agentes visíveis (unidades gerenciadas + subordinadas) e capacidade `MOD_OCOR` para perfil Consulta
- Endpoint `GET /api/v2/ocorrencia/impacto-consolidacoes`: consulta preditiva do impacto de uma operação (criação/exclusão) nos períodos avaliativos, com modais de confirmação no front-end informando quais dispensas serão geradas ou removidas
- Vinculação automática de ocorrências com consolidações (`planos_trabalhos_consolidacoes_afastamentos`) ao criar uma ocorrência
- Prazo máximo de exclusão de ocorrências: ocorrências cadastradas há mais de 1 ano não podem ser excluídas

### Modificado
- Unificada lógica de permissão de encerramento e arquivamento do PT v2: elegibilidade e autorização agora são calculadas no back-end e expostas via campo `acoes` na API
- Cancelamento de avaliação restrito: não é mais permitido cancelar avaliação após 20 dias da conclusão do registro de execução, nem cancelar avaliação que já possua recurso (regra aplicável a PTs criados a partir de 10/06/2026)
- Filtros "Unidades Subordinadas" e "Meus Planos" na listagem de PT v2 tornados mutuamente exclusivos
- Removido campo "Justificativa" da tela de edição do Plano de Trabalho v2
- Ajustados textos de "Agente Público" para "Participante" na interface do PT v2
- Renomeado botão de remoção de avaliação para "Cancelar Avaliação"
- Dispensa de períodos movida para o back-end como fonte da verdade: front-end consome o estado calculado pela API ao invés de verificar localmente
- Ocorrências do tipo compensação (cálculo = ACRESCIMO) não geram dispensa de períodos avaliativos
- Removida rota `PUT /api/v2/ocorrencia/:id` (edição de ocorrência); mantidas apenas criação e exclusão
- Observer de ocorrências recalcula dispensas ao editar datas ou excluir, incluindo limpeza do campo `data_arquivamento` ao reabrir PT concluído
- Ajustado título da tela de login para "PGD Petrvs - Sistema do Programa de Gestão e Desempenho da Administração Pública Federal" em substituição ao título "Acesso", devido à remoção das logos no período de defeso eleitoral
- Modificada regra para envio de PTs pendentes

### Corrigido
- Corrigido arquivamento de Plano de Trabalho em reavaliação: PTs com período aguardando reavaliação agora são corretamente bloqueados para arquivamento
- Corrigido typo no seeder de tipos de motivo de afastamento: "Liença nojo" corrigido para "Licença nojo", com migração para unificar registros duplicados
- Correção de permissões para acesso à Consulta de Envios

## 3.0.5 29/06/2026

### Adicionado
- Validação de regramento vigente na edição do Plano de Trabalho v2 (antes só existia na criação), garantindo que o programa cobre o período completo do plano e pertence à hierarquia ascendente da unidade

### Modificado
- Seleção de regramento na criação/edição do Plano de Trabalho v2 redesenhada: o regramento agora é determinado com base nas datas de início e fim do PT, apresentando todos os regramentos com interseção de período em um select, com mensagem de erro caso o selecionado não cubra o período completo do plano
- Alterada ordem dos campos na tela de criação/edição do Plano de Trabalho v2

### Corrigido
- Corrigido cancelamento de Planos de Trabalho suspensos: PTs com status SUSPENSO agora podem ser cancelados, inclusive quando possuem consolidações finalizadas
- Excluídos Planos de Entrega anteriores a 12/01/2026 da tela de pendências, pois possuíam regra de validação diferente
- Corrigido link de pendência do Plano de Trabalho para direcionar corretamente para a tela v2
- Corrigido filtro "Situação" no Relatório de Agentes Públicos para considerar usuários com `participa_pgd = não` como inativos, tornando o filtro consistente com a listagem
- Corrigido erro na assinatura do Plano de Trabalho: assinatura tornada idempotente, evitando erro ao tentar assinar um PT que o usuário já assinou
- Corrigido erro ao tentar alterar preferencias do usário
- Corrigido erro ao buscar por lotação que não existe
- Corrigido erro ao filtrar plano de trabalho por modalidade
- Corrigido erro ao gerar relatório de indicadores
- Corrigidos pequenos erros.

## 3.0.4 22/06/2026

### Adicionado
- Adicionar vLibras para acessibilidade

### Modificado
- Reforçada a verificação da atualização de chefias pelo SIAPE, contemplando situações em que o servidor pertence à própria unidade ou está em outra unidade de exercício.
- Limite de caracteres do registro de execução (trabalho executado) ampliado para 10.000 caracteres
- Alterada visualização dos registro de execução para mostar um botão "ver mais" para exibição colapsável de textos longos
- Clonagem de Plano de Trabalho v2 redesenhada: ao clonar, o usuário é redirecionado para a tela de criação com os campos pré-preenchidos (agente público, unidade, modalidade), exceto datas de início e fim. Apenas entregas com período vigente são copiadas, e o clone passa pelas mesmas validações de criação.
- Renomeado "Tipo de Objetivo" para "Elementos do Planejamento" no menu lateral e telas de planejamento institucional
- Adicionadas variáveis faltantes na geração do TCR v2: gestor da unidade, gestores substitutos, entidade e cidade
- Removidas logos do programa e do governo do rodapé do sistema em observância ao período de defeso eleitoral
- Melhoria no desempenho dos envios

### Corrigido
- Corrigido bug que permitia clique duplo no botão de finalizar registro de execução, causando requisições duplicadas
- Corrigida ordenação inconsistente do menu lateral entre navegadores
- Corrigido erro que quebrava a tela de listagem de regramentos quando um regramento não possuía unidade vinculada
- Corrigida visualização de variáveis disponíveis no modal "Adicionar macro" do editor de template do TCR: campos folha agora são clicáveis e campos de array exibem notação correta (ex: `entregas[].descricao`)
- Corrigida mensagem de erro para status HTTP 400 (Bad Request) para consulta de CPF e Unidade (SIAPE)
- Corrigida nomenclatura das modalidades
- Corrigido bug no cancelamento de conclusão de Plano de Entrega
- Módulo de Ocorrências disponilizado para perfil de Participante
- Correção no envio de Planos de Trabalho sem Avaliação

## 3.0.3 18/06/2026

### Adicionado
- Opção de envio do PT a partir da Consulta de Envios de PT

### Modificado
- RabbitMQ atualizado para versão 4.3.1
- Envios com Timeout não são mais reagendados
- Timeouts do Envio

### Corrigido
- Bugs no Agendamento de Planos de Trabalho
- Variáveis de ambiente duplicadas para RabbitMQ

### Removido
- Nome de imagem do RabbitMQ

## 3.0.2 16/06/2026

### Adicionado
- **Nome Social**: campo opcional disponível na aba Principal do perfil do Agente Público, editável exclusivamente pelo próprio titular. Quando preenchido, o nome social substitui o nome civil em todas as listagens e exibições do sistema; quando não preenchido, utiliza o nome proveniente do SIAPE. Na pesquisa de participantes é possível buscar pelo nome social. No TCR, exibe no formato "Nome Social (Nome Civil)". Em contextos informais (header, saudações), exibe apenas o primeiro nome do nome social.

### Corrigido
- Corrigidos bugs ao editar atribuições de usuário: lista de atribuições agora é populada corretamente ao abrir edição, filtro "não executora" opera sobre a lista já processada, e
componente input-search carrega o valor pré-existente ao montar.
- Campos data_inicial_pedagio, data_final_pedagio e tipo_pedagio adicionados na lista fillable do model Usuario
- Corrigida visualização dos registros de execução (progresso) em entregas do Plano de Entrega já finalizadas: o botão "Históricos de Execução" agora é exibido para status além de ATIVO (Concluído, Avaliado, Suspenso, Cancelado), porém em modo somente leitura — inclusão, edição e exclusão de progresso são bloqueadas tanto no front-end quanto no back-end quando o Plano de Entregas não está ATIVO.
- Correções na importação do SIAPE

## 3.0.1 09/06/2026

### Corrigido
- Acesso à Personificação
- Correções na importação de SIAPE

## 3.0.0 08/06/2026

### Adicionado
- Adicionado novo container de RabbitMQ para envio de dados.
  Novas variáveis de ambiente devem ser configuradas ao final do .env (Antes de executar o update):
    RABBITMQ_HOST=petrvs_rabbitmq
    RABBITMQ_PORT=5672
    RABBITMQ_LOGIN=petrvs
    RABBITMQ_PASSWORD=<sua senha>
    RABBITMQ_QUEUE=pgd_queue
- Novo **Plano de Trabalho v2** (módulo Angular e API `v2/plano-trabalho`), com interface GovBR, substituindo o fluxo legado para gestão do ciclo de vida do PT.
- **Listagem** de planos com filtros avançados (unidade, regramento, agente, status, modalidade, vigência, arquivados), ordenação por coluna, tags de situação (vigente, aguardando reavaliação, reavaliado) e menu de ações consolidado.
- **Cadastro e edição** do PT em etapas: informações gerais, planejamento (entregas vinculadas ao Plano de Entrega) e execução/avaliação por períodos consolidados.
- **Assinatura do TCR** com dupla assinatura, geração automática de períodos avaliativos, mensagens específicas para chefia da unidade executora e chefia substituta da unidade superior, e invalidação de assinaturas ao alterar dados relevantes do plano.
- **Registro de execução**: inclusão, edição e exclusão de atividades por período; conclusão e reabertura de registro; integração com ocorrências do módulo de Ocorrências.
- **Avaliação e recurso**: avaliação de período, solicitação de recurso (inclusive com plano em status avaliado), reavaliação e exibição de pendências com recurso disponível.
- **Ações do plano**: cancelar, encerrar (incluindo encerramento antecipado), clonar, arquivar (com regras de elegibilidade e autorização por perfil) e consulta de **logs** do PT v2.
- **Autorização no back-end** como fonte da verdade para edição e demais ações sensíveis (`acoes` na API), com escopo por perfil (participante, colaborador, unidade, chefia recursiva, administrador).
- **Perfil colaborador**: listagem e arquivamento restritos às unidades de vinculação e subordinadas.
- Migração de tenant para **unificar atividades duplicadas** na mesma consolidação/entrega, preservando a mais antiga e concatenando descrições.
- **Planejamento institucional**: cadastro de tipos de objetivo (API v2), gráfico de objetivos com esforço e endpoint de entregas por unidade com cache de esforço.
- Logs de auditoria e melhorias de pipeline (Jenkins, Docker) e segurança (auditoria com severidade).
- **Envios de Participantes** (novo formato)
- **Envios de Planos de Entrega** (novo formato)
- **Envios de Planos de Trabalho** (novo formato)

### Modificado
- Atualização do front-end para **Angular 21** e componentes **GovBR Design System** nos módulos v2.
- Arquitetura front-end v2 em camadas (`domain`, `application`, `infra`, `ui`), com use cases, policies e clients HTTP dedicados.
- Back-end do PT v2 organizado por contexto de negócio (services, validators, DTOs, repositories), sem `ServiceBase`, com testes Pest e transações em operações com múltiplas escritas.
- Exibição do status **Incluído** como **Rascunho** e do status **Ativo** como **Em execução**.
- Rótulos **Programa** alterados para **Regramento** nos fluxos de PT e PE.
- Campos de **justificativa** (modalidade distinta, carga horária, cancelamento, avaliação, recurso, encerramento, reabertura, trabalho planejado) migrados para `br-textarea`, com limite de caracteres visível onde aplicável.
- Tela de detalhe do PT com informações gerais em modo leitura (texto) em vez de inputs somente leitura.
- Filtros da listagem de PT **isolados por usuário**; filtro **Plano do Dia** deixou de ser o padrão ao abrir a tela.
- **Impersonate**: título e comportamento ao personificar usuário (menu e dados do personificado).
- Botão **Entrar com gov.br** ajustado na tela de login.
- Modificada forma de envio para a API PGD, que não será mais em lotes, mas individualizada;
- Mudança do layout de Ocorrências
- Mudança no layout dos logs do Plano de Trabalho
- Mudança de mensagem na assinatura de PT quando agente público dono do plano for chefe da sua UE e substituto da unidade superior;
- Habilitar módulo Ocorrências para o perfil participante, permitindo que ele inclua nova ocorrência e visualize somente as próprias ocorrências
- Modificado o módulo Ocorrências para perfil Unidade permitindo que visualizem e editem somente as ocorrências da própria unidade e de unidades subordinadas
- Modificado o módulo Ocorrências para tornar o campo HORAS obrigatório

### Corrigido
- Regras de negócio do PT v2 (#1683): validação de agente público e participação PGD (`participa_pgd`), modalidade pré-preenchida e alerta de divergência (RN24), limite de vigência de um ano, CHD com justificativa persistida, entregas de PE homologadas e força de trabalho máxima.
- Permissões: chefia e chefia superior podem avaliar, assinar, editar e excluir rascunhos conforme hierarquia; perfil consulta sem ações de alteração; botões de assinatura e cancelamento de assinatura exibidos apenas quando aplicável.
- Listagem: filtros `usuario_nome`, `unidade_regramento` e `status`; filtro vigentes considerando qualquer status dentro do período; ordenação quando `orderBy` é informado explicitamente.
- Consolidação e avaliação: bloqueio após encerramento do PT; atualização dinâmica dos períodos após encerrar; recurso oculto quando a nota não permite; confirmações e toasts nas ações de registro e avaliação.
- TCR e documentos: hierarquia local de assinatura, justificativa de CHD no documento gerado, ocorrências somente leitura após assinatura, edição de datas de ocorrência na consolidação.
- Integração SIAPE: uso do e-mail do servidor quando o e-mail institucional não é informado, evitando falhas em perfis sem e-mail funcional.
- Integração SIAPE: preservação da participação PGD existente quando o retorno do SIAPE não informa o campo, inclusive em trocas de matrícula.
- Integração SIAPE: reativação correta de usuários e remoção definitiva de registros de blacklist quando a matrícula volta a aparecer como ativa.
- Carga individual SIAPE: normalização de códigos de unidade e lotação correta de contratos temporários quando a unidade de exercício vem vazia.
- Correções pontuais em tenant (schema na criação), perfis sem e-mail (SIAPE), navegação Angular (`forChild`) e preservação de atribuições manuais de integrantes.

### Removido
- Logs dos Envios
- Forçar Envio
- Resetar Envios
- Campos de FORMATO e INTEGRAÇÃO do módulo Ocorrências


## 2.10.1 15/05/2026
### Corrigido
- Remove a obrigatoriedade do campo de e-mail dos usuário, uma vez que não há mais geração de e-mail fictícios para servidores sem e-mail funcional no SIAPE.
- Preservadas as atribuições manuais de servidores, como Vinculado, Delegado e Chefe Substituto, após rotinas de integração ou carga individual do SIAPE.

## 2.10.0 08/05/2026
### Adicionado
- Adicionado relatório da Carga Individual SIAPE.
- Adicionadas informações detalhadas de unidades e servidores nos relatórios de processamento SIAPE.
- Adicionada opção para baixar logs nas consultas SIAPE.
- Adicionado controle de ciclo de vida para inativação de unidades SIAPE.
- Adicionada sincronização da blacklist durante o processamento de unidades SIAPE.

### Modificado
- Melhorada a consulta de CPF e unidade no SIAPE, com tratamento de erros mais consistente.
- Melhorada a exibição de relatórios SIAPE, incluindo formatação de datas, valores e situação funcional.
- Ajustado o fluxo de abertura e download de relatórios nas consultas de CPF e unidade.
- Substituídos indicadores de carregamento por mensagens mais claras nas telas de consulta.
- Removida a exibição da data da última transação quando a informação não for confiável.
- Ajustado o prazo de inativação de unidades SIAPE para uso de configuração específica.
- Melhoradas regras e validações relacionadas à modalidade PGD e pedágio.

### Corrigido
- Corrigida a geração e exibição de relatórios nas consultas SIAPE.
- Melhorada a apresentação de mensagens de erro no login.
- Ajustado o tratamento de erros na consulta de unidade no SIAPE.

## 2.9.22 04/05/2026
### Corrigido
- Corrigido cadastro de usuário configurador no painel saas impedindo seleção de tenant.

### Modificado
- Removido bloqueio de cadastro de plano de trabalho e entrega em caso de com pendencias de registro de execução ou avaliações.

## 2.9.21 17/04/2026
### Adicionado
- Adicionada busca de unidades por sigla, melhorando a localização e identificação de unidades no sistema.
- Adicionado suporte ao tratamento de contratos temporários vindos do SIAPE.

### Corrigido
- Corrigida a identificação da unidade de exercício quando a sigla da unidade de lotação não está preenchida.
- Corrigido problema relacionado a perfis duplicados.

### Modificado
- Removida a geração de e-mails fictícios para servidores sem e-mail funcional no SIAPE; e-mails artificiais já cadastrados serão convertidos para vazio.


## 2.9.20 30/03/2026
### Corrigido
- Correção de modalidades para usuários não participantes no PGD no Relatório de Agentes.
## 2.9.19 23/03/2026
### Corrigido
- A atualização de chefias não cria mais vínculos repetidos para o mesmo servidor.
- Correção automática para remover lotações duplicadas do mesmo servidor, evitando inconsistências em listagens e permissões.
- Corrigido consultas em pendências do chefe.
- Correção da importação indiviual de unidades, que não adicionava as atribuições de chefia corretamente.
### Modificado
- Pendências de Plano de Trabalho sem registro de execução antes da data 01/10/2025 não serão mais consideradas.
- Pendências de Plano de Entrega sem registro de execução antes da data 12/01/2026 não serão mais consideradas.
## 2.9.18 16/03/2026
### Corrigido
- Correção no campo CPF, retirado mascára do front e adição de validação no backend.
- Correção na busca de processos da cadeia de valor no cadastro de entregas do plano de entregas
### Modificado
- Melhorado a lógica do componente que lista as unidades do usuário
- Usuarios excluídos serão restaurados pelo processo de execução do SIAPE
## 2.9.17 10/03/2026
### Corrigido
- Correção na atualização e reativação de usuários.
- Ajustes na busca de usuários para exibir resultados corretos.
- Ajustes na integração com o SIAPE para evitar inconsistências de matrícula e lotação.
- Atualização interna de segurança e melhorias de estabilidade.

## 2.9.16 09/03/2026
### Modificado
- Reestruturação do planejamento institucional para agrupar objetivos por eixo temático.
- Reestruturação do cadastro de processos na cadeia de valor
### Corrigido
- Adiciona o campo `programa.data_inicio` na chamada da API. Corrigindo a checagem de regimento vigente para permitir o cancelamento de conclusão dos PEs.

## 2.9.15 27/02/2026
### Adicionado
- Adicionada regra para bloquear assinatura de PT quando um plano com mais de 30 dias posterior a outro não imediatamente posterior ao último com pendencia de registro de execução ou avaliação.
- Adicionada regra para bloquear liberação para homologação de plano de entrega quando um plano mais de 30 dias posterior a outro não imediatamente posterior ao último com pendencia de registro de execução ou avaliação.
### Modificado
- Status `AGUARDANDO_REGISTRO` deixa de ser processado no banco e passa a ser definido no front.
- Removida a validação do banco que impedia a desvinculação da entrega a uma entrega de unidade superior.
### Corrigido
- Exibição da modalidade no PT quando diferente da modalidade do Participante.
- Correção dos erros advindos da adição do status `AGUARDANDO_REGISTRO`. Ex.: cálculo dos períodos avaliativos após edição do plano, cancelamento de plano, conclusão de REs, etc.

## 2.9.14 18/02/2026
### Adicionado
- Adição da opção para o usuário editar as ocorrências lançadas no registro de execução.
- Opção de Arquivamento para PE cancelado.
### Modificado
- Refatoração da sincronização individual do SIAPE com validação aprimorada.
- Refatoração dos serviços para uso de injeção de dependência.
- Refatoração da criação e reconstrução das ocorrências, atividades e afastamentos das consolidações a partir de snapshots.
- Página de feedback no suporte.
### Corrigido
- Corrigido visualização dos regramentos por administradores master.
- Corrigido a seleção de regramentos na criação de PT.
- Corrigido visualização e edição dos planos de trabalho. Entregas não estavam visíveis. 
- Corrigido tratamento de tipo de modalidade ausente na geração de usuários.
- Corrigido tratamento de resumo vazio na sincronização individual do SIAPE.
- Corrigido o algoritmo de divisão dos períodos avaliativos.
## 2.9.13 09/02/2026
### Corrigido
- Corrigido bug no relacionamento de unidades com usuários, quando há unidade inativa na lista;
- Filtragem de PEs para mostrar planos por todo e qualquer status.
## 2.9.12 29/01/2026
### Corrigido
- Corrigido bug na carga de gestores do SIAPE
## 2.9.11 28/01/2026
### Corrigido
- Corrigido bug na carga de gestores do SIAPE
## 2.9.10 26/01/2026
### Corrigido
- Correção de bugs em nova instalação de tenant
- Correção de problemas nas atribuições de chefia e substituições
- Tratamento de falhas no processamento de servidores do SIAPE
### Modificado
- Listagem de regramentos antigos e futuros no cadastro de Plano de trabalho
- Preencher os registros de execução deixa de ser obrigatório na conclusão de Planos de Trabalho dos subordinados
## 2.9.9 19/01/2026
### Adicionado
- Arquivamento automático de PTs e PEs avaliados após 90 dias de sua avaliação;
- Usuários excluídos no SIAPE agora são movidos para CPFs indisponíveis via busca manual.
### Modificado
- Status de PTs e PEs renomeados;
- Exibição de PTs e PEs segregada por status.
### Corrigido
- Retira atribuição de chefe substituto quando receber a atribuição de chefe
- Validação para Planos de entregas não ultrapassarem 365 dias
## 2.9.8 12/01/2026
### Modificado
- Seleção de regramentos na criação de PE limitada a unidade
- Ao cadastrar PE é necessário a inserção de ao menos uma entrega
- Ao cadastrar PE apenas unidades onde o usuário possui atribuição que permite a criação são selecionáveis
- Edição de PE não remove mais assinatura.
- Registro de execução só é liberado para PE após homologação, quando o plano entra em execução
- Todos os campos passam a ser obrigatórios no registro cadastro de registro de execução
### Corrigido
- Correção nas mensagens de erros de validação

## 2.9.7 02/01/2026
### Adicionado
- Adição de Aba de Situação na consulta de Agentes Públicos, com dados de matrículas, regramentos, modalidade e participação no PGD;
### Modificado
- Usuários passam a poder acessar indicadores de outros órgãos que não o da sua lotação;
- Adicionadas descrições para cada Indicador;
- Modificado a regra que bloqueia a criação de novos planos de trabalhos
### Corrigido
- Indicadores de entrega não contabilizam mais PEs cancelados.
- Registros via siape com erro de modalidade impedindo importação correta 
- Correção nos prazos da lista de pendências;
- Corrigido link de direcionamento para o Plano de Entrega na lista de pendências.
## 2.9.6 26/12/2025
### Corrigido
- Corrigido erro de "timeout" que ocorria ao tentar salvar atribuições de usuários, garantindo que as alterações sejam gravadas corretamente mesmo em operações mais demoradas.


## 2.9.5 19/12/2025
### Adicionado
- Visualização de resumo ao sincronizar dados do SIAPE, mostrando detalhes do que foi processado.

### Modificado
- `Consulta Unidade SIAPE` agora permite no máximo a inserção de 9 algarismos.
- Alterado nomenclatura do histórico de execução para registro de execução
- Habilitada edição de meta realizada na execução de plano de entrega

### Corrigido
- Solução para conflitos de e-mail que impediam a importação ou reativação de usuários do SIAPE.
- Ajuste na atualização automática da modalidade PGD dos usuários, garantindo a recuperação correta a partir do último plano de trabalho.
- Corrigido problema que dificultava o uso de datas e horários no navegador Firefox.
- Ajustes no tratamento de datas ao realizar a consolidação do Plano de Trabalho.
## 2.9.4 09/12/2025
### Modificado
- Regras de acesso mais consistentes entre perfis.
- Mensagens mais claras quando uma ação não é permitida.
- Comentários já cadastrados voltam a ser exibidos na listagem de plano de entrega
### Corrigido
- Ajustes nas permissões das telas de Configurações (Unidade e Usuário).
- Correções de visibilidade e bloqueio de ações conforme o perfil.
- Corrigida edição de entrega em Plano de Entrega que evitava o preenchimento automático da data em edição de entrega
- Corrigido erro que impedia chefe de unidade cancelar conclusão de plano de entrega
- Erro de notificação ao Microsoft Teams quando ocorre um erro interno no sistema
## 2.9.3 09/12/2025
### Adicionado
- Avisos de erro interno do sistema enviados ao Microsoft Teams, com informações básicas para acompanhamento rápido.
### Modificado
- Melhorias de desempenho em carregamento e operações frequentes, tornando o uso mais ágil e fluido.
### Corrigido
- Ajustes no fluxo de “forçar SIAPE”: mensagens mais claras, validações adicionais e resposta mais estável em casos de erro.

## 2.9.2 05/12/2025 (Hotfix)
### Adicionado
- Suporte ao Elastic APM na infraestrutura Docker, permitindo monitoramento de performance do PHP com variáveis configuráveis via `.env`.
### Modificado
- Ajustes na integração e configuração do APM para permitir habilitar/desabilitar por ambiente e manter desativado por padrão quando não definido.
## 2.9.1 05/12/2025 (Hotfix)
### Modificado
- Registro de consultas lentas diário: o arquivo de log de consultas lentas passa a ser gerado diariamente no formato `dd-mm-YYYY-mysql-slow.log`, facilitando auditoria e organização dos registros.
- Criação automática do log diário: adicionamos um agendamento para garantir a criação do arquivo de log do dia com as permissões necessárias antes do início das operações.
### Corrigido
- Estabilidade no monitoramento de desempenho: correções para evitar falhas na leitura e notificação das consultas lentas, garantindo avisos consistentes.
- Consistência ao notificar consultas lentas: ajustes na leitura do último registro válido do log para evitar mensagens incorretas.
### Segurança
- Melhoria no controle de limpeza de logs: adicionado processo diário para remoção de logs antigos (mais de 10 dias), reduzindo exposição e uso de armazenamento.

## 2.9.0 03/12/2025
### Modificado
- Melhorias significativas em desempenho das queries e adição de cache para otimização de performance
### Adicionado
- Monitoramento do desempenho das queries
- Notificação de performance das queries
## 2.8.3 01/12/2025
### Corrigido
- Corrigidos e simplificados os registros de pendências do chefe
- Corrigida a permissão para alteração de atribuições nos Perfis Master e Negocial
- Corrigido o acesso do usuário não participante do PGD à tela de Plano de Trabalho
- Problema em cidades com fuso horário UTC-2
- Corrigida listagem infinita em modal de vinculação de entregas em cadastro de entrega
### Modificado
- Regras para quem possui mais de uma matrícula: ao trocar de unidade, o sistema passa a escolher a matrícula correta automaticamente, reduzindo erros e evitando duplicidade.
- Exibição da matrícula ao trocar de unidade ficou mais clara e traz aviso quando a matrícula estiver em processo de inativação.
- Ajustes nas regras de edição de atribuições para usuários com múltiplas matrículas, deixando o uso mais previsível e consistente com os perfis de acesso.
- PEs e PTs cancelados não são mais enviados para a API do PGD.
## 2.8.2 24/11/2025
### Corrigido
- Corrigido o problema de exibição da modalidade presencial no plano de trabalho
- Corrigido o problema de exibição da tela de planos de trabalho quando usuário não é participante do PGD
## 2.8.1 18/11/2025
### Corrigido
- Corrigido o problema de exibição do regramento na lista de usuários
## 2.8.0 17/11/2025
### Adicionado
- Módulo de pendências do chefe
- Módulo de pendências do participante
- Informações na lista de usuários
- Indicadores de Equipes
- Indicadores de Entregas
- Indicadores de Gestão
- Configuração para exibir a opção de Problemas de Lotação
- Adicionado campo executora para indicar unidades que poder ter Plano de Entrega cadastrado
### Modificado
- O regramento agora é vinculado pela hierarquia de unidades.
- Melhorias no tratamento de unidades que não estão mais ativas (extintas): o sistema passa a marcá-las como inativas sem apagar seus dados, preservando histórico e vínculos.
### Corrigido
- Exportação de Status do PT no Relatório de PT
- Filtro de Situação da conclusão no Relatório de PE
- Exportação de Modalidade SIAPE no Relatório de Agentes Públicos
### Removido
- Removido limite máximo de 100% CHD por entrega em Plano de Trabalho
- Tela de seleção de participante no regramento
## 2.7.8 10/11/2025
### Corrigido
- Pesquisa por CPF no SIAPE: agora, quando existem vários usuários com o mesmo CPF e matrículas diferentes, todos aparecem na lista de resultados.
- Exportação por CPF no SIAPE: o arquivo gerado foi corrigido e passa a abrir normalmente, mesmo quando há múltiplos registros.
- Aviso sobre dados do SIAPE na tela de resultados: texto menor e melhor posicionado para facilitar a leitura.
### Modificado
- Integração com o SIAPE: aprimoramos a atualização das matrículas ausentes dos usuários, com mais validações e registros, tornando o processo mais confiável.
- Endereços de e‑mail temporários: quando a matrícula não estiver preenchida, o sistema cria automaticamente um e‑mail temporário único para evitar duplicidades.
- Tela de resultados da consulta de CPF no SIAPE: o carregamento foi aprimorado para exibir, de forma consistente, todos os usuários retornados pela consulta.
## 2.7.7 29/10/2025
### Corrigido
- Correção do bloqueio de planos de trabalho
- Não permitir a duplicidade de atribuições para o agente público
### Modificado
- Desbloqueio da clonagem do Plano de Trabalho e Plano de Entrega para outros status
- Regra de exclusão de agentes públicos: apenas os agentes com perfil colaborador (usuário externo) são passíveis de exclusão.
- Aba "mais informações" de agentes públicos: campos do formulário são apenas para leitura, impossibiliando a edição por essa tela.

## 2.7.6 24/10/2025
### Corrigido
- Colaboradores externos com vinculo no siape.
- Erro ao buscar Plano de Trabalho indicando Unidades Subordinadas sem selecionar unidade executora.
### Modificado
- ADM Negocial acessa todos os seus vínculos nos Relatórios
- Ao selecionar a opção "Unidades Subordinadas", campo "Unidade Executora" é obrigatório na busca de Plano de Trabalho.
### Adicionado
- Bloqueio para inclusão de novo Plano de Trabalho ou Plano de Entrega quando houver pendências em mais de 2 dos respectivos planos.

## 2.7.5 20/10/2025
### Adicionado
- Opção para Reiniciar Envios à API PGD, o que permite um reenvio completo da base completa à API.
### Corrigido
- Envio de participantes que não possuem regramento ativo

## 2.7.4 13/10/2025
### Modificado
- Atualizado o arquivo update.sh para incluir o parâmetro --deploy-seed
- Modificado a validação do CPF ao processar Usuário Siape
### Corrigido
- Status vazio na tela de servidores
- Correção na paginação dos Planos de Trabalho

## 2.7.3 06/10/2025
### Corrigido
- Corrigido envio de Contribuições da Própria unidade

## 2.7.2 02/10/2025
### Corrigido
- Corrigido matriculas duplicadas

## 2.7.1 01/10/2025
### Adicionado
- Campo de identificação única (ident_unica) nas tabelas de usuários e integração de servidores para melhor controle de dados
### Corrigido
- Correção de resultados duplicados na consulta de unidades vinculadas ao usuário
- Corrigido botão para adicionar atividades no registro de execução
### Modificado
- Alterado o nome do relatório de CPF's inexistentes, bloqueados e/ou exonerados do SIAPE de Blacklist Servidor para "CPFs indisponíveis"

## 2.7.0 30/09/2025
### Adicionado
- Registro de Horas nos Afastamentos
- Exclusão de Colaboradores externos
- Sistema de múltiplas matrículas para usuários
- Exibição do número de matrícula do usuário no módulo de gestão
- Filtros de unidades por matrícula do usuário
- Novos campos PGD e jornada de trabalho na integração SIAPE
- Validação de entregas na criação do plano de trabalho
- Somente deve ser possível editar um PT se o registro de execução não tiver sido concluído
- O registro de execução só deve ser feito após o plano de trabalho entrar no status "Aprovado"
- O participante deve preencher TODOS os campos de descrição dos trabalhos realizados, antes de concluir o registro de execução
- Ao cancelar avaliação do plano de trabalho, na tela de planejamento o mesmo deve retornar ao status "Aprovado"
### Corrigido
- Corrigido regra para clonar planos de entrega
- Corrigido criação dos registros de execução após edição do plano de trabalho
- Correção na Nota e Situação de Reavaliação no Relatório de Planos de Trabalho
- Correção no envio de Notas das Avaliações dos Planos de Trabalho para API 
- Validação de código de unidade vazio antes do processamento no SIAPE
- Remoção de log redundante de erro no serviço de integração
- Melhorias no processamento de dados e tratamento de erros na integração SIAPE
### Modificado
- Afastamentos passam a ser denominados de Ocorrências
- Métodos de integração de servidor modificados para usar CPF e matrícula
- Melhorias no processamento de dados da integração SIAPE
- Aprimoramento do tratamento de unidades extintas
- Agrupamento de Planos de Trabalho por unidade na listagem de planejamento

## 2.6.5 22/09/2025
### Corrigido
- Alerta do PT em unidade diferente aparecendo mesmo quando está sendo feito na própria unidade de lotação
- Corrigido colaborador externo com dados no SIAPE (agora deixará de ser externo e se tornará um colaborador do sistema).

## 2.6.4 10/09/2025
### Corrigido
- Correção de constraint de chave estrangeira na modalidade PGD
- Ajustes na tabela de usuários para modalidade PGD nullable
- Melhorias nas mensagens de erro e tratamento de exceções
- Correção de problemas na carga individual SIAPE
## 2.6.3 08/09/2025
### Corrigido
- Permissões nos Relatórios
### Removido
- Indexação de ambiente de homologação nos buscadores

## 2.6.2 25/08/2025
### Adicionado
- Envio de contribuições não vinculadas a Planos de Entrega
- Readicionada importação da jornada de trabalho do SIAPE
- Adição de campo situação do agente público no SIAPE
- Opção de ativar temporariamente o agente público
- Adição de novo perfil (Consulta), usado para agentes públicos inativos    
- JOB diário para inativar agentes públicos ausentes na integração SIAPE
### Modificado
- Adição da data e homologação e de conclusão no Relatório de Planos de Entrega
- Adição da situação de conclusão no Relatório de Planos de Entrega
- Adição da jornada de trabalho no Relatório de Agentes Públicos
- Adição de campo situação no Relatório de Agentes Públicos
### Corrigido
- Correção do campo de Situação de Avaliação no Relatório de Planos de Entrega
- Correção de buffer no Envio de Planos de Trabalho
- Correção de Texto com número de assinaturas solicitadas no Plano de Trabalho

## 2.6.1 10/08/2025
### Corrigido
- Corrigido erro no relacionamento de atribuições do usuário
- Correção do Relatório de Unidades
- Correção do Relatório Detalhado de Planos de Trabalho
- Modificações de collation dos Relatórios de Planos de Trabalho, Entrega e Unidades

## 2.6.0 08/08/2025
### Adicionado
- Relatório de Agentes Públicos
- Relatório de Unidades
- Alerta ao assinar plano de trabalho que exijam a assinatura de um ou três agentes públicos
- Contador de assinaturas
- JOB de inativação de agentes públicos excluídos na integração SIAPE
- Flag para identificar situação de agentes públicos (ativo, inativo, ativo temporário)
- Opção para ativar temporariamente o agente público
- Novo perfil (Consulta), usado para agentes públicos inativos
### Corrigido
- Corrigido erro de cardinalidade na integração com SIAPE
- Corrigido erro na exclusão de atribuições do usuário
- Corrigido assinaturas de planos de trabalhos de unidades sem chefias
- Collation no Relatorio de Planos de Trabalho
- Exibição incompleta do Relatório de Planos de Trabalho
- Exibição incompleta do Relatório de Planos de Entrega
- Situações dos planos cancelados no Relatórios de Planos de Trabalho
- Exibição dos Planos de Entrega de origem da Própria Unidade no cadastro de Planos de Trabalho

### Removido
- Permissão para Adm. master inativar unidades
- Botões de relatório (legado) em planos de trabalhos

## 2.5.3 29/07/2025
### Corrigido
- Corrigida permissão do Relatório de Planos de Trabalho
- Corrigida permissão do Relatório de Planos de Entrega
- Corrigido a rota de acesso ao SIAPE INDIVIDUAL de Unidades

## 2.5.2 28/07/2025
### Adicionado
 - Clonagem de Plano de Entrega
 - Inclusão de ícones e alertas para unidades sem chefia e/ou com chefias substitutas
 - Inclusão de job de inativação de servidores excluídos no SIAPE
 - Validações ao lotar um servidor (prevenindo ser chefe em outra unidade)
### Modificado
- Modificado ícone de "ativo" da situação das unidades executoras
- Removida chefia titular de unidades sem chefias no SIAPE
- Removida chefia titular de unidades onde o seu chefe está lotado em outra unidade (SIAPE)
- Servidores e chefias lotados em outras unidades continuarão vinculados à sua unidade anterior, caso haja qualquer tipo de plano de trabalho na unidade (independente do status do plano)
- No processamento individual do SIAPE por CPF, agora todos os vínculos do servidor são limpos, forçando um novo vínculo
- No processamento individual do SIAPE por unidade, agora a data de modificação é forçada (como já é feito no processamento por CPF)
- No processamento individual do SIAPE por unidade, agora são processados também os servidores e chefias, além da própria unidade
- Centralizadas a maioria das mensagens de log do fluxo do SIAPE no arquivo siape.log
- Chefia não altera mais a lotação de um servidor (o servidor deve estar previamente lotado na unidade) 
### Corrigido
- Alterado a forma de buscar chefias na base de dados, se baseando na lotação do servidor
- Corrigido vínculo de chefia em uma unidade quando o servidor está lotado em outra unidade
- remoção dos dados de servidores aposentados do tenant da FUNASA (centralizado)

## 2.5.1 24/07/2025
### Corrigido
- Correção dos relatórios para bancos de dados MySQL;
- Correção nas listagens que estavam passando dos limites da página;
- Correção na seleção do plano de entrega no cadastro de Planos de Trabalho.

## 2.5.0 21/07/2025
### Adicionado
- Relatório de Planos de Trabalho
- Relatório de Planos de Entrega
- Adição da Data de Recurso
- Tela e componente no front para exibir erro 500
### Corrigido
- Remoção e validação de duplicidade na relação de usuários com unidades
### Modificado
- Opção para ver logs em cada registro das listas

## 2.4.2 03/07/2025
### Corrigido
 - Correção na edição de planos de entrega
 - Mudança na forma de atualizar cidades e UFs das unidades vindas do SIAPE
 - correção na busca dos códigos dos orgãos das unidades no SIAPE

## 2.4.1 13/06/2025
### Corrigido
 - Bug na habilitação do pedágio
 - Bug na criação de plano de trabalho pelo perfil colaborador

## 2.4.0 11/06/2025
### Adicionado
 - Função para bloquear o teletrabalho para servidores em pedágio
 - Filtros no módulo de Agendamento de Jobs.
 - Edição de Agendamentos.
 - Adicionada opção de periodicidade dos Agendamentos.
 - Adicionado a opção de processar um cpf no fluxo de consulta do SIAPE
 - Adicionado a opção de processar uma unidade no fluxo de consulta do SIAPE
### Modificado
 - Redução do tamanho do banco de dados, pela modificão da utilização do Redis pelo Telescope. 
 - Redução do tamanho da imagem de Build, agilizando a atualização do sistema.
 - Redesenhado o layout de consultas do SIAPE (CPF e Unidade).
 - Alterado o formato de download do xml de unidade (agora virá zipado como no CPF)
### Corrigido
 - Corrigido erro 403 ao registrar execução do Plano de Trabalho (PT).
 - Corrigida a ordenação incorreta dos processos da Comissão de Validação (CV)
## 2.3.20 27/05/2025
### Corrigido
 - Correção no SQL de vinculos do SIAPE.
## 2.3.19 19/05/2025
### Modificado
 - Adicionado as regras de perfis do SIAPE o perfil Administrador Geral
 ### Removido
 - Removido os campos de jornada advindos do SIAPE e do sistema
## 2.3.18 12/05/2025
### Adicionado
 - Recurso para clonar plano de trabalho
 - Filtro default para listagem de planos de trabalho - UMenidades subordinadas
### Corrigido
 - Correção em filtros do plano de entrega
 - Mensagem de erro 503
## 2.3.17 25/04/2025
### Corrigido
 - Horário de vigência do Plano de trabalho, não é mais considerado.
 - Listagem de Registros de Execução
 - Ajustado erro que removia a matrícula SIAPE ao alterar o usuário
### Modificado
 - Adicionado permissão para listar todas unidades

## 2.3.16 16/04/2025
### Corrigido
 - Path do plugin Tinymce 
 - Corrigido regras da execução do job do SIAPE
 
## 2.3.15 11/04/2025
### Corrigido
 - Correção de erro no TCR ao editar o plano de trabalho
 - Correção na abertura do link de autorização nos Regramntos
### Modificado
 - Aperfeiçoamento da interface de login do Painel SaaS
 - Modificação dos menus no Painel SaaS

## 2.3.14 01/04/2025
### Corrigido
 - Ajustes em capacidades

## 2.3.13 28/03/2025
### Adicionado
 - Novo Filtro de Unidades Subordinadas - Plano Entrega.
 - Novo Filtro de Unidades Subordinadas - Plano Trabalho.
### Modificado
- Fixados os valores das variáveis de ambiente APP_ENV, CACHE_DRIVER e QUEUE_CONNECTION, para
evitar erros comuns de má configuração, nos envios de dados e sincronização;
### Corrigido
 - Ajustes nas capacidades dos perfis: Colaborador, Chefe de Unidade, Adm Negocial e Adm Master.
 - Correção para carregar o regramento atual em Planos de Trabalho.
 - Adicionada renovação do token de envio, para evitar erro na expiração do token durante o envio.
### Removido
 - Removido job de exportação de Todos os Tenants, para evitar dubiedade.

## 2.3.12-Hotfix 24/03/2025
### Corrigido
 - Correção nos filtros de Planos de Entrega

## 2.3.12 24/03/2025
### Corrigido
### Adicionado
 - Adição dos perfis: Adm Master e Colaborador
 - Permissão para incluir agentes públicos como Colaborador
### Modificado
 - Atualização de todos os perfis de desenvolvedores para Adm Master
 - Ajustes nas capacidades para os novos perfis
### Removido
 - Alteração de lotação pelo caminho da chefia


## 2.3.11 13/03/2025
### Corrigido
 - Correção dos vinculos com unidades pai e path inválidos
### Removido
 - Removido dados sensiveis do XML de dados pessoais do SIAPE 
 - Opção para clonar planos de entrega e trabalho
### Adicionado
 - Dispensa de homologação de PE para unidades imediatamente inferiores
## 2.3.10 27/02/2025
### Corrigido
 - Correção na sanitização do xml de servidores do SIAPE
### Adicionado
 - Adicionado lista de servidores excluídos do SIAPE no sistema
### Modificado
 - Melhoria na mensagem de erro quando da inclusão de participantes no programa por não participantes ou que não sejam de chefia.
 - Modificado texto de Unidade Executora para Executora no cadastro de Cadeia de Valor

## 2.3.9 24/02/2025
### Corrigido
 - Correção no SIAPE ao parar as lotações ao encontrar um usuário com unidade excluída.
 - Correção ao exibir atribuições onde o servidor tem vinculo com unidades inativas/excluídas

 ### Adicionado
 - Adição de Formulário de Relato de Erros de Lotação no SIAPE

## 2.3.8 15/02/2025
### Corrigido
 - Correção da palavra "eletrônica" na tela de assinatura eletrônica
 - Correção nas falhas ao salvar logs com parametro incorreto
 - Correção no erro ao alterar a unidade pai de uma unidade
 - Correção no clone de Plano de Trabalho
### Adicionado
 - Adicionado a busca de unidades no menu de consultas da tela do desenvolvedor
 - Adicionado a busca de dados dos dados pessoais de um CPF na tela de consulta de um CPF
 - Seeder para corrigir FUNARTE
 - Capacidade para restringir mudança de unidade instituidora
### Modificado
 - reestruturado a tela de configuração de Job's
 - Modificado tela de exibição de execução do SIAPE, exibindo Sistema quando job executar e exibindo corretamente o status de unidades e servidores.
### Removido
 - Seeder de correções passadas
## 2.3.7 07/02/2025
### Corrigido
 - Correção no seeder In24_2023Seeder
 - Correção na avaliação do plano de trabalho e permissão de recursos somente para notas "INADEQUADO" e "NÃO EXECUTADO"
 - Correção no envio de Planos de Entrega não avaliados
## 2.3.6 27/01/2025
### Removido
 - Menus não funcionais
## 2.3.5 24/01/2025
### Adicionado
 - Consulta de dados funcionais do SIAPE de um CPF na tela do Desenvolvedor
### Corrigido
 - Correção no envio ao PGD de planos de entrega Avaliados
 - Adição no envio ao PGD de planos de entrega re-avaliados
 - Remoção de unidades raizes duplicadas
 - Correção na falha ao inserir unidades sem vínculos acimas

## 2.3.4 03/01/2025
### Adicionado
 - Adicionada opção parta forçar Envio imediato
 - Adicionado número do Envio ao PGD
### Modificado
 - Otimizações no envio ao PGD
 - Melhoria na identificação dos Jobs de Envio
### Corrigido
 - Correção na atualização dos vínculos com unidade pai de uma unidade modificada via SIAPE
## 2.3.3 18/12/2024
### Adicionado
 - Adição da Unidade Autorizadora no Painel
 - Adição de Job para envio individual de Tenant
 - Consulta Audit no Painel
### Corrigido
- Envio da Matrícula SIAPE para a API PGD
- Comando para enviar manualmente para API PGD
### Modificado
 - Remoção da Unidade Autorizadora dos Regimentos
 - Modificada Unidade Autorizadora no Envio para API PGD
 - Melhorias de uso de memória no Envio para a API PGD
 - Busca do codigo UORG feito a partir da requisição do SIAPE
### Removido
 - Remoção das configurações do painel de integração:
    Auto-incluir
    Codigo unidade raiz
    Upag
    Codigo UORG
## 2.3.2 03/12/2024
### Adicionado
 - Fragmentado dados inseridos no banco pelo SIAPE
 - Adição de Logs de processamento da API PGD
 - URL da API PGD nos Tenants
 - Consulta aos logs do Envio da API PGD
 - Envio para a API PGD dividido em jobs menores
### Corrigido
 - Texto do participante no TCR
 - Servidores temporários não conseguiam assinar planos de trabalho
 - Alteração na busca da lotação de servidores temporários
 - Removido duplicação de jobs ao editar o tenant
 - Carga de Tipos de Motivo de Afastamento não carregavam corretamente no Seeder
 - Regramento padrão nos planos de trabalho, entrega e seleção de participantes carregava unidade errada
### Modificado
 - Desabilitado edição do TCR compilado em plano de trabalho
 - Retirado opção do texto complementar da unidade executora no formulário do plano de trabalho
 - Configurações do supervisor para envio da API PGD
 - Removidos menus de Tipos de Meta, Tipos de Avaliação, Tipos de Modalidade, Tipos de Motivos de Afastamento
## 2.3.1 23/10/2024 (Hotfixes)
### Adicionado
 - Migrate para agendar os JOBS do SIAPE automaticamente
### Corrigido
 - Ajuste da fila de JOBS
### Modificado
 - Adicionado validação na tela de execução do SIAPE
### Removido
 - Módulo dump do tenant no painel
 - Retirado código de integração da chefia substituta
 - Arquivos obsoletos
### Obsoleto
 - LogChanges 
## 2.3.0 - 18/10/2024
### Modificado
 - Modificação da busca dos dados do SIAPE, com tabelas auxiliares
 - Alteração no processamento dos dados do SIAPE, alterando das requisições e passando para os dados da tabelas auxiliares
 - Aumento no timeout do processamento SIAPE e processamento em fila diferente
 - Envio para a API PGD em conformidade com a versão 3.2.1
### Adicionado
 - Adicionado botão no painel dos tenantes para forçar uma atualização completa de dados do SIAPE
 - Adição do Telescope para monitoramento das consultas e logs
 - Adição do Horizon para monitoramento dos Jobs
 - Adicionado módulo dump do tenant no painel
 - Adicionado módulo central_domains no painel
### Corrigido
 - Consulta na busca das cidades no SIAPE 
 - Correção do tamanho do campo fundamentos/objetivo.
 - Correção ao editar um tenant.
 - Correção ao editar unidade.
## 2.2.0 - 04/10/2024 (Hotfixes)
### Segurança 
- Adicionado validações para usuários do painel.
- Adicionado validações para manipulação dos dados do tenant.
### Corrigido
- Correção para associar o perfil do usuário baseado na informação de chefia.
### Removido
- Remoção de arquivos não usados.
## 2.1.3 - 03/10/2024
### Corrigido
- Correção no SIAPE falha de processamento servidores dos dados para banco de dados

## 2.1.2 - 30/09/2024
### Corrigido
- URL de redirecionamento do login único (GovBR).
- CPF do Desenvolvedor, aceitar somente números (Tenant).
- Atualizar usuário ao atualizar dados do tenant.
### Adicionado
- Opção para o usuário do painel alterar a senha.
## 2.1.1 - 18/09/2024 (Hotfixes)
### Corrigido
- Validação de Planos de Entrega.
- Seleção automática do regramento.
- Não permitir o uso da atribuição "Lotado" (somente SIAPE).
- Permissão para Administrador negocial editar o template do TCR.
- Permissão para Administrador negocial não visualizar o menu cadastros.
## 2.1.0 - 06/09/2024
### Adicionado
- Campo para informar a unidade autorizadora no regramento.
- Opção para clonar Planos de Trabalho e Planos de Entrega.
- Adicionado nível de "Configurador" do tenant
- Adiciona Auditoria do Sistema
- Adição de campos para informar usuário e senha da API PGD nos Tenants
### Corrigido
- Correção para refletir afastamentos nos registros de execução.
- Correção para incluir Planos de Trabalho no mesmo dia de início do regramento.
- Correção na regra para bloquear Planos de Trabalho com datas sobrepostas
- Correção do cadastro do tenant
- Correção no login da Azure(Microsoft)
### Removido
- Arquivos de documentação. Documentação oficial será no site do PGD
- Acesso direto ao SIAPE
### Modificado
- Remoção do caracter '#' dos endereços (URL) do sistema
- Modificação no acesso aos dados do SIAPE, alterando de conexão direta ao SIAPE para o conectaGov, no painel do administrador deverá ser alterado a rota e inserido a chave e senha.
- Alterado a forma que é definição de chefia e chefia substituta no sistema, se baseando nos campos advindos do SIAPE
### Segurança 
### Obsoleto 
### Não Publicado
- Exportação de dados para o Programa de Gestão - PGD
