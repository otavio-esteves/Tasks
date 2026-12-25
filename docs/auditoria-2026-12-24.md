# Auditoria do Tasks em 24 de dezembro de 2026

## Correções verificadas em 25 de dezembro de 2026

Os oito achados abaixo descrevem o commit auditado. A validação das correções ocorreu em uma cópia isolada com Sail e PostgreSQL 18.

| Achado | Correção e verificação |
| --- | --- |
| Vínculos de tarefas | A criação e a edição validam os vínculos dentro da transação. Oito cenários com duas conexões PostgreSQL confirmaram a espera pelo bloqueio e a consistência final para as duas ordens de criação ou edição e transferência de categoria ou responsável. |
| Avisos | A edição combina alterações independentes. O teste confirmou que um conflito no mesmo campo ou a exclusão durante a edição preserva o rascunho. |
| Paginação | A lista de vencidas retorna à última página disponível e preserva a página dos comunicados. |
| Seeder | A conta local tem um seeder próprio. A nova chave opcional `demo_key` identifica tarefas de demonstração. A repetição preservou título, observação, conclusão, histórico e exclusão lógica. |
| Teclado | O Chrome confirmou o foco inicial, a navegação por Tab, o cancelamento da edição da etapa e o retorno ao botão de abertura por Escape. Verifiquei também o modal dentro de Sistema e em 390 px. |
| Indicadores | O período está junto aos gráficos temporais. O resumo e a tabela usam os filtros gerais da equipe. |
| Renderização | A tela carrega os responsáveis conforme o painel e o editor. Com 1 e 100 membros, o HTML de Avisos mediu 186.640 bytes em ambos os casos. A administração oferece busca por nome ou e-mail e páginas de 20 usuários. |
| Documentação | Atualizei as orientações sobre responsáveis, cargos administrativos, leitura pública, transações e carga de demonstração. |

O build, o Pint, o Larastan e as auditorias de dependências passaram. A suíte completa registrou **250 testes e 2.315 asserções**. A migration foi aplicada somente na cópia isolada.

## Estado anterior às correções

**Revisão avaliada** `932ba93` da branch `main`. A suíte oficial passou com 242 testes e 2.250 asserções. A prioridade é preservar os vínculos das tarefas com a equipe e evitar a perda de alterações em avisos.

## Escopo e método

Revisei o README, as diretrizes de arquitetura, a [reauditoria anterior](audit-follow-up.md), as rotas, policies, casos de uso, repositórios, migrations, componentes Livewire, views, JavaScript, CI e instruções de instalação e deploy. Executei a validação numa cópia do commit com Sail, PHP 8.2.37, Node.js 24.24.0, PostgreSQL 18 e Redis. A cópia usou chave própria, volumes exclusivos e nenhuma porta publicada no host.

Os ensaios usaram dados sintéticos e arquivos temporários fora do repositório. A infraestrutura de produção, os dados reais, o volume NFS e a restauração de backups ficaram fora do escopo.

## Achados por prioridade

| Prioridade | Achado | Evidência |
| --- | --- | --- |
| Alta | Categoria ou responsável de outra equipe após uma mudança simultânea | Dois ensaios com ordem de execução controlada |
| Alta | Uma edição de aviso pode apagar outra já salva | Dois administradores em componentes Livewire distintos |
| Média | Avisos exibe uma lista vazia com dez tarefas vencidas | Atualização da segunda página após conclusão |
| Média | O seeder sobrescreve alterações e deixa o histórico divergente | Nova execução em banco de desenvolvimento |
| Média | O teclado alcança ações atrás do modal de categorias | Chrome em 1280 × 820 |
| Média | Filtros de data têm alcances diferentes nos indicadores | Comparação entre gráfico, resumo e lista |
| Média | O HTML de Avisos cresce com a quantidade de membros | Medição com 1 e 100 membros |
| Baixa | A documentação de requisitos descreve regras anteriores | Comparação com o código e os testes atuais |

### 1. Integridade dos vínculos de tarefas

A criação verifica se a categoria e os responsáveis pertencem à equipe antes de abrir a transação de gravação. A mudança de equipe da categoria e a remoção de vínculos de usuários também consultam as tarefas antes de concluir a alteração.

Em dois ensaios, um ouvinte de consultas executou o caso de uso de mudança de equipe logo após a consulta de validação, antes de o fluxo original gravar a tarefa. Essa ordem reproduz a janela entre leitura e escrita de forma determinística, sem depender de duas requisições simultâneas.

- **Categoria.** A criação validou a categoria na equipe A. A categoria foi movida para B enquanto ainda estava sem tarefas. A gravação terminou com a tarefa em A e a categoria em B.
- **Responsável.** A criação validou um membro de A. O usuário foi transferido para B antes da gravação. A tarefa em A ficou atribuída a uma pessoa que já havia perdido o vínculo com A.

O fluxo de atualização também valida mudanças de categoria e responsáveis antes da transação. O bloqueio da tarefa protege a edição do próprio registro.

