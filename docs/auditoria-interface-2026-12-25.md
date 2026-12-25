# Auditoria de interface e desempenho do Tasks

25 de dezembro de 2026 · Revisão `43dd04e` · Chrome 159 · PostgreSQL 18

## Correções aplicadas

Os resultados abaixo comparam a revisão original com a implementação integrada na imagem Docker local. A busca usa a mediana de sete requisições por equipe, com cache desativado. O corpo transferido inclui a compressão gzip. As seções seguintes registram as observações e os ensaios da auditoria original.

| Equipe | HTML inicial decodificado | Elementos no DOM | JSON da busca decodificado | Corpo transferido |
| --- | ---: | ---: | ---: | ---: |
| 1 membro, 56 tarefas | 479.853 → 294.549 B | 2.891 → 1.313 | 339.384 → 181.724 B | 339.398 → 14.772 B |
| 100 membros, 56 tarefas | 529.959 → 294.703 B | 3.089 → 1.313 | 391.121 → 181.838 B | 391.135 → 14.764 B |
| 500 membros, 10 mil tarefas | 760.621 → 299.710 B | 3.943 → 1.322 | 698.301 → 223.509 B | 698.315 → 16.142 B |

- **Tarefas.** O servidor renderiza o painel ativo e monta o editor quando solicitado. Os calendários começam sem dias no DOM. O seletor de responsáveis consulta 20 membros por página e mantém os selecionados à vista. Marcar uma etapa com o histórico fechado reduziu o JSON de 419.263 para 2.988 bytes. O navegador confirmou a mudança de estado após a resposta.
- **Indicadores.** O gráfico diário usa uma série compartilhada, começa nos 24 períodos mais recentes e permite navegar pelos anteriores. Com a tabela fechada, a resposta caiu de 900.434 para 256.620 bytes de JSON e o DOM de 6.790 para 1.577 elementos. A abertura dos detalhes exibiu as 365 linhas.
- **Recursos.** O subconjunto local de ícones reduziu a transferência inicial dos recursos próprios de cerca de 520 kB para 163 kB. O Apache comprime as respostas JSON de `POST /livewire/update` e entrega os arquivos versionados em `build/assets` com cache imutável de um ano. A verificação dos cabeçalhos foi local.
- **Interface.** Enter na edição rápida grava uma vez. O diálogo recebe o foco no título e devolve o foco ao acionador. O editor explica o salvamento automático e a ação de Cancelar. Os filtros rápidos ocupam duas linhas no celular. A busca vazia oferece uma ação de recuperação. A paginação em português mantém a posição da seção. Os cartões destacam o título e o atraso, com contraste e foco visível nos dois temas.
- **Banco.** Na cópia com 10 mil tarefas, quatro índices GIN com `pg_trgm` reduziram a mediana de “campo 1” de 17,6 para 2,1 ms no resumo e de 18,3 para 2,1 ms na listagem. O termo amplo “manutenção” teve pouco ganho. A mediana de sete inserções em lotes de mil tarefas subiu de 77,4 para 108,3 ms. Mantive os índices existentes diante do custo de escrita de 40% e da distribuição sintética dos termos.

### Validação das correções

O Sail executou `composer install`, `npm ci`, `npm run build`, `artisan view:cache`, `artisan test --compact`, `pint --test` e `composer analyze`. A suíte passou com 252 testes e 2.342 asserções. O build da imagem e `apache2ctl -t` passaram. Os roteiros locais `check-ui.cjs`, `check-a11y.cjs` e `measure.cjs` verificaram os fluxos, dez telas nas regras selecionadas do axe-core e a transferência de dados.

Durante a implementação, o Vite retornou `Missing Phosphor icon regular/folder` por causa de um nome alternativo no catálogo. A compilação Blade retornou `preg_match(): Compilation failed: regular expression is too large at offset 0` em uma condição malformada. Corrigi o mapeamento e a diretiva. O Pint apontou a ordem dos imports e scripts temporários no diretório de teste. Ajustei os imports e movi os scripts para fora da cópia. O Playwright reportou `strict mode violation` em seletores ambíguos. A recriação do contêiner retornou `Conflict` durante a remoção automática. Ajustei os seletores e repeti a criação após a remoção. A primeira configuração de gzip perdeu o caminho original após a reescrita para `index.php`. O filtro final usa a requisição original, com `Content-Encoding: gzip` confirmado no navegador.

