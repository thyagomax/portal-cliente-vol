# Documentação Visual - Portal Cliente

## Objetivo
Preservar 100% da identidade visual na migração para **Laravel 11 + Inertia + Vue + Tailwind + ESLint**, evitando regressões de layout, tipografia, cores, espaçamento, ícones e comportamento responsivo.

## Stack visual atual
- Base principal (telas novas): **Tailwind CSS via CDN** (`https://cdn.tailwindcss.com`) + utilitários inline nas páginas PHP.
- Ícones: **Font Awesome 6.4.0** via CDN.
- Fonte principal: **Inter** via Google Fonts.
- CSS legado/local:
  - `assets/css/style.css` (616 linhas)
  - `assets/css/painel-modern.css` (843 linhas)
  - `assets/css/painel-pro.css` (670 linhas)
- CSS inline grande em páginas específicas (principalmente área atendente e histórico).

## Dependências visuais externas
- Tailwind CDN: usado em telas cliente e autenticação moderna.
- Font Awesome CDN: usado em praticamente todas as telas visuais.
- Google Fonts (Inter): usado em quase todas as telas modernas.

## Tokens visuais observados
### Tipografia
- Primária: `Inter, sans-serif` (telas modernas).
- Secundária/legado: `-apple-system`, `Segoe UI`, `Roboto` (chat atendente e histórico/legado).

### Cores predominantes
- Primária: `#3b82f6`
- Primária escura: `#1e40af`, `#2563eb`
- Fundo claro: `#f8fafc`, `#f5f7fa`
- Texto: `#1e293b`, `#64748b`
- Sucesso: `#10b981`
- Alerta: `#f59e0b`
- Erro: `#ef4444`, `#dc2626`
- Bordas: `#e2e8f0`

### Raio/sombra/efeitos
- Bordas arredondadas fortes (`rounded-xl`, `rounded-2xl`, `rounded-3xl`).
- Sombras suaves em cards/modais.
- Uso frequente de gradiente em cabeçalhos e cards destaque.
- Backdrop blur em elementos flutuantes (menu inferior, blocos “glass”).

## Inventário de CSS local (arquivos)

### 1) `assets/css/style.css`
Escopo: base global e telas clássicas.
- Reset, variáveis em `:root`, classes de container.
- Blocos: login, formulários, botões, alertas, cards, grids de informação, tabelas, empty states, utilitários.
- Responsividade com breakpoints principais em `768px` e `480px`.
- Animações: `slideUp`.

### 2) `assets/css/painel-modern.css`
Escopo: painel moderno (legado intermediário).
- Variáveis de tema moderno.
- Header simplificado com status em “pills”.
- Cards de fatura/ações rápidas/contrato.
- Menu inferior fixo mobile.
- Badges de status e estados vazios.
- Animações: `fadeInUp`, `wifiPulse`.
- Responsivo principal em `max-width: 768px`.

### 3) `assets/css/painel-pro.css`
Escopo: painel clássico profissional (`painel.php`).
- Header com gradiente e card de usuário.
- Estados de contrato (`ativo`, `bloqueado`, `cancelado`).
- Estados de conexão (`online`, `offline`, `unknown`).
- Tabela de faturas com ajustes de ações e responsividade.
- Animações: `pulse-active`, `pulse-online`, `fadeIn`.

## Inventário visual por página (produção)

### Área cliente (moderna)
- `index.php`
  - Tailwind + Font Awesome + Inter.
  - Login com efeito glass e splash de vídeo (`#splash-video-overlay`, botão pular).
- `painel-modern.php`
  - Tailwind + CSS inline para notificações.
  - Componentes: sino com badge/animar, modal de notificações, modal de detalhe, cards de resumo.
- `minhas-faturas.php`
  - Tailwind utilitário, cards de faturas, badges de vencimento, ações PDF/PIX, navegação inferior fixa.
- `abrir-chamado.php`
  - Tailwind utilitário, seleção visual de tipo de chamado por cards com estado selecionado (`peer-checked`).
- `chat-cliente.php`
  - Tailwind + CSS inline para conversa/chat e estados de mensagens.
- `meus-dados.php`
  - Tailwind + CSS inline (2 blocos `<style>`), cartões de dados cadastrais.
