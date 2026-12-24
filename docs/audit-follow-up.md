# Reauditoria do Tasks

Validação em 23 de dezembro de 2026, em uma cópia isolada via Sail com PHP 8.2, Node.js 24 e PostgreSQL 18. Os fluxos de aplicação foram verificados com a suíte completa e com dados sintéticos.

## Revisão dos achados anteriores

| Área | Correção e evidência |
| --- | --- |
| Dependências JavaScript | Vite 7.3.8 corrige o alerta crítico anterior. O Sail publica a porta do Vite na interface de loopback. A auditoria npm passou de cinco pacotes sinalizados para zero. [Alerta do Vite](https://github.com/advisories/GHSA-p4f5-76q4-ffq7) |
| Dependências PHP | As versões resolvidas incluem Laravel 12.78.0 e Livewire 3.8.15. O Composer deixou de reportar os 88 alertas anteriores. Tanto a auditoria completa quanto a de produção passaram. |
| Checklist | Cada edição identifica o item persistido e aplica a mudança sobre a versão atual da tarefa, dentro de uma transação. O teste em duas sessões Livewire preservou as duas conclusões e confirmou que salvar os dados da tarefa com um novo rascunho mantém as etapas concluídas. |
| Armazenamento e imagem | A imagem permite montar o disco privado em `TASKS_PRIVATE_STORAGE_PATH`. Em configuração de Cloud Run, o entrypoint exige um diretório gravável. Um contêiner gravou um arquivo pelo disco Laravel e outro leu o mesmo arquivo por meio do volume compartilhado. O arquivo privado sintético colocado no contexto de build ficou fora da imagem. [Volumes NFS no Cloud Run](https://docs.cloud.google.com/run/docs/configuring/services/nfs-volume-mounts) |
| Acesso público | A sessão de visitante consulta avisos e tarefas da equipe principal em modo de leitura. Relatórios, anexos e biblioteca exigem login. O teste verificou a restrição de equipes mesmo quando a conta compartilhada tem vínculos adicionais. |
| Exclusão da conta | A exclusão do próprio perfil preserva o último administrador. O teste confirmou que a conta e a sessão permanecem ativas quando a exclusão é recusada. |
| Datas de tarefa | A aplicação verifica a ordem das datas. O teste de edição rápida confirmou que um prazo anterior à data inicial é recusado e que o prazo anterior permanece gravado. |
| Envio de anexos | O lote usa uma transação e limpeza dos caminhos gravados. Uma falha simulada no segundo anexo deixou o banco e o disco sem registros parciais. |
| Exclusão de equipes | Pastas e documentos entram na verificação de dependências sob o mesmo bloqueio usado na criação de pastas e no envio de documentos. O teste confirmou que uma equipe com biblioteca ativa permanece disponível. |
| Desempenho | Meu Trabalho e as séries temporais são consultados conforme a aba ativa. O ZIP aceita até 100 documentos e 100 MiB de arquivos de origem por download. O teste de tamanho confirmou resposta HTTP 422 acima do limite. |

## Contador de Avisos

O badge da barra lateral soma comunicados publicados e tarefas vencidas que o usuário pode consultar. Ele fica oculto quando o total é zero, inclui um texto para leitores de tela e é recalculado ao abrir a barra lateral. A verificação em Chromium, incluindo uma tela de 390 px, confirmou que publicar um comunicado atualiza o número durante a navegação.

## Comandos e resultados

| Validação | Resultado |
| --- | --- |
| Sail `composer update --with-all-dependencies` e `composer install` | Lockfile atualizado e instalado. |
| Sail `npm audit fix --package-lock-only`, `npm ci` e `npm run build` | Lockfile atualizado, instalação e build aprovados. |
| Sail `composer audit --locked`, `composer audit --locked --no-dev` e `npm audit --audit-level=low` | Zero alertas reportados. |
| Sail `artisan test --compact` | 220 testes passaram com 2.013 assertions. |
| Sail `pint --test`, `composer analyze` e `git diff --check` | Passaram. |
| `docker build` e `docker run` | Imagem construída, inicialização e volume compartilhado validados, `GET /up` retornou HTTP 200. |
| Chromium via Playwright em Docker | Badge visível, incremento após publicação e retorno ao painel de tarefas verificados. |

A primeira rodada de testes encontrou `max(): Argument #1 ($value) must be of type array, int given` na série vazia dos indicadores. A visualização passou a tratar a lista vazia. Um teste de ordem dos títulos foi ajustado para abrir a aba de indicadores pela URL, usando HTML em vez do JSON de uma atualização Livewire. O Pint sinalizou formatação em `TaskManager.php` e `DeleteTeam.php`, corrigida antes da nova execução.

O primeiro build da imagem retornou `Please provide a valid cache path.` depois que os templates compilados locais foram excluídos do contexto. O Dockerfile agora cria o diretório antes de executar a descoberta de pacotes. O build seguinte passou.

A validação do deploy usou um volume Docker compartilhado. No Cloud Run, a ativação requer um compartilhamento NFS e a cópia dos arquivos de uma instalação existente. A configuração operacional está no [guia de deploy](deployment.md#arquivos-enviados).

## Arquivos alterados

- Projeto e deploy — `.dockerignore`, `.env.example`, `Dockerfile`, `README.md`, `compose.yaml`, `composer.lock`, `package-lock.json`, `config/filesystems.php`, `docker/entrypoint.sh`, `docs/deployment.md` e este relatório.
- Avisos — `app/Application/Announcements/Contracts/AnnouncementRepository.php`, `app/Application/Announcements/Queries/CountNotifications.php` e `app/Livewire/AnnouncementBoard.php`.
- Casos de uso de tarefas — `app/Application/Tasks/Contracts/TaskAttachmentRepository.php`, `app/Application/Tasks/Contracts/TaskRepository.php`, `app/Application/Tasks/CreateTask.php`, `app/Application/Tasks/Data/ChecklistChangeData.php`, `app/Application/Tasks/Data/CreateTaskAttachmentData.php`, `app/Application/Tasks/Queries/ListOverdueTasks.php`, `app/Application/Tasks/Queries/ListTasks.php`, `app/Application/Tasks/StoreTaskAttachment.php` (renomeado para `StoreTaskAttachments.php`), `app/Application/Tasks/UpdateTask.php` e `app/Application/Tasks/UpdateTaskChecklist.php`.
- Casos de uso de equipes e usuários — `app/Application/Teams/Contracts/TeamRepository.php`, `app/Application/Teams/DeleteTeam.php`, `app/Application/Users/Contracts/UserRepository.php` e `app/Application/Users/DeleteOwnAccount.php`.
- Domínio — `app/Domain/Documents/Exceptions/DocumentArchiveTooLarge.php`, `app/Domain/Tasks/Exceptions/InvalidTaskDateRange.php`, `app/Domain/Tasks/TaskDateRange.php` e `app/Domain/Teams/Exceptions/TeamHasActiveDependencies.php`.
- HTTP e policies — `app/Http/Controllers/GeneralTaskReportController.php`, `app/Http/Controllers/TaskAttachmentDownloadController.php`, `app/Http/Controllers/TeamDocumentArchiveController.php`, `app/Policies/TaskPolicy.php` e `app/Policies/TeamPolicy.php`.
- Infraestrutura — `app/Infrastructure/Filesystem/DocumentZipArchive.php` e os repositórios `EloquentAnnouncementRepository.php`, `EloquentDocumentLibraryRepository.php`, `EloquentTaskAttachmentRepository.php`, `EloquentTaskRepository.php`, `EloquentTeamRepository.php` e `EloquentUserRepository.php` em `app/Infrastructure/Persistence/Eloquent/`.
- Interface — `app/Livewire/Forms/TaskForm.php`, `app/Livewire/Team/TaskManager.php`, `resources/js/task-checklist.js`, `resources/views/livewire/admin/system-access-manager.blade.php`, `resources/views/livewire/profile/delete-user-form.blade.php` e `resources/views/livewire/team/task-manager.blade.php`.
- Testes — `tests/Feature/Admin/SystemAccessManagerTest.php`, `tests/Feature/Admin/TeamManagerTest.php`, `tests/Feature/Announcements/AnnouncementBoardTest.php`, `tests/Feature/Documents/DocumentLibraryTest.php`, `tests/Feature/Listings/TaskListingTest.php`, `tests/Feature/ProfileTest.php`, `tests/Feature/Tasks/MyWorkTest.php`, `tests/Feature/Tasks/TaskAttachmentTest.php` e `tests/Feature/Tasks/TaskLivewireTest.php`.