### Alinhamento e tamanho dos botões após a atualização

Medi os retângulos dos controles com `getBoundingClientRect()` no Chrome, usando a imagem publicada em um ambiente isolado. Conferi 14 telas e estados em 320 × 568, 390 × 844 e 1366 × 768. Os pares abaixo tinham o mesmo centro vertical. As dimensões estão em pixels CSS, com a largura antes da altura e valores arredondados.

| Tela | Medida | Interpretação |
| --- | --- | --- |
| Indicadores e Relatórios, 390 px | Menu lateral 32 × 32, Documentos 40 × 40 | O menu usa `h-8 w-8` em todas as larguras. Documentos usa 40 px no celular e 32 px a partir de 640 px. |
| Indicadores e Relatórios, 320 px | Menu lateral 26 × 32 e 27 × 32, respectivamente. Documentos 40 × 40 | O título comprime o menu lateral. Adotar o padrão de Tarefas com `h-10 w-10 sm:h-8 sm:w-8 shrink-0` nos dois cabeçalhos. |
| Editor de tarefa, 390 px | Arquivos, Detalhes e Histórico 36 × 40, Excluir 34 × 40, Fechar 40 × 40 | As áreas têm a mesma altura. Os ícones variam entre 18 e 24 px. Uniformizar os ícones e reservar uma linha separada para os responsáveis em telas estreitas. |
| Editor de tarefa, 320 px | Seletor de responsáveis 63 × 40. Cancelar 130 × 52, Salvar Alterações 128 × 52 | O seletor perde espaço para as ações do cabeçalho. O texto longo do rodapé quebra em duas linhas. A borda de Cancelar explica os 2 px extras. |
| Editor de tarefa, 1366 px | Seletor de responsáveis 36 px de altura, botões de ação 32 px | A diferença de 4 px deixa o seletor 2 px acima e abaixo dos botões. Uma altura compartilhada alinharia as bordas. |
| Avisos e Documentos, 390 px | Cancelar e Publicar aviso 132 × 36 e 184 × 36. Cancelar e Criar pasta 158 × 36 cada | Avisos divide o espaço em 1 e 1,4 fração. Documentos usa duas colunas iguais. Conferir o texto “Salvar alterações” em 320 px antes de adotar a mesma divisão. |
| Tarefas e Usuários, 1366 px | Botões internos 24 px de altura dentro de grupos de 32 px | A moldura dos seletores de visualização e de cargo já coincide com a altura dos botões vizinhos. |

O ajuste mais direto fica nos cabeçalhos de Indicadores e Relatórios. No editor, o botão de remover uma etapa do checklist mede 18 × 24 px no computador. Aumentar a área clicável ajuda a atingir a ação sem ampliar o ícone. As medidas registram o estado da interface após a revisão dos cantos.

## Diagnóstico original

**A interface tem uma hierarquia visual coerente. O maior ganho medido está em reduzir o trabalho realizado a cada interação.** Na equipe de 100 membros, uma busca transferiu 391.135 bytes. Um ensaio com renderização condicional reduziu a resposta em 42% e a quantidade de elementos da página em 51%. Em outro ensaio, a compressão reduziu a transferência em 91%. O problema funcional mais imediato aparece ao pressionar Enter na edição rápida.

## Ordem recomendada

| Prioridade | Intervenção | Como validar |
| --- | --- | --- |
| Alta | Corrigir a edição pelo teclado e o foco do editor | Enter salva uma vez, o editor completo só abre quando solicitado e o foco retorna à origem |
| Alta | Renderizar gráficos, relatórios e formulário de tarefa sob demanda | Na abertura de Tarefas, nenhum dia de calendário no DOM. A busca em uma equipe de 100 membros fica abaixo de 250 kB de JSON |
| Alta | Comunicar quais alterações são automáticas | O usuário consegue prever o efeito de Cancelar sobre status, checklist e campos do formulário |
| Alta | Substituir listas extensas de responsáveis por busca paginada | Selecionar qualquer membro de uma equipe de 500 pessoas sem percorrer 500 opções |
| Média | Avaliar compressão e cache de recursos estáticos no ambiente de entrega | Conferir cabeçalhos e bytes transferidos no endereço público, com a mesma sequência de buscas |
| Média | Melhorar contraste, controles móveis e paginação | Verificar temas claro e escuro, navegação por teclado e telas de 320 e 390 px |
| Média | Reduzir o volume da série diária e dos ícones | Medir a resposta do gráfico diário e os recursos carregados na primeira visita |

