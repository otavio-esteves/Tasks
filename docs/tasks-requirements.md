# Requisitos do Tasks

O Tasks organiza demandas de qualquer organização por equipes e categorias, com prioridades, prazos, checklists e histórico. Cada instalação atende uma organização.

## Funcionalidades

- Administradores cadastram equipes (por exemplo, Operações, Atendimento e Financeiro) e categorias próprias de cada equipe.
- Usuários acessam as tarefas da equipe principal e das equipes adicionais às quais pertencem. Administradores acessam todas as equipes.
- Uma tarefa pode ter vários responsáveis da própria equipe. A remoção de um vínculo retira as atribuições dessa equipe e registra a mudança no histórico.
- Tarefas têm título, categoria, localização opcional, observação, prazo opcional e prioridade. A categoria pertence à mesma equipe da tarefa.
- Tarefas novas recebem um código único `TASK-000001`, baseado no ID. Códigos de registros existentes são preservados.
- Os estados são pendente, em andamento e concluída, com criação em pendente por padrão.
- Checklists detalham etapas e permitem marcar ou desmarcar sua conclusão.
- O histórico registra criação, alterações e transições de status com o usuário responsável.
- A listagem oferece busca, paginação, filtros e contadores por equipe.
- Tarefas, equipes e categorias usam exclusão lógica.
- O acesso padrão exige login sem verificação de e-mail. O administrador pode habilitar leitura pública de avisos, tarefas e indicadores da equipe principal da conta configurada. Alterações, relatórios, histórico, anexos e documentos exigem login.

## Tecnologia e integridade

- PHP 8.2 ou superior, Laravel 12, Livewire 3/Volt, Blade, Tailwind e Vite.
- Ambiente oficial com Laravel Sail, PostgreSQL e Redis.
- Policies controlam acesso; casos de uso validam coerência entre equipe, categoria e tarefa.
- Chaves estrangeiras preservam vínculos, e transações mantêm tarefa, checklist e histórico consistentes.
- A suíte cobre regras de negócio, isolamento por equipe e migração do esquema anterior.

## Estrutura de dados

- `teams`: equipes internas da organização.
- `users.team_id`: vínculo do usuário à equipe; vínculo nulo significa ausência de equipe, sem conceder privilégios.
- `users.is_admin`: privilégio administrativo explícito, falso por padrão.
- `team_user`: equipes adicionais do usuário.
- `task_user`: responsáveis pela tarefa.
- `categories.team_id`: categorias da equipe.
- `tasks`: tarefas vinculadas à equipe e à categoria.
- `task_checklists.task_id`: etapas da tarefa.
- `task_histories.task_id`: histórico da tarefa, com autoria e metadados.

## Evoluções futuras

A hospedagem de múltiplas organizações isoladas na mesma instalação exigiria funcionalidades próprias.
