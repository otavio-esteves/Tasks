# Auditoria do Tasks em 28 de dezembro de 2026

## Correções aplicadas e verificadas

Os nove achados receberam correções no repositório. Os resultados das seções seguintes registram o comportamento do commit auditado.

- O lockfile recebeu as quatro atualizações da seção 1. A auditoria completa do Composer, a de produção e a do npm retornaram zero avisos.
- A gravação de categorias e vínculos de usuários agora bloqueia as equipes de destino na transação. A listagem de categorias identifica equipes excluídas em dados antigos. O login usa uma equipe adicional ativa quando a principal foi excluída, ou encaminha o usuário para aguardar acesso.
- As edições de equipes preservam mudanças independentes e sinalizam conflitos. A edição de vínculos combina inclusões independentes e pede revisão antes de aplicar uma remoção baseada em dados desatualizados.
- A [migration de acesso](../database/migrations/2026_12_28_000000_enforce_single_system_setting.php) consolida registros idênticos e interrompe a execução se houver divergências. O banco garante uma única configuração e o repositório grava com um `upsert` atômico. A transferência da conta pública exige confirmação da equipe de destino.
- O histórico registra os nomes dos responsáveis na alteração. A exclusão da conta registra a retirada da atribuição com o identificador do usuário e preserva os demais responsáveis. Eventos antigos exibem “Responsável removido” quando o nome está indisponível.
- A listagem de tarefas, os indicadores e Meu Trabalho retornam à última página válida após mudanças no conjunto filtrado. A edição rápida de categoria abriu as opções em uma linha própria, abaixo dos demais campos.

**Validação após as correções.** A suíte passou com 272 testes e 2.498 asserções, incluindo 17 novos testes. O build, o Pint e o Larastan passaram. Em 11 cenários com duas conexões PostgreSQL, confirmei a espera pelo bloqueio e o resultado da segunda operação. Os cenários cobriram as duas ordens de exclusão de equipe e criação ou transferência de categoria e usuário, a primeira gravação simultânea de acesso e as duas ordens de promoção e seleção da conta pública.

