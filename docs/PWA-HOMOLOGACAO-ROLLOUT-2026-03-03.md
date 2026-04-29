# PWA + Push: Homologacao e Rollout

Data: 2026-03-03

## Objetivo
Executar validacao controlada de instalacao PWA e notificacoes push antes de liberar para 100% dos clientes.

## Pre-check tecnico
1. Confirmar SW ativo em `/portal-cliente/sw.js`.
2. Confirmar manifest em `/portal-cliente/manifest.json`.
3. Confirmar VAPID configurado no backend.
4. Confirmar tabela `push_subscriptions` criada.
5. Confirmar rotas:
   - `POST /portal-cliente/api/cliente/push-subscriptions`
   - `DELETE /portal-cliente/api/cliente/push-subscriptions`
   - `GET /portal-cliente/api/atendente/push-subscriptions`
   - `POST /portal-cliente/api/atendente/push-subscriptions/test`
6. Observacao de ambiente:
   - Extensoes PHP `gmp` ou `bcmath` sao recomendadas para performance criptografica do Web Push.
   - O sistema esta resiliente sem elas, mas com menor desempenho.

## Comandos rapidos de verificacao
1. Verificar migration aplicada:
```bash
cd /var/www/html/portal-cliente/app-laravel
php artisan tinker --execute="echo Illuminate\Support\Facades\Schema::hasTable('push_subscriptions') ? 'ok' : 'falha';"
```
2. Verificar rotas de push:
```bash
cd /var/www/html/portal-cliente/app-laravel
php artisan route:list | rg 'push-subscriptions'
```
3. Verificar build frontend:
```bash
cd /var/www/html/portal-cliente/app-laravel
npm run build
```

## Roteiro de homologacao funcional
1. Cliente (Android Chrome):
   - Logar no painel.
   - Clicar em `Ativar` no card de notificacoes push.
   - Aceitar permissao de notificacoes.
   - Validar retorno visual `Ativadas neste dispositivo`.
2. Atendente admin:
   - Usar endpoint de teste push para o CPF do cliente homologador.
   - Validar recebimento da notificacao no dispositivo.
   - Clicar na notificacao e validar abertura em `/portal-cliente/painel-modern.php`.
3. Campanha:
   - Disparar campanha pelo atendente.
   - Validar notificacao in-app + push no cliente.
4. Vencimentos:
   - Executar envio manual por CPF (fluxo de vencimentos).
   - Validar notificacao in-app + push no cliente.
5. Desativacao:
   - Cliente clica `Desativar`.
   - Validar que nova notificacao de teste nao chega.

## Plano de rollout
1. Lote 10% (piloto): 24h
   - Grupo pequeno de clientes internos/controlados.
   - Monitorar erros de subscription e envio.
2. Lote 50%: 24h
   - Expandir para base parcial.
   - Monitorar taxa de falha de push e expiracao de endpoint.
3. Lote 100%: 48h
   - Liberacao completa com observabilidade.

## Indicadores minimos
1. Taxa de sucesso de envio push >= 90% para subscriptions ativas.
2. Taxa de erro HTTP 404/410 tratada com desativacao automatica da subscription.
3. Sem regressao no fluxo atual de notificacoes internas.

## Rollback
1. Reverter aplicacao:
```bash
tar -xzf /var/backups/portal-cliente-20260303-144113/files-portal-cliente-20260303-144113.tar.gz -C /var/www/html
```
2. Reverter banco:
```bash
zcat /var/backups/portal-cliente-20260303-144113/db-bancovolfibra-20260303-144113.sql.gz | mysql -h 127.0.0.1 -P 3306 -u volfibra -p bancovolfibra
```
