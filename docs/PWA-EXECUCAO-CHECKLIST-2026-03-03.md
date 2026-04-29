# PWA + Web Push: Checklist Operacional

Data base: 2026-03-03  
Status geral: Em execucao

## Premissas
- Backup concluido antes de qualquer alteracao em `/var/backups/portal-cliente-20260303-144113`.
- Ambiente de producao com HTTPS ativo.
- Projeto sem repositiorio Git local detectado em `/var/www/html/portal-cliente`.

## Ordem de execucao (sem bagunca)

1. Bloco 00: Baseline e governanca
- Objetivo: congelar escopo e sequencia tecnica.
- Acoes:
  - Registrar inventario atual de PWA/push.
  - Definir unico manifesto oficial e convenio de caminhos.
  - Definir politica de rollout e rollback.
- Dono sugerido: Tech lead + backend.
- Criterio de saida:
  - Documento de execucao publicado.
  - Checklist com criterios de aceite por bloco.
- Status: Concluido

2. Bloco 01: Padronizacao de manifesto e caminhos
- Objetivo: eliminar ambiguidade de PWA no deploy.
- Acoes:
  - Padronizar `manifest.json` para rotas reais do portal.
  - Alinhar `site.webmanifest` para nao conter dados genericos.
  - Manter conteudo sincronizado entre caminhos publicados.
- Dono sugerido: Frontend.
- Criterio de saida:
  - Manifestos consistentes com `/portal-cliente/*`.
  - Sem referencia a `MyWebSite` ou caminhos inexistentes.
- Status: Concluido

3. Bloco 02: Service Worker v1 (cache seguro)
- Objetivo: habilitar instalacao/offline sem risco de dados sensiveis.
- Acoes:
  - Criar `sw.js` com cache de shell e estaticos criticos.
  - Definir fallback controlado para navegacao offline.
  - Versionar cache para update sem lixo.
- Dono sugerido: Frontend.
- Criterio de saida:
  - SW ativo no DevTools.
  - Navegacao minima offline funcionando.
- Status: Concluido

4. Bloco 03: Registro do SW no app
- Objetivo: ativar SW no bootstrap do cliente.
- Acoes:
  - Registrar SW em `resources/js/app.js`.
  - Tratar estados `installing/waiting/active` com log.
- Dono sugerido: Frontend.
- Criterio de saida:
  - Registro confiavel em navegadores suportados.
- Status: Concluido

5. Bloco 04: Infra backend de Web Push
- Objetivo: persistir subscriptions com seguranca.
- Acoes:
  - Adicionar dependencia Web Push com VAPID.
  - Criar tabela `push_subscriptions`.
  - Criar endpoints subscribe/unsubscribe/list-test.
- Dono sugerido: Backend.
- Criterio de saida:
  - Subscription vinculada ao cliente autenticado.
- Status: Concluido

6. Bloco 05: Opt-in do cliente
- Objetivo: fluxo de permissao e inscricao no frontend.
- Acoes:
  - Botao "Ativar notificacoes" no painel do cliente.
  - Fluxo: permission -> subscribe -> persistencia backend.
- Dono sugerido: Frontend.
- Criterio de saida:
  - Usuario ativa/desativa sem erro.
- Status: Concluido

7. Bloco 06: Disparo push acoplado ao sistema atual
- Objetivo: reaproveitar notificacoes internas como gatilho.
- Acoes:
  - Integrar envio push aos eventos de campanha/vencimento.
  - Implementar limpeza automatica de subscriptions invalidas.
- Dono sugerido: Backend.
- Criterio de saida:
  - Notificacao interna relevante dispara push para assinantes.
- Status: Concluido

8. Bloco 07: Homologacao + rollout gradual
- Objetivo: publicar com risco controlado.
- Acoes:
  - Testar Android Chrome, Desktop Chrome/Edge.
  - Rollout por lote: 10% -> 50% -> 100%.
  - Monitorar erros de envio e permissoes negadas.
- Dono sugerido: QA + Tech lead.
- Criterio de saida:
  - Estabilidade por 48h e sem regressao critica.
- Status: Em execucao

## Checklist de rollback
1. Restaurar arquivos:
```bash
tar -xzf /var/backups/portal-cliente-20260303-144113/files-portal-cliente-20260303-144113.tar.gz -C /var/www/html
```
2. Restaurar banco:
```bash
zcat /var/backups/portal-cliente-20260303-144113/db-bancovolfibra-20260303-144113.sql.gz | mysql -h 127.0.0.1 -P 3306 -u volfibra -p bancovolfibra
```

## Diario de execucao
- 2026-03-03: Bloco 00 concluido.
- 2026-03-03: Bloco 01 concluido (manifestos e caminhos padronizados).
- 2026-03-03: Bloco 02 concluido (Service Worker v1 + fallback offline).
- 2026-03-03: Bloco 03 concluido (registro de SW no bootstrap do app).
- 2026-03-03: Bloco 04 concluido (dependencia Web Push, migration, endpoints e VAPID configurado).
- 2026-03-03: Bloco 05 concluido (opt-in frontend com ativar/desativar push no painel).
- 2026-03-03: Bloco 06 concluido (push integrado nos fluxos de campanhas e vencimentos).
- 2026-03-03: Bloco 07 iniciado (roteiro de homologacao e rollout documentado).
- 2026-03-03: Pre-check tecnico do Bloco 07 validado (tabela, rotas, VAPID e smoke test backend).