## 1. Desempenho medido

### O que acontece em uma busca

O painel já evita consultar séries temporais fora de Indicadores. Ainda assim, `x-show` mantém na página os elementos dos painéis ocultos. A resposta do Livewire inclui novamente o HTML do componente, até quando o usuário só altera o texto da busca.

Na abertura de Tarefas com 100 membros havia **3.089 elementos**, incluindo 210 botões de dias de calendário. A tela principal tinha cinco calendários fechados. Na equipe de demonstração, o painel de indicadores oculto sozinho continha 942 descendentes. A aplicação também monta a grade e a lista para cada tarefa.

Na edição de uma tarefa com três etapas, marcar um item gerou uma resposta de **419.263 bytes**. A atualização imediata do checklist no navegador funciona bem. O custo está na reconstrução do restante da tela.

Referências em [TaskManager](../app/Livewire/Team/TaskManager.php#L845), [painéis e editor](../resources/views/livewire/team/task-manager.blade.php#L785), [calendário](../resources/views/components/task-date-field.blade.php#L69) e [fila do checklist](../resources/js/task-checklist.js).

### Comparação entre três configurações

Usei a imagem de produção do projeto em uma rede Docker local. Na segunda configuração, condicionei a renderização de Indicadores, Relatórios e do editor de tarefas em uma cópia temporária da view. Na terceira, mantive o HTML original e habilitei a compressão de JSON em um contêiner separado. Os dois ensaios são independentes.

| Equipe | HTML inicial sem compressão | Elementos no DOM | JSON da busca | Corpo da resposta com gzip |
| --- | ---: | ---: | ---: | ---: |
| 1 membro, 56 tarefas | 479.853 → 294.299 B | 2.891 → 1.316 | 339.384 → 175.497 B | 339.398 → 31.121 B |
| 100 membros, 56 tarefas | 529.959 → 344.354 B | 3.089 → 1.514 | 391.121 → 227.195 B | 391.135 → 33.771 B |
| 500 membros, 10 mil tarefas | 760.621 → 555.866 B | 3.943 → 2.332 | 698.301 → 484.196 B | 698.315 → 45.984 B |

As três primeiras colunas mostram a versão atual e a renderização condicional. A última compara o corpo transferido pelo Apache original com o Apache configurado para comprimir JSON. O tamanho do JSON é o do conteúdo decodificado. O tamanho transferido vem da medição de rede do Playwright.

**Como interpretar.** Com 100 membros, o HTML inicial caiu 35%, o DOM caiu 51% e o JSON da busca caiu 42%. A compressão economizou 91% dos bytes transferidos, mantendo o mesmo trabalho de renderização. Na rede local, o tempo mediano até receber a resposta da busca variou de 135 para 126 ms com renderização condicional e para 136 ms com gzip. A medição começa no envio da requisição, depois dos 300 ms de espera configurados no campo. Os ganhos de volume são mais claros que os de latência neste cenário.

**Primeira implementação proposta.** Manter a estrutura de navegação e os estados necessários, renderizar os painéis pesados pelo estado ativo do servidor e montar o editor quando houver criação ou edição. Separar o checklist em um componente menor se a resposta ainda for grande. Validar abertura por link de Avisos, Meu Trabalho, botão Voltar, atualização de status, rascunhos e calendário. O ensaio mediu buscas e carregamento inicial. A integração completa ainda requer testes de navegação.

O [teste de renderização](../tests/Feature/Tasks/TaskLivewireTest.php#L105) busca elementos de várias telas na página inicial. Para evoluir a interface, validar cada controle na aba correspondente, preservando a cobertura de todas as funcionalidades.

### Responsáveis e escalabilidade

Comparei equipes com 56 tarefas e 1 ou 100 membros. A diferença foi de aproximadamente 50 kB no HTML inicial e 52 kB no JSON mediano da busca. Com 500 membros, o seletor exibiu 501 opções, incluindo “Todos”. Na tela de 390 px, apareciam cinco nomes de cada vez, sem campo de pesquisa.

Carregar uma página de nomes ao abrir o seletor, pesquisar por nome e manter os selecionados visíveis. Reutilizar a solução nos filtros, no editor e em Relatórios. Buscar os nomes presentes no histórico pelos IDs necessários. A listagem administrativa já tem busca e paginação.

[Seletor com 500 membros](ui-reference/auditoria-2026-12-25/500-members.png) · [Repositório de usuários](../app/Infrastructure/Persistence/Eloquent/EloquentUserRepository.php#L18) · [Seletor compartilhado](../resources/views/components/system-select.blade.php#L26)

### Banco de dados

Na equipe de 10 mil tarefas, a busca “campo 1” encontrou 1.112 resultados. Em sete execuções de `EXPLAIN ANALYZE`, a consulta de resumo levou 17,6 ms e a listagem 18,3 ms, em mediana. Ambas examinaram a tabela inteira. Sem termo, os tempos foram 3,8 e 2,7 ms. O contador de vencidas do administrador levou 1,9 ms na mesma base.

A busca usa `LOWER(...) LIKE '%termo%'` em código, título, localização e observação. O resumo e a lista precisam aplicar o mesmo predicado. Para equipes grandes, medir uma alternativa com índices de trigramas em uma cópia representativa, incluindo o custo de escrita. Priorizar a redução de HTML antes de alterar índices. A listagem já limita os resultados a 15 tarefas, carrega relacionamentos antecipadamente e reutiliza o total do resumo na paginação comum.

[Busca de tarefas](../app/Models/Task.php#L122) · [Consulta de listagem](../app/Infrastructure/Persistence/Eloquent/EloquentTaskRepository.php#L365) · [Contador](../app/Application/Announcements/Queries/CountNotifications.php#L16)

### Recursos da primeira visita

Com cache desativado, a tela de Tarefas transferiu cerca de 520 kB em recursos da própria aplicação. Duas fontes de ícones representaram 311.800 bytes, cerca de 60% desse total. No login, a fonte regular de 147.380 bytes serviu aos três ícones do seletor de tema. A folha de estilos dos ícones tinha 390.245 bytes antes da compressão. A medição exclui as fontes externas do Bunny.

O primeiro passo é substituir os ícones de uso limitado por um subconjunto local. Medir a cobertura dos ícones dinâmicos de equipes e categorias antes de remover famílias. O gráfico de linhas já carrega Chart.js sob demanda. Vale manter esse comportamento.

O Apache local entregou os arquivos versionados do Vite com `ETag` e sem `Cache-Control` explícito. O JavaScript do Livewire já recebeu validade de um ano. Conferir o cache na borda do ambiente real e aplicar uma política longa aos arquivos com hash, preservando a política de páginas e respostas dinâmicas. O teste de gzip foi restrito ao laboratório. Antes de mudar a configuração, verificar a compressão de JSON no proxy e o tratamento de respostas autenticadas.

[Importações](../resources/js/app.js) · [Layout](../resources/views/layouts/app.blade.php#L13) · [Apache](../docker/apache/tasks.conf) · [Gráfico](../resources/js/task-progress-chart.js)

### Indicadores diários

Ao trocar de Mensal para Diário no ano inteiro, o painel chegou a **6.790 elementos** e devolveu **900.434 bytes** de JSON. A mesma série alimenta o gráfico de linhas, a tabela de detalhes e as colunas. A tabela já existe mesmo fechada. As colunas começaram em janeiro, enquanto a atividade da amostra estava em dezembro.

Montar a tabela ao abrir “Ver dados do gráfico” e apresentar inicialmente uma janela de colunas com navegação por período. Manter o acesso a todos os dados e incluir um atalho para o período mais recente. Verificar se a ordenação e os valores continuam idênticos à série completa.

[Captura do agrupamento diário](ui-reference/auditoria-2026-12-25/daily.png) · [Tabela de detalhes](../resources/views/livewire/team/task-progress-chart.blade.php#L28) · [Colunas](../resources/views/livewire/team/task-manager.blade.php#L1014)

## 2. Experiência de uso

### Enter abre o editor completo durante uma edição rápida

Na visualização em lista, dei dois cliques no título, acrescentei texto e pressionei Enter. A primeira requisição enviou `saveInlineEdit` e `edit` juntas. A segunda enviou `saveInlineEdit` novamente. O título foi alterado e o modal apareceu. A linha também captura Enter e o campo salva ao perder o foco.

Restringir o atalho de abertura ao próprio acionador e impedir a propagação das teclas dos controles internos. Garantir que Enter e perda de foco produzam uma única gravação. Repetir o teste com localização, data e botões de prioridade e status. Verificar que o histórico registra uma única alteração.

[Lista de tarefas](ui-reference/auditoria-2026-12-25/list.png) · [Eventos da linha e dos campos](../resources/views/livewire/team/task-manager.blade.php#L1386)

### Foco e navegação por teclado

A barra de espaço deixou a tarefa selecionada sem abrir o editor. Enter abriu o formulário, mas o foco continuou na linha da lista. Tab avançou até o botão de prioridade atrás da sobreposição. A análise com axe-core sinalizou o papel de botão nos 15 elementos `article` e controles interativos aninhados nas 15 linhas da lista. O layout e o painel também usam elementos `main` aninhados.

Usar um botão real para abrir a tarefa, com os controles de status e prioridade como elementos independentes. Aplicar ao editor o padrão de diálogo nativo já usado em Categorias. Definir título acessível, foco inicial, contenção de foco e retorno ao acionador. Manter uma única região principal. Associar os rótulos do formulário aos campos de título, localização e observação. Validar também Escape durante a edição e a seleção de datas.

[Editor](ui-reference/auditoria-2026-12-25/editor.png) · [Modal de tarefa](../resources/views/livewire/team/task-manager.blade.php#L1535) · [Modal de categoria](../resources/views/livewire/admin/category-manager.blade.php#L131) · [Layout](../resources/views/layouts/app.blade.php#L35)

### Cancelar tem efeitos diferentes conforme o campo

No celular, alterei o status para “Em andamento”. O aviso “Status atualizado!” apareceu. Toquei em “Cancelar” e a tarefa continuou em andamento. O checklist também grava imediatamente. Ao fechar, até o texto pendente no campo de nova etapa pode ser adicionado a uma tarefa existente. O título e a localização dependem de “Salvar Alterações”.

Exibir “Salvo automaticamente” perto do status e do checklist. Identificar o que será descartado ao sair e avisar quando houver um rascunho. A ação de fechar precisa esclarecer o destino da etapa ainda em digitação. Ao criar uma tarefa, explicar no próprio botão que arquivos e histórico ficam disponíveis após o primeiro salvamento.

[Status no celular](ui-reference/auditoria-2026-12-25/status.png) · [Fechamento e status](../app/Livewire/Team/TaskManager.php#L304) · [Checklist](../app/Livewire/Team/TaskManager.php#L945)

### Controles no celular

Em 390 px, a faixa de filtros rápidos tinha 364 px disponíveis para 588 px de conteúdo. Vencidas aparecia parcialmente e Em And. e Concluídas ficavam fora da tela. Em 320 px, a faixa mostrava somente Total, Pendentes e Urgentes. O controle de grade permanecia visível mesmo com a visualização em lista indisponível.

Aproveitar o espaço do controle de grade para uma ação útil no celular. Dar uma pista visual de que a faixa desliza ou reorganizar os filtros em duas linhas. Com o filtro ativo, manter a seleção visível. Aumentar os alvos dos controles principais, hoje com 26 a 32 px de altura. O botão de nova tarefa já tem nome acessível.

[Celular em tema claro](ui-reference/auditoria-2026-12-25/mobile.png) · [Tema escuro](ui-reference/auditoria-2026-12-25/dark.png) · [Controles](../resources/views/livewire/team/task-manager.blade.php#L1141)

### Busca e paginação

Uma busca sem resultado exibiu apenas “Nenhuma tarefa encontrada”. Ao clicar em “Limpar” nos filtros, o texto da busca permaneceu. Incluir uma ação de limpar a busca junto ao campo e uma ação de mostrar todas as tarefas no estado vazio. Em Indicadores, a versão móvel mostrou “Previous” e “Next”. O projeto tem uma view de paginação própria, mas o Livewire utilizou o template padrão nessa tela.

Adicionar traduções de paginação em português e conferir se o mesmo padrão visual aparece nas listas de tarefas, avisos, documentos e administração. Ao trocar de página em Indicadores, manter o contexto da seção em que a ação ocorreu.

[Paginação no celular](ui-reference/auditoria-2026-12-25/indicator-period.png) · [Limpeza de filtros](../app/Livewire/Team/TaskManager.php#L797) · [Paginação do projeto](../resources/views/vendor/pagination/tasks.blade.php)

## 3. Avaliação visual

A grade oferece boa leitura dos títulos, alinhamento estável e identificação textual dos estados. A lista aproveita bem a largura para comparar local, categoria e prazo. O editor em duas colunas facilita a conferência das etapas. A interface mantém a mesma linguagem visual nos temas claro e escuro. O comportamento de movimento reduzido já está previsto no CSS.

O código da tarefa usa o mesmo tamanho do título e aparece primeiro. O nome do responsável e os estados usam 10 px. A data de uma tarefa vencida tem a mesma aparência de um prazo futuro. Vale destacar o título, reduzir o peso do código e elevar os metadados importantes para 12 px. Incluir “Vencida” junto à data, preservando o status da execução. Manter as cores existentes como apoio aos rótulos.

O axe-core mediu contraste de **4,22:1** nos filtros rápidos claros e **1,97:1** no texto “Excluir tarefa” no tema escuro. Ajustar os tokens de texto secundário e de ações destrutivas. Conferir os estados normal, ativo e foco com a meta de 4,5:1 para texto pequeno. A borda de foco dos campos é transparente e o fundo muda discretamente. Um contorno visível com `:focus-visible` ajuda a localizar o campo ativo.

Os cartões usam raio de 13 px e os controles de tamanho médio usam cerca de 8 px. Para alinhar ao padrão administrativo do projeto, testar 4 a 6 px nos controles e reduzir a diferença de raio entre cartões e formulários. Essa mudança tem prioridade baixa.

[Grade no computador](ui-reference/auditoria-2026-12-25/grid.png) · [Tokens e foco](../resources/css/app.css#L24) · [Cartões](../resources/views/livewire/team/task-manager.blade.php#L1394)

## 4. Método e limites

- Ambiente isolado com Sail, dados sintéticos e imagem construída do commit `43dd04e`. A base continha 10.175 tarefas distribuídas entre equipes. A conta usada era administradora.
- Chrome 159 com Playwright, telas de 1366 × 768, 390 × 844 e 320 × 568. Verifiquei grade, lista, edição, checklist, histórico, filtros, Avisos, Documentos, Indicadores e login. O teste móvel incluiu emulação de toque. A verificação automática usou regras selecionadas do axe-core 4.14.1.
- Para cada variante, medi sete buscas por equipe, com cache desativado e a sequência “campo”, “campo 1”, “campo 12”, “campo 1”, “campo”, “campo 1”, “campo 12”. A tabela apresenta medianas. A medição de HTML inicial foi feita antes da busca. A comparação de latência é exploratória e depende da máquina, da rede e da carga.
- O ambiente real, o tráfego de usuários e a infraestrutura de entrega externa ficaram fora do escopo. Os ensaios de renderização e compressão foram feitos em cópias temporárias. A auditoria produziu este relatório e as capturas, sem alterar a aplicação.

### Execução

Usei `./vendor/bin/sail up -d`, `artisan migrate --force`, `artisan route:list --except-vendor`, `npm run build`, `docker build -t tasks-ui-audit:43dd04e .`, `docker run`, `curl`, `apache2ctl -t`, `EXPLAIN ANALYZE` e os scripts temporários `ui-data.php`, `sql-review.php`, `bench.cjs`, `compare.cjs`, `accessibility.cjs` e `flows.cjs`. A suíte de 250 testes pertence à validação anterior do commit. Nesta auditoria executei o build e os ensaios de interface e desempenho.

Durante a preparação, o PostgreSQL retornou `SQLSTATE[42P18]` para um parâmetro sem tipo. Corrigi a conversão no gerador de dados. A consulta inicial à porta 80 retornou `Failed to connect` e o caminho `livewire/livewire.js` respondeu 404. A medição usou a porta 8080 e o recurso versionado que o HTML carregou. O primeiro ensaio de renderização retornou `syntax error, unexpected identifier "x"` na view temporária. Corrigi a diretiva Blade e repeti a comparação. Os primeiros roteiros de navegação encontraram `strict mode violation` e `Timeout 5500ms exceeded`. Ajustei a seleção do item de checklist e o fechamento dos filtros. As medições finais usaram respostas HTTP 200.