**Correção proposta.** Validar os vínculos na transação de escrita, com bloqueios coordenados entre criação, edição, transferência e exclusão. Revalidar dependências depois de obter os bloqueios em ordem consistente. Cobrir criação e edição com duas conexões PostgreSQL e verificar o estado final para ambas as ordens de execução.

Referências em [CreateTask](../app/Application/Tasks/CreateTask.php#L20), [UpdateTask](../app/Application/Tasks/UpdateTask.php#L30), [EloquentTaskRepository](../app/Infrastructure/Persistence/Eloquent/EloquentTaskRepository.php#L30), [SaveCategory](../app/Application/Categories/SaveCategory.php#L34), [DeleteCategory](../app/Application/Categories/DeleteCategory.php#L19) e [EloquentUserRepository](../app/Infrastructure/Persistence/Eloquent/EloquentUserRepository.php#L130).

### 2. Perda de alterações em avisos

Dois administradores abriram o mesmo aviso. O primeiro alterou o título e salvou. O segundo alterou apenas a mensagem e salvou. Ambos receberam “Aviso atualizado.” O título voltou ao valor original.

O formulário envia os dois campos e o repositório atualiza o registro pelo ID. O fluxo de categorias já oferece um padrão para preservar mudanças independentes e sinalizar conflitos.

**Correção proposta.** Comparar a versão aberta com a versão persistida dentro da transação. Preservar alterações independentes e manter o rascunho quando os dois administradores alterarem o mesmo campo. Cobrir os dois casos e a exclusão durante a edição.

Referências em [AnnouncementBoard](../app/Livewire/AnnouncementBoard.php#L51), [EloquentAnnouncementRepository](../app/Infrastructure/Persistence/Eloquent/EloquentAnnouncementRepository.php#L27) e [UpdateCategoryData](../app/Application/Categories/Data/UpdateCategoryData.php#L12).

### 3. Paginação de vencidas após atualização

Com 11 tarefas vencidas, abri a segunda página de Avisos e concluí a única tarefa dessa página. Após o evento de alteração de status, a tela exibiu “10 tarefas” e “Nenhuma tarefa em atraso.” O paginador continuou na página 2, com apenas uma página válida. A atualização periódica usa a mesma consulta.

**Correção proposta.** Quando a página atual exceder a última disponível, voltar à última página válida e consultar novamente. Preservar a página independente dos comunicados. Testar a passagem de 11 para 10 registros e de 1 para 0.

Referências em [AnnouncementBoard](../app/Livewire/AnnouncementBoard.php#L132), [ListOverdueTasks](../app/Application/Tasks/Queries/ListOverdueTasks.php#L15) e [mural de avisos](../resources/views/livewire/announcement-board.blade.php#L74).

### 4. Reexecução do seeder

O guia recomenda repetir o seeder para restaurar a conta local. No ensaio, concluí “Planejamento anual” pelo caso de uso de status, alterei a observação e repeti o seeder. A tarefa voltou a pendente e recebeu o texto de demonstração. O único evento de status no histórico continuou indicando conclusão.

O seeder procura tarefas pela equipe e pelo título. Uma tarefa criada manualmente com o mesmo título também pode corresponder a essa busca.

**Correção proposta.** Separar a restauração da conta da carga de demonstração. Identificar as tarefas de demonstração por uma chave estável e preservar registros já editados. Atualizar o guia e testar a repetição da carga após alterações.

Referências no [guia de instalação](setup.md#L36), [DatabaseSeeder](../database/seeders/DatabaseSeeder.php#L68) e [DatabaseSeederTest](../tests/Feature/Database/DatabaseSeederTest.php#L17).

### 5. Foco no editor de categorias

No Chrome, abri “Editar categoria Indicadores” com Enter. O foco ficou no botão de abertura. Tab levou o foco ao botão de exclusão da categoria, atrás do modal. Escape manteve o editor aberto. A adição, a reordenação e a persistência do checklist funcionaram.

No editor de avisos, o foco entrou no título e Escape devolveu o foco a “Novo aviso”. A publicação e a edição funcionaram em 390 × 844, com largura do documento de 390 px.

**Correção proposta.** Reutilizar o diálogo nativo de Avisos ou aplicar contenção de foco, foco inicial, fechamento por Escape e retorno ao botão de origem. Preservar o cancelamento da edição de uma etapa antes de fechar o formulário.

Referências no [editor de categorias](../resources/views/livewire/admin/category-manager.blade.php#L131) e no [editor de avisos](../resources/views/livewire/announcement-board.blade.php#L19).

### 6. Alcance das datas em Indicadores

Com uma tarefa iniciada em janeiro e outra em fevereiro, selecionei janeiro de 2025. O gráfico contou uma tarefa. O resumo e a tabela contaram duas, com a mensagem “2 registros encontrados com os filtros atuais.” A consulta aplica o intervalo de datas apenas à série temporal.

A descrição do panorama indica uma visão atual da equipe. A posição dos campos e a mensagem da tabela tornam ambíguo o alcance do filtro.

**Correção proposta.** Definir o alcance com o responsável pelo produto. Se as datas forem exclusivas dos gráficos, agrupá-las com os gráficos e indicar o escopo da tabela. Se forem globais, aplicar o intervalo à consulta base e definir como tratar tarefas sem data inicial.

Referências em [EloquentTaskRepository](../app/Infrastructure/Persistence/Eloquent/EloquentTaskRepository.php#L364), [série temporal](../app/Infrastructure/Persistence/Eloquent/EloquentTaskRepository.php#L521) e [tela de indicadores](../resources/views/livewire/team/task-manager.blade.php#L823).

### 7. Custo de renderização do painel

Em uma equipe sem tarefas, medi o tamanho do HTML de `TaskManager` após selecionar Avisos. Com um membro, o resultado foi 187.987 bytes. Com 100 membros, foi 385.890 bytes, um aumento de aproximadamente 105%. A medição considera HTML antes da compressão e inclui conteúdo oculto. O ensaio mede tamanho, sem estimar latência de produção.

O painel consulta todos os membros e renderiza opções de responsáveis em várias áreas. A administração também carrega todos os usuários com suas equipes de uma vez.

**Correção proposta.** Carregar seletores quando o painel ou formulário precisar deles. Avaliar busca paginada para equipes grandes e para a administração. Medir o HTML e a quantidade de consultas antes e depois.

Referências em [TaskManager](../app/Livewire/Team/TaskManager.php#L835), [seletores](../resources/views/livewire/team/task-manager.blade.php#L837) e [EloquentUserRepository](../app/Infrastructure/Persistence/Eloquent/EloquentUserRepository.php#L15).

### 8. Requisitos e operação

O documento de requisitos ainda descreve a atribuição de responsáveis como evolução futura. O README descreve a concessão de administração pelo operador do servidor, enquanto a interface também permite que administradores gerenciem cargos. O guia de segurança descreve o provisionamento inicial.

**Correção proposta.** Documentar a diferença entre a criação do primeiro administrador e a gestão posterior de cargos, os limites da leitura pública e os vínculos de responsáveis disponíveis.

Referências em [requisitos](tasks-requirements.md), [README](../README.md#L83), [UserManager](../app/Livewire/Admin/UserManager.php#L50) e [SystemAccessManager](../app/Livewire/Admin/SystemAccessManager.php#L34).

## Validação e cobertura

A suíte cobre autorização por equipe, acesso público, proteção do último administrador, histórico, checklists, migração reversível, isolamento de documentos, falhas de upload e limites de ZIP. Os oito testes de arquitetura verificam regras estruturais por inspeção de arquivos.

Comandos executados na cópia isolada com o prefixo `./vendor/bin/sail`.

| Comando | Resultado |
| --- | --- |
| `up -d`, `composer install --no-interaction --no-progress`, `npm ci` | Ambiente e dependências preparados |
| `npm run build` | Vite 7.3.8 compilou 76 módulos |
| `artisan test --compact` | 242 testes, 2.250 asserções |
| `artisan test tests/Unit/ArchitectureTest.php --compact` | 8 testes, 1.014 asserções, incluídos na suíte completa |
| `pint --test`, `composer analyze` | Pint aprovado e Larastan nível 5 sem erros em 155 arquivos |
| `composer audit --locked --no-interaction`, `composer audit --locked --no-dev`, `npm audit --audit-level=low` | Zero alertas reportados pelos registros consultados |
| `artisan route:list --except-vendor`, `artisan migrate --force`, `artisan db:seed`, `artisan users:admin test@example.com` | Rotas conferidas e base sintética preparada para o navegador |
| `artisan test tests/Feature/ReviewTest.php tests/Feature/IntegrityReviewTest.php tests/Feature/ListingReviewTest.php --compact` | 7 ensaios temporários, 28 asserções. Os ensaios registram o comportamento observado, inclusive os defeitos |
| `down` | Contêineres da auditoria encerrados |

Usei Playwright Core em diretório temporário e Chrome 159 com `./node ux.cjs`. O npm avisou que bloqueou o script de pós-instalação de `esbuild@0.28.2`. O build foi concluído com a configuração padrão.

### Ocorrências durante a execução

- A consulta de Playwright pelo Node do host retornou `node: command not found`. Usei o Node do Sail. A busca por `/tmp/*playwright*` e a consulta a `/mnt/data` retornaram `No such file or directory`. Usei um diretório temporário próprio e salvei o relatório em `docs`.
- A primeira execução de `ReviewTest.php` retornou `Failed asserting that the value at [overdueTasks] fulfills the expectations defined by the closure.` O ensaio assumia que o paginador desapareceria. O Laravel mantém o paginador quando a página atual é maior que 1. A nova verificação confirmou página 2 de 1.
- A primeira execução de `IntegrityReviewTest.php` retornou `Failed asserting that two variables reference the same object.` O status esperado era `Completed` e o observado foi `Pending`. A nova execução confirmou a reversão e a ausência de uma entrada correspondente no histórico.
- As duas primeiras execuções de `./node ux.cjs` retornaram `strict mode violation` porque os seletores de envio também encontraram o botão de um diálogo de confirmação oculto. A execução com seletores restritos ao formulário aberto passou.
