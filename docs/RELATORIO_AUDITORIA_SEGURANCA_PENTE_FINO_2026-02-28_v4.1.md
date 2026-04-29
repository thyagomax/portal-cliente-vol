# Relatorio de Auditoria de Seguranca - Pente Fino (v4.1)
Data: 2026-02-28
Escopo: `/var/www/html/portal-cliente` e `/var/www/html/portal-cliente/app-laravel`

## Resumo Executivo
- Achados tecnicos pendentes no codigo: **8**
- Riscos aceitos (negocio/terceiro): **1**
- Achados mitigados desde v4: **2**

### Contagem (somente pendente tecnico)
- Critica: **0**
- Alta: **2**
- Media: **4**
- Baixa: **2**

## Mudancas em relacao ao v4
### Mitigados nesta rodada
1. Dependencia de segredo cruzado com `/barber6` no Wasender: **corrigido**.
2. Link externo com `target="_blank"` sem `rel`: **corrigido** em Dashboard/Faturas.

### Reclassificados como risco aceito
1. Uso de senha padrao/fluxo de senha controlado pelo SGP (fornecedor): **Risco Aceito (Externo)**.

---

## Pendente Tecnico (depende do nosso codigo)

### 1) [AUTORIZACAO E DADOS SENSIVEIS] - Senha MikroTik em texto puro (at-rest)
Localizacao:
- [PortalApiController.php](/var/www/html/portal-cliente/app-laravel/app/Http/Controllers/PortalApiController.php):1570,1584,1603,1620
- [JsonDataStore.php](/var/www/html/portal-cliente/app-laravel/app/Services/JsonDataStore.php):399-406
Severidade: **Alta**
Status: **Pendente**
Acao recomendada: criptografar `senha` com `Crypt::encryptString` no write e `decryptString` no uso SSH.

### 2) [CONFIGURACOES E INFRA] - Segredos ativos em `.env` (risco residual)
Localizacao:
- [app-laravel/.env](/var/www/html/portal-cliente/app-laravel/.env):27,77,83,85
Severidade: **Alta**
Status: **Pendente (residual controlado)**
Acao recomendada: manter rotacao + migrar para secret manager quando viavel.

### 3) [AUTENTICACAO E SESSAO] - Senha da central em sessao + `SESSION_ENCRYPT=false`
Localizacao:
- [PortalController.php](/var/www/html/portal-cliente/app-laravel/app/Http/Controllers/PortalController.php):251
- [PortalApiController.php](/var/www/html/portal-cliente/app-laravel/app/Http/Controllers/PortalApiController.php):1800,1874
- [session.php](/var/www/html/portal-cliente/app-laravel/config/session.php):50
Severidade: **Media**
Status: **Pendente**
Acao recomendada: remover persistencia de senha da sessao e ativar `SESSION_ENCRYPT=true`.

### 4) [REQUESTS E HEADERS] - CSP em enforcement
Localizacao:
- [SecurityHeaders.php](/var/www/html/portal-cliente/app-laravel/app/Http/Middleware/SecurityHeaders.php):16-25
Severidade: **Media**
Status: **Parcialmente mitigado**
Acao recomendada: manter `Report-Only` por periodo curto e evoluir para `Content-Security-Policy` enforced.

### 5) [API E ENDPOINTS] - Rate limit em APIs
Localizacao:
- [AppServiceProvider.php](/var/www/html/portal-cliente/app-laravel/app/Providers/AppServiceProvider.php):26-66
- [web.php](/var/www/html/portal-cliente/app-laravel/routes/web.php):63-104
Severidade: **Media**
Status: **Parcialmente mitigado**
Acao recomendada: adicionar limiters especificos para leitura/polling e ajustar thresholds por telemetria.

### 6) [AUTORIZACAO] - Campanhas e exclusao de historico permitidas a qualquer atendente
Localizacao:
- [PortalApiController.php](/var/www/html/portal-cliente/app-laravel/app/Http/Controllers/PortalApiController.php):914-916, 975-979, 1025-1027, 1056-1058, 1072-1074
Severidade: **Media**
Status: **Pendente**
Acao recomendada: trocar `requireAtendente` por `requireAtendenteAdmin` nesses endpoints.

### 7) [ARQUIVOS E UPLOADS] - Falta de validacao por assinatura magica/AV
Localizacao:
- [PortalApiController.php](/var/www/html/portal-cliente/app-laravel/app/Http/Controllers/PortalApiController.php):319-347
Severidade: **Media**
Status: **Pendente**
Acao recomendada: validar magic bytes e incluir varredura AV em anexo.

### 8) [BUSINESS LOGIC / INTEGRIDADE] - Escritas destrutivas `truncate + insert`
Localizacao:
- [JsonDataStore.php](/var/www/html/portal-cliente/app-laravel/app/Services/JsonDataStore.php):31-52,62-88,177-243,262-283,326-374,393-411,421-439
Severidade: **Baixa**
Status: **Pendente**
Acao recomendada: migrar para escrita transacional incremental (`upsert`/update pontual).

---

## Risco Aceito (Negocio/Terceiro)

### [AUTENTICACAO] - Politica de senha imposta pelo SGP externo
Contexto:
- A senha utilizada no ecossistema e controlada pelo SGP (fornecedor), fora da governanca total da aplicacao.
- Operacao atual orienta troca imediata pelo cliente apos primeiro acesso.

Decisao:
- **Risco Aceito temporariamente**, com controle compensatorio operacional (orientacao + troca imediata).

Observacao:
- Esse item fica fora da contagem de pendencia tecnica do sistema local.

---

## Plano Priorizado (somente itens do nosso codigo)
1. Criptografar senha MikroTik at-rest.
2. Remover senha da central da sessao e ativar encrypt de sessao.
3. Subir CSP de Report-Only para Enforce apos janela de observacao.
4. Restringir campanhas/historico para admin.
5. Hardening de upload (assinatura + AV).
6. Refatorar `truncate + insert` para escrita incremental.