No Chromium, verifiquei a confirmação da transferência pública, o fechamento do seletor por Escape e a gravação de uma categoria de nome longo. Em 390, 1.024 e 1.366 px, o seletor coube na linha e deixou o prazo visível. A migration foi aplicada na cópia isolada. O [guia de atualização](setup.md#atualizar-uma-instalação-existente) descreve o tratamento de configurações divergentes.

**Revisão avaliada** `8f6d0d8` da branch `main`. A suíte passou com 255 testes e 2.375 asserções. O Composer encontrou cinco avisos em três dependências de produção. Uma atualização experimental eliminou os cinco avisos e passou pela mesma suíte.

**Prioridade de correção** Em paralelo à atualização das dependências, recomendo proteger a gravação dos vínculos com equipes. Reproduzi uma falha na tela de categorias, um redirecionamento de login para uma equipe excluída e a perda de atribuições de tarefas durante a edição por dois administradores.

## Escopo e método

Revisei as rotas, policies, casos de uso, repositórios, migrations, componentes Livewire, views, JavaScript, CI e documentação de instalação e deploy. Consultei as [diretrizes de arquitetura](architecture-guidelines.md), os [requisitos](tasks-requirements.md) e as auditorias de [24 de dezembro](auditoria-2026-12-24.md) e [25 de dezembro](auditoria-interface-2026-12-25.md).

Usei uma cópia do commit com Sail, PHP 8.2.37, Node.js 24.24.0, PostgreSQL 18 e Redis, com chave, rede, volumes e bancos próprios. Os contêineres da auditoria usaram a rede interna do Docker. A validação de interface usou Chromium com Playwright 1.58.2 e dados de demonstração. O ambiente de produção ficou fora do escopo.

Oito cenários temporários de PHPUnit e Livewire, com 33 asserções, confirmaram os comportamentos descritos abaixo. Nos testes de concorrência, usei duas instâncias de formulário ou intercalei operações com o listener de consultas do Laravel. O listener executou a segunda operação depois da leitura da primeira, na mesma conexão de teste. Isso reproduz a ordem das operações de forma determinística. A verificação de espera por bloqueios entre conexões PostgreSQL fica para os testes de regressão.

## Achados por prioridade

| Prioridade | Achado | Efeito observado |
| --- | --- | --- |
| Alta | Dependências PHP | O comando de auditoria do CI retornou código 1. |
| Alta | Exclusão de equipe durante gravação | A categoria ativa ficou sem equipe visível. Um usuário vinculado à equipe excluída recebeu HTTP 404 após o redirecionamento inicial. |
| Alta | Edição simultânea dos vínculos de um usuário | Um formulário antigo removeu uma equipe recém-adicionada e uma atribuição de tarefa. |
| Alta | Primeira gravação das configurações de acesso | Duas gravações intercaladas criaram dois registros de configuração. |
| Alta | Transferência da conta de leitura pública | A mudança da equipe principal alterou imediatamente a equipe disponível sem login. |
| Média | Edição simultânea de equipes | Salvar apenas o ícone restaurou o nome antigo da equipe. |
| Média | Histórico de responsáveis | A remoção de um responsável apareceu como “Sem responsável” nos dois lados da alteração. |
| Média | Paginação de tarefas | Após excluir o único item da última página, a listagem ficou vazia com 15 tarefas restantes. |
| Baixa | Edição rápida da categoria | O menu cobriu parte do prazo em 390 e 1.024 px. |

## 1. Dependências de produção e CI

O [workflow](../.github/workflows/main.yml#L76) executa `composer audit --locked --no-interaction` antes do build e dos testes. Tanto a auditoria completa quanto a execução com `--no-dev` retornaram `Found 5 security vulnerability advisories affecting 3 packages.` O [lockfile](../composer.lock) contém as três versões afetadas.

| Pacote | Versão do projeto | Versão validada | Avisos |
| --- | --- | --- | --- |
| `egulias/email-validator` | 4.0.5 | 4.0.7 | Dois de gravidade alta, relacionados à validação de endereços e ao consumo de CPU. [GHSA-gqww-hx7q-rvqm](https://github.com/egulias/EmailValidator/security/advisories/GHSA-gqww-hx7q-rvqm) e [GHSA-8fc8-4g95-gg3h](https://github.com/egulias/EmailValidator/security/advisories/GHSA-8fc8-4g95-gg3h) |
| `league/commonmark` | 2.11.1 | 2.12.0 | Um de gravidade média na extensão de conteúdo incorporado. [GHSA-5gh6-chcf-gvwv](https://github.com/thephpleague/commonmark/security/advisories/GHSA-5gh6-chcf-gvwv) |
| `nesbot/carbon` | 3.16.1 | 3.17.0 | Um de gravidade média e um de gravidade baixa no processamento de datas e intervalos. [GHSA-5cvh-686p-h46c](https://github.com/CarbonPHP/carbon/security/advisories/GHSA-5cvh-686p-h46c) e [GHSA-3hfg-7jjg-93f8](https://github.com/CarbonPHP/carbon/security/advisories/GHSA-3hfg-7jjg-93f8) |

O cadastro público e o login usam a regra de e-mail do Laravel. A revisão encontrou caminhos de validação de endereços, mas nenhum uso explícito de `EmbedExtension`, `CarbonInterval::createFromFormat()` ou `translateTimeString()` no código da aplicação. A gravidade da tabela vem dos avisos dos pacotes. O impacto direto em cada fluxo do Tasks permanece por confirmar. [Cadastro](../resources/views/livewire/pages/auth/register.blade.php#L25) e [login](../app/Livewire/Forms/LoginForm.php#L15).

**Correção validada na cópia.** O comando abaixo também atualizou `nette/utils` de 4.1.6 para 4.1.7. As duas auditorias do Composer passaram com zero avisos, assim como a suíte completa, Pint e Larastan. A atualização ficou restrita à cópia de validação. Para aplicar a correção, revisar e versionar o novo `composer.lock` em um commit próprio.

```bash
./vendor/bin/sail composer update egulias/email-validator league/commonmark nesbot/carbon --with-all-dependencies --no-interaction --no-progress
```

## 2. Exclusão de equipe entre validação e gravação

**Categoria.** Abri o formulário para uma equipe vazia. Depois que a validação confirmou a existência da equipe ativa, executei a exclusão lógica e deixei a criação continuar. O banco aceitou a categoria ativa, pois a chave estrangeira ainda encontrava a linha da equipe. A relação Eloquent retornou `null` e a tela falhou com `Attempt to read property "name" on null`.

**Usuário.** Repeti a sequência no vínculo de um usuário que aguardava acesso. A equipe foi excluída depois da consulta de existência e antes de `setTeams()`. O usuário ficou com o ID da equipe excluída. A rota inicial redirecionou para o painel dessa equipe, que respondeu HTTP 404.

O repositório de equipes bloqueia a linha da equipe ao consultar dependências. A criação de pastas e o envio de documentos também bloqueiam a equipe dentro da transação. A gravação de categorias bloqueia a categoria em edição, e a mudança de vínculos bloqueia o usuário e as tarefas. A equipe de destino pode mudar de estado entre a validação e a escrita.

**Correção proposta.** Consultar e bloquear as equipes ativas de destino na transação de escrita, em ordem de ID. Aplicar o mesmo controle na criação de usuários, na alteração de vínculos e na criação ou transferência de categorias. Se a equipe tiver sido excluída, devolver uma mensagem de domínio e manter o formulário aberto. Verificar as duas ordens de execução com conexões independentes e identificar registros ativos ligados a equipes excluídas antes de reparar dados existentes.

[Validação da categoria](../app/Livewire/Forms/CategoryForm.php#L22), [gravação da categoria](../app/Infrastructure/Persistence/Eloquent/EloquentCategoryRepository.php#L54), [validação dos vínculos](../app/Application/Users/ChangeUserTeams.php#L25), [gravação dos vínculos](../app/Infrastructure/Persistence/Eloquent/EloquentUserRepository.php#L155), [exclusão de equipe](../app/Infrastructure/Persistence/Eloquent/EloquentTeamRepository.php#L76), [biblioteca](../app/Infrastructure/Persistence/Eloquent/EloquentDocumentLibraryRepository.php#L34), [listagem de categorias](../resources/views/livewire/admin/category-manager.blade.php#L55) e [destino após login](../app/Application/Auth/ResolveUserHomeRoute.php#L16).

## 3. Edição simultânea dos vínculos de um usuário

Dois administradores abriram o mesmo usuário, inicialmente vinculado à equipe A. O primeiro adicionou B e o usuário recebeu uma tarefa em B. O segundo, com o formulário antigo, adicionou C e salvou. O resultado foi A e C. O vínculo com B e a atribuição da tarefa em B foram removidos.

O formulário envia a lista completa. O repositório bloqueia o usuário e trata todos os vínculos ausentes da lista como remoções, inclusive aqueles adicionados depois da abertura do formulário.

**Correção proposta.** Manter a seleção original em estado protegido e comparar os vínculos atuais sob o bloqueio do usuário. Aplicar apenas as adições e remoções solicitadas. Se houver conflito na equipe principal ou nas remoções, pedir revisão antes de desatribuir tarefas. Cobrir o caso de duas inclusões independentes e a remoção explícita de uma equipe com tarefas.

[Formulário de usuários](../app/Livewire/Admin/UserManager.php#L96) e [sincronização de equipes e responsáveis](../app/Infrastructure/Persistence/Eloquent/EloquentUserRepository.php#L155).

## 4. Mais de uma configuração de acesso

Com `system_settings` vazia, iniciei a primeira gravação. Após a consulta retornar vazia, uma segunda gravação criou a configuração de outra conta. A primeira operação prosseguiu e inseriu uma segunda linha. A contagem final foi dois.

A tabela permite vários registros. Tanto a leitura quanto a gravação usam `firstOrNew()` sem uma chave fixa. Com registros divergentes, a configuração aplicada depende da linha escolhida pela consulta.

**Correção proposta.** Garantir uma única configuração no banco por meio de uma nova migration e usar uma gravação atômica com chave estável. Antes da migration, verificar se existem configurações divergentes e confirmar com o administrador qual deve prevalecer. Testar a primeira gravação simultânea e a alternância entre acesso público e login obrigatório.

[Schema](../database/migrations/2026_09_12_020000_add_task_assignments_and_system_settings.php#L20) e [leitura e gravação](../app/Infrastructure/Persistence/Eloquent/EloquentSystemSettingRepository.php#L11).

## 5. Mudança da equipe disponível sem login

O comportamento segue a regra documentada de usar a equipe principal da conta pública. O risco está na transferência dessa conta pelo formulário de usuários, que informa a remoção de atribuições e omite o efeito sobre o acesso público.

Com a conta pública vinculada a A, o visitante recebeu HTTP 403 em B. Um administrador transferiu a conta para B em **Sistema → Usuários**. Na consulta seguinte, B respondeu HTTP 200 e exibiu a tarefa de teste. A passou a responder HTTP 403. A configuração em **Sistema → Acesso** permaneceu com a mesma conta.

**Correção proposta.** Identificar a conta pública no formulário de equipes, mostrar o nome da equipe que ficará disponível e solicitar confirmação da mudança. A decisão de exigir nova autorização em **Sistema → Acesso** cabe ao responsável pelo produto. Cobrir a troca da equipe principal e a simples inclusão de uma equipe adicional.

[Regra documentada](../README.md), [edição de vínculos](../resources/views/livewire/admin/user-manager.blade.php#L71), [seleção da conta](../app/Application/System/Queries/GetPublicAccessUser.php#L15) e [policy de equipes](../app/Policies/TeamPolicy.php#L15).

## 6. Perda de alterações na edição de equipes

Dois administradores abriram a mesma equipe. O primeiro alterou o nome de “Equipe Original” para “Equipe Alterada”. O segundo trocou apenas o ícone. O ícone mudou e o nome voltou a “Equipe Original”. Os dois formulários concluíram sem erro.

**Correção proposta.** Usar o padrão de edição de categorias para comparar os valores originais, atuais e submetidos. Preservar mudanças em campos independentes e sinalizar conflitos no mesmo campo. Recalcular o slug a partir do nome resultante.

[Formulário](../app/Livewire/Forms/TeamForm.php#L25), [gravação](../app/Infrastructure/Persistence/Eloquent/EloquentTeamRepository.php#L64) e [comparação em categorias](../app/Application/Categories/Data/UpdateCategoryData.php#L11).

## 7. Histórico de responsáveis após transferência

Ao transferir o único responsável de uma tarefa, o histórico guardou o ID anterior em `assignee_ids.from` e registrou a remoção. No painel, o nome desapareceu e os dois lados mostraram “Sem responsável”. A consulta de nomes é limitada aos membros atuais da equipe. A view descarta os IDs sem correspondência e usa o mesmo texto de uma lista vazia.

**Correção proposta.** Preservar o nome exibido no momento da alteração, respeitando a política de retenção de dados. Para eventos antigos, usar “Responsável removido” quando houver ID sem nome disponível. Reservar “Sem responsável” para a lista vazia. Cobrir a transferência e a exclusão de uma conta.

[Registro da alteração](../app/Infrastructure/Persistence/Eloquent/EloquentUserRepository.php#L173), [carregamento dos nomes](../app/Livewire/Team/TaskManager.php#L959) e [formatação do histórico](../resources/views/livewire/team/task-manager.blade.php#L1933).

## 8. Página vazia após exclusão

Com 16 tarefas, avancei à página 2 e excluí o único item. O paginador continuou na página 2, com última página igual a 1 e 15 tarefas disponíveis. O painel exibiu “Nenhuma tarefa encontrada”.

**Correção proposta.** Reaproveitar a verificação de página válida já usada em Avisos. Reconsultar a última página disponível quando a página atual exceder o limite. Testar também mudanças de status sob filtros ativos e a passagem de uma tarefa para zero.

[Exclusão](../app/Livewire/Team/TaskManager.php#L745), [listagem](../app/Livewire/Team/TaskManager.php#L932), [estado vazio](../resources/views/livewire/team/task-manager.blade.php#L1447) e [ajuste em Avisos](../app/Livewire/AnnouncementBoard.php#L163).

## 9. Sobreposição no seletor de categoria

No Chromium, abri a edição rápida da categoria na lista. O menu mediu 208 px de largura em uma coluna de 149 px a 390 px de largura de tela e de 98 px a 1.024 px. Nos dois tamanhos, a verificação do elemento sob o ponteiro confirmou que a opção de categoria cobria parte da área do prazo. Em 1.024 px, cobria o centro do campo.

**Correção proposta.** Reservar uma linha para as opções quando a coluna for estreita ou limitar o menu à largura disponível. Conferir nomes longos, navegação por teclado e os tamanhos de 390, 1.024 e 1.366 px. [Seletor de categoria](../resources/views/livewire/team/task-manager.blade.php#L1394).

## Validação

| Verificação | Resultado |
| --- | --- |
| Instalação e build | `composer install`, `npm ci` e `npm run build` passaram. O npm bloqueou o script de pós-instalação do esbuild e o Vite concluiu o build. |
| Testes | `artisan test --compact` passou com 255 testes e 2.375 asserções antes e depois da atualização experimental. |
| Arquitetura | `artisan test tests/Unit/ArchitectureTest.php --compact` passou com 8 testes e 1.023 asserções, incluídos na suíte. A revisão confirmou a separação entre casos de uso, repositórios e componentes nos fluxos examinados. |
| Estilo e análise | `pint --test` e `composer analyze` passaram. Larastan analisou 156 arquivos no nível 5. |
| Dependências | `npm audit --audit-level=low` passou com zero avisos. As duas auditorias do Composer passaram após a atualização experimental. |
| Cenários adicionais | Oito testes temporários com 33 asserções confirmaram os comportamentos dos itens 2 a 8. As asserções documentam o comportamento observado, inclusive os defeitos. |
| Interface | A preferência de lista persistiu após limpar os cookies, fazer novo login, mudar de 1.366 para 390 px e recarregar a página. A linha coube na largura disponível nos dois tamanhos. |
| Checklist | Três etapas foram reordenadas com a seta para baixo e depois por arraste. A ordem final persistiu após recarregar e reabrir a tarefa. |

### Comandos

```bash
./vendor/bin/sail up -d
./vendor/bin/sail composer install --no-interaction --no-progress
./vendor/bin/sail artisan key:generate
./vendor/bin/sail npm ci
./vendor/bin/sail npm run build
./vendor/bin/sail artisan test --compact
./vendor/bin/sail artisan test tests/Unit/ArchitectureTest.php --compact
./vendor/bin/sail pint --test
./vendor/bin/sail composer analyze
./vendor/bin/sail artisan route:list --except-vendor
./vendor/bin/sail composer audit --locked --no-interaction
./vendor/bin/sail composer audit --locked --no-dev --no-interaction
./vendor/bin/sail npm audit --audit-level=low
./vendor/bin/sail artisan migrate --seed --no-interaction
./vendor/bin/sail artisan test tests/Feature/AuditProbeTest.php --compact
./vendor/bin/sail down
git diff --check
```

O comando de atualização da seção 1 foi precedido de uma simulação com `--dry-run`. A geração da chave, a carga de demonstração e os testes adicionais ocorreram na cópia isolada. Para o navegador, instalei o Playwright em um diretório temporário e executei os roteiros com a imagem `mcr.microsoft.com/playwright:v1.58.2-noble`.

### Ocorrências durante a execução

- A consulta inicial ao Docker avisou que `WWWUSER` e `WWWGROUP` estavam ausentes. A cópia recebeu os IDs do usuário local. A busca em `resources/views/livewire/auth` retornou `No such file or directory`. Os formulários estão em `resources/views/livewire/pages/auth`.
- O host retornou `ModuleNotFoundError: No module named 'playwright'` e `node: command not found`. A imagem de navegador retornou `Cannot find module 'playwright'`. A instalação do pacote no diretório temporário resolveu o problema. O primeiro clique automatizado deu `Timeout 5000ms exceeded` no botão coberto pela linha em modo lista. O roteiro passou a clicar no código visível da tarefa.
- Na primeira execução dos testes adicionais, a contagem de “Sem responsável” encontrou três ocorrências em vez de duas por incluir a listagem. A verificação foi limitada ao histórico. O teste de categoria passou a verificar explicitamente a exceção da view e o registro persistido. No teste de vínculo, a primeira tentativa intercalou a exclusão antes da consulta de existência e recebeu `InvalidUserTeam`. Ajustei o listener para executar após a consulta da equipe de destino.
- O Pint sinalizou o arquivo temporário `browser/AuditProbeTest.php` na segunda rodada. A verificação passou depois de mover o arquivo para fora da cópia.