- `liberar-sinal.php`
  - Tailwind + CSS inline, feedback visual de liberação e status.
- `alterar-senha-wifi.php`
  - Tailwind + CSS inline simples, formulário e cards de orientação.
- `alterar-senha.php`
  - Tailwind + CSS inline, formulário em layout mobile-first.
- `logout.php`
  - Tailwind + CSS inline para tela de saída.

### Área atendente/admin
- `login-atendente.php`
  - Tailwind + Inter + Font Awesome, layout de autenticação moderno.
- `cadastro-atendente.php`
  - Tailwind + CSS inline para cadastro.
- `chat-atendente.php`
  - **Grande bloco de CSS inline próprio** (sem Tailwind como base).
  - UI principal: sidebar + área de chat, modais de campanha/gerenciamento, upload loading, atalhos rápidos, badges PPPoE.
  - Suporte a **tema light/dark** com `body.dark` e persistência em `localStorage` (`chat-theme`).
  - Responsivo mobile para alternância lista de chamados/chat.
- `historico-atendimentos.php`
  - CSS inline completo (layout em cards, filtros, busca, estatísticas, modal detalhado).
- `configuracoes.php`
  - Tailwind + CSS inline para tabs e painéis de configuração.

### Área histórico do cliente
- `meu-historico.php`
  - CSS inline completo (gradiente de fundo, cards históricos, badges por tipo, modal de detalhe com mensagens).

### Área legado
- `painel.php`
  - Usa `assets/css/style.css` + `assets/css/painel-pro.css` + Font Awesome.
  - É a principal referência do layout clássico anterior.

## Componentes visuais críticos para preservar na migração
- Header com status de contrato/conexão (incluindo cores por estado).
- Cards de faturas com status visual por vencimento e botões de ação.
- Navegação inferior fixa mobile (cliente).
- Chat atendente com:
  - estrutura 2 colunas (sidebar + chat),
  - modais de campanha,
  - atalhos coloridos por ação,
  - dark mode com persistência,
  - badges de status PPPoE.
- Sistema de notificações do painel moderno (sino + modal + modal de detalhe).
- Padrão visual de alertas (`success/warning/error`) em todas as telas.

## Assets gráficos
- Logos/ícones: `assets/img/*`
- Favicons e PWA:
  - `manifest.json`
  - `favicon/` e `favicon.ico`, `favicon.svg`
- Uploads usados por notificações/campanhas: `data/uploads/*`

## Checklist de paridade visual para Laravel + Inertia + Vue + Tailwind
- Reproduzir fonte **Inter** e escala tipográfica atual.
- Fixar paleta (azul principal `#3b82f6`, neutros e estados).
- Replicar raios de borda altos e sombras suaves.
- Garantir comportamento mobile-first com menu inferior fixo no cliente.
- Replicar animações essenciais: sino/notificação, entradas de cards, loaders.
- Manter ícones Font Awesome equivalentes (ou migrar para pacote Vue mantendo mesmos pictogramas).
- Preservar dark mode no chat atendente (light/dark + persistência).

## Observações de migração visual
- O projeto atual está híbrido (Tailwind utilitário + CSS local + CSS inline grande).
- Para evitar quebra visual, a migração deve ser feita por domínio de tela:
  1. Cliente moderno.
  2. Atendente/chat.
  3. Histórico.
  4. Legado (`painel.php`) apenas se ainda necessário.
- `chat-atendente.php` é a tela com maior risco de regressão visual.

## Páginas utilitárias e de teste com CSS próprio
Também possuem interface/estilo e podem servir de referência secundária:
- `demo.php` (usa `assets/css/style.css`)
- `demo.html` (CSS inline)
- `teste-conexao.php` (usa `assets/css/painel-modern.css` + inline)
- `teste.php`, `teste_app_correto.php`, `teste_endpoint_correto.php`, `teste_final.php`, `teste_sistema_completo.php`, `teste_token.php`, `teste_chat_bug6.html` (CSS inline)
- `debug_api.php`, `debug_completo.php`, `descobrir_endpoint.php`, `descobrir_endpoints_titulos.php`, `descobrir_endpoints_token.php`, `investigar_api.php`, `instalador.php`, `verificar_sgp.php` (CSS inline)
- `mapa-site.html` (Tailwind + CSS inline)
