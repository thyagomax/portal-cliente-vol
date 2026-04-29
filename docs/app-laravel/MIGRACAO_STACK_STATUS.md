# Status da Migracao para Laravel 11 + Inertia + Vue + Tailwind + ESLint

## Concluido nesta etapa
- Base Laravel 11 criada em `app-laravel`.
- Inertia instalado e configurado.
- Vue 3 configurado no Vite.
- Tailwind ativo no frontend Vue.
- ESLint ativo com scripts:
  - `npm run lint`
  - `npm run lint:fix`
- Rotas equivalentes as URLs legadas `.php` criadas em `routes/web.php`.
- Paginas Vue criadas para area cliente e atendente.
- Controllers sem banco de dados, lendo JSON de `../data/*.json`.

## Rotas migradas
- `/login`, `POST /login`, `POST /logout`
- `/painel-modern.php`
- `/minhas-faturas.php`
- `/abrir-chamado.php`
- `/chat-cliente.php`
- `/meus-dados.php`
- `/meu-historico.php`
- `/liberar-sinal.php`
- `/alterar-senha.php`
- `/alterar-senha-wifi.php`
- `/configuracoes.php`
- `/login-atendente.php` (GET/POST)
- `/chat-atendente.php`
- `/historico-atendimentos.php`

## Execucao
1. `cd /var/www/html/portal-cliente/app-laravel`
2. `php artisan serve --host=0.0.0.0 --port=8080`
3. Em outro terminal: `npm run dev`

## Observacao
- Banco de dados nao foi alterado (conforme solicitado).
- Nesta fase a camada de dados usa JSON existente; conexao de todas as acoes de escrita para endpoints finais sera feita na proxima etapa funcional.
