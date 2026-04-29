# RELATÓRIO DE AUDITORIA DE SEGURANÇA

Data da auditoria: 14/02/2026  
Escopo: `/var/www/html/portal-cliente` (domínio `monitormk.com/portal-cliente`)  
Stack identificada: PHP 8.4 + JavaScript + HTML + MySQL (PDO + pdo_mysql habilitado)  
Método: análise estática (código/configuração) + validação lógica de exposição HTTP local

## Resumo Executivo
- Nível geral de segurança: **ALTO RISCO**
- Principais riscos encontrados:
1. Endpoints críticos sem autenticação/autorização (chat, histórico, encerramento, ações administrativas).
2. Exposição pública de dados sensíveis (`.env`, backups, JSONs com PII, scripts de teste/debug).
3. Ausência de proteção CSRF em ações POST/PUT/DELETE.
4. Múltiplos pontos de XSS armazenado/refletido por uso direto de `innerHTML` com dados não sanitizados.
5. Sessão com hardening insuficiente (cookie sem `HttpOnly`, `Secure`, `SameSite`; sem regeneração de sessão no login).

## Etapa 1 — Mapeamento do Sistema

### Estrutura e componentes
- Diretórios principais: `assets/`, `backups/`, `data/`, `data/uploads/`, `inc/`, `inc/repositories/`, `tools/`.
- Arquivos contados: `52` PHP, `1` JS, `3` HTML.
- Banco de dados identificado: **MySQL** via PDO em `inc/db.php:26-33` com `.env`.

### Endpoints e rotas expostas (principais)
- Autenticação/portal cliente:
1. `index.php` (login)
2. `logout.php` (logout)
3. `painel-modern.php`, `minhas-faturas.php`, `meus-dados.php`, `abrir-chamado.php`, `chat-cliente.php`, `liberar-sinal.php`, `liberar-sinal-api.php`
- APIs/ações:
1. `api-chat.php` (`GET/POST/PUT/DELETE` múltiplas ações)
2. `api-encerrar-chamado.php` (encerra atendimento + grava histórico)
3. `boleto.php` (retorno/redirect de boleto/pix)
- Páginas administrativas e de diagnóstico expostas:
1. `chat-atendente.php`
2. `historico-atendimentos.php`
3. `debug_api.php`, `debug_completo.php`, `instalador.php`, `teste_*.php`, `descobrir_*.php`, `tools/validar_correcoes.php`

### Arquivos JS com requisições
- `assets/js/script.js`
- JS embutido em `chat-atendente.php`, `chat-cliente.php`, `painel-modern.php`, `historico-atendimentos.php`, `meu-historico.php`, `liberar-sinal.php`, `minhas-faturas.php`, `teste_chat_bug6.html`.

### Pontos identificados
- Upload de arquivos:
1. `api-chat.php:217-227` (campanha com arquivo)
2. `api-chat.php:307-324` (anexo de mensagens)
- Autenticação:
1. `index.php:15-38` (login por CPF/CNPJ)
- Sessão:
1. `config.php:9-11` (`session_start`)
2. uso de `$_SESSION` em múltiplas páginas
- Cookies:
1. cookie de sessão padrão PHP
2. limpeza de cookie em `logout.php:8-11`
- Tokens:
1. token de integração SGP (server-side) em `config.php`
2. **não há token CSRF da aplicação**

## Etapa 2 — Análise OWASP Top 10

### 1) SQL Injection
- Situação: **não foi encontrada SQLi direta explorável nas rotas principais analisadas**.
- Evidências positivas:
1. Uso de `PDO::prepare` e bind em repositórios (`inc/repositories/*.php`).
- Risco residual:
1. Há SQL dinâmico em `ChamadoRepository.php:91-106` (montagem de campos), exigindo whitelist estrita de colunas no uso futuro.

### 2) XSS (Stored/Reflected)
- Situação: **vulnerável** (stored e DOM XSS).
- Pontos críticos de `innerHTML` com dados externos sem sanitização:
1. `chat-atendente.php:1309-1319`, `1355-1383`, `1663-1668`, `1859-1897`
2. `chat-cliente.php:264-301`
3. `historico-atendimentos.php:711-741`, `815-855`
4. `meu-historico.php:483-507`, `528-557`
5. `painel-modern.php:601-631`, `676-709`

### 3) CSRF
- Situação: **vulnerável**.
- Não há geração/validação de token CSRF em formulários/ações sensíveis.
- Exemplos:
1. `api-chat.php` (`POST/PUT/DELETE` sem token)
2. `api-encerrar-chamado.php` (POST JSON sem proteção)
3. formulários em `abrir-chamado.php`, `alterar-senha-wifi.php`, troca de contrato em `painel-modern.php`/`minhas-faturas.php`

### 4) Autenticação fraca
- Situação: **vulnerável**.
- Login do cliente apenas por CPF/CNPJ em `index.php:16-33` (sem senha, MFA, captcha, rate-limit).
- Não há `session_regenerate_id()` após login.

### 5) Controle de acesso quebrado
- Situação: **criticamente vulnerável**.
- Endpoints sem autenticação/autorização de perfil:
1. `api-chat.php` (todas as ações)
2. `api-encerrar-chamado.php`
3. `chat-atendente.php`
4. `historico-atendimentos.php`
- `chat-cliente.php` não valida se o `chamado` pertence ao CPF logado (`chat-cliente.php:10-22`), caracterizando IDOR.

### 6) Upload inseguro
- Situação: **vulnerável**.
- Upload valida principalmente extensão (`api-chat.php:310-314`), sem validação forte de MIME/conteúdo no backend.
- Diretório de upload público e com permissão `777`: `data/uploads`.
- Possível upload de conteúdo ativo/disfarçado para hospedagem maliciosa, phishing e persistência.

### 7) Exposição de informações sensíveis
- Situação: **criticamente vulnerável**.
- Confirmado via HTTP local status `200` para:
1. `/.env`
2. `/backups/data-backup-20260214-165437.tar.gz`
3. `/data/chamados.json`, `/data/notificacoes.json`
4. `/debug_api.php`, `/instalador.php`, `/teste_token.php`, `/tools/validar_correcoes.php`
- Há dados pessoais em respostas JSON expostas (nome, CPF, telefone, endereço).

### 8) Configuração incorreta do servidor
- Situação: **vulnerável**.
- `data/uploads` com `777`.
- `expose_php=On` e `disable_functions` vazio.
- Cabeçalhos ausentes: CSP, HSTS, Permissions-Policy.
- `Options -Indexes` presente (ponto positivo parcial).

### 9) Segurança de sessão
- Situação: **vulnerável**.
- `session.cookie_httponly=Off`
- `session.cookie_secure=Off`
- `session.cookie_samesite` não configurado
- Sem regeneração de sessão pós-login.

### 10) Vulnerabilidades JavaScript
- Situação: **vulnerável**.
- Uso extensivo de `innerHTML` com dados vindos de API sem escaping.
- Possível execução de script injetado por mensagem/notificação/nome de cliente.

## Vulnerabilidades Encontradas

### 1. API de chat sem autenticação/autorização
- Tipo: Broken Access Control / IDOR
- Arquivo: `api-chat.php`
- Linha aproximada: `62-190`, `197-577`
- Nível de risco: **CRÍTICO**
- Descrição técnica: endpoints de leitura/escrita/exclusão operam sem validação de sessão e sem validação de papel.
- Cenário de exploração: atacante não autenticado consulta chamados/mensagens/histórico e envia/edita/exclui conteúdo por requisições diretas.
- Impacto: vazamento massivo de dados, fraude operacional, sabotagem de atendimento.
- Recomendação técnica: exigir autenticação robusta em todas as rotas; aplicar autorização por papel (cliente x atendente); validar dono do recurso (CPF/contrato/chamado).

### 2. Encerramento de chamado sem autenticação
- Tipo: Broken Access Control
- Arquivo: `api-encerrar-chamado.php`
- Linha aproximada: `12-73`
- Nível de risco: **CRÍTICO**
- Descrição técnica: endpoint aceita `chamado_id` e finaliza atendimento sem sessão/autorização.
- Cenário de exploração: atacante encerra chamados ativos e força migração de histórico.
- Impacto: indisponibilidade do suporte, perda de integridade operacional.
- Recomendação técnica: exigir sessão de atendente autenticado + autorização granular + trilha de auditoria.

### 3. Exposição pública de `.env` e artefatos sensíveis
- Tipo: Sensitive Data Exposure
- Arquivo: `.env`, `backups/*`, `data/*.json`
- Linha aproximada: N/A (exposição por rota web)
- Nível de risco: **CRÍTICO**
- Descrição técnica: arquivos sensíveis dentro do webroot retornam HTTP 200.
- Cenário de exploração: download de credenciais de banco e dados pessoais de clientes.
- Impacto: comprometimento total de confidencialidade e potencial pivô para comprometimento do banco.
- Recomendação técnica: remover segredos do webroot, bloquear por vhost/.htaccess, mover backups para caminho fora do docroot e negar acesso HTTP.

### 4. Área administrativa pública (`chat-atendente`/histórico)
- Tipo: Broken Access Control
- Arquivo: `chat-atendente.php`, `historico-atendimentos.php`
- Linha aproximada: arquivos sem guarda de sessão no topo
- Nível de risco: **CRÍTICO**
- Descrição técnica: páginas com funções de operador expostas sem autenticação.
- Cenário de exploração: qualquer usuário acessa interface operacional e executa ações administrativas via APIs.
- Impacto: controle indevido de atendimento e exposição de PII.
- Recomendação técnica: autenticação obrigatória + autorização de função + segmentação de rotas administrativas.

### 5. IDOR em acesso de chamado no chat do cliente
- Tipo: IDOR
- Arquivo: `chat-cliente.php`
- Linha aproximada: `10-22`
- Nível de risco: **CRÍTICO**
- Descrição técnica: `chamado` via GET é carregado por ID sem verificar se pertence ao CPF da sessão.
- Cenário de exploração: cliente autenticado altera parâmetro `?chamado=...` para acessar chamado de outro cliente.
- Impacto: vazamento de conversas, dados pessoais e anexos.
- Recomendação técnica: validar ownership do chamado antes de renderizar ou consultar mensagens.

### 6. Exposição de segredos e dados em scripts de teste/debug
- Tipo: Security Misconfiguration / Sensitive Data Exposure
- Arquivo: `teste_token.php`, `teste_endpoint_correto.php`, `debug_*.php`, `tools/validar_correcoes.php`, `instalador.php`
- Linha aproximada: `teste_token.php:231`, `teste_endpoint_correto.php:205`, `tools/validar_correcoes.php:18,98`, `instalador.php:10-27`
- Nível de risco: **CRÍTICO**
- Descrição técnica: scripts expostos mostram dados sensíveis, comandos e rotinas de administração.
- Cenário de exploração: atacante coleta token/chaves operacionais e executa fluxo de instalação/configuração indevido.
- Impacto: escalada de comprometimento e manipulação de configuração.
- Recomendação técnica: remover/despublicar scripts de debug em produção; restringir por IP/autenticação forte.

### 7. XSS armazenado por `innerHTML` sem sanitização
- Tipo: Stored XSS
- Arquivo: `chat-atendente.php`, `chat-cliente.php`, `historico-atendimentos.php`, `meu-historico.php`, `painel-modern.php`
- Linha aproximada: `chat-atendente.php:1309-1319,1663-1668`; `chat-cliente.php:294-300`; `historico-atendimentos.php:711-741,815-855`; `meu-historico.php:528-557`; `painel-modern.php:601-631,676-709`
- Nível de risco: **ALTO**
- Descrição técnica: conteúdo vindo de API/banco é injetado em HTML sem escaping contextual.
- Cenário de exploração: atacante envia mensagem com payload JS e executa no navegador de atendente/clientes.
- Impacto: sequestro de sessão, ações em nome do usuário, exfiltração de dados.
- Recomendação técnica: substituir por `textContent`/renderização segura; sanitizar HTML com biblioteca robusta quando necessário.

### 8. CSRF em ações sensíveis
- Tipo: CSRF
- Arquivo: `api-chat.php`, `api-encerrar-chamado.php`, formulários diversos
- Linha aproximada: `api-chat.php:197-577`, `api-encerrar-chamado.php:12-73`
- Nível de risco: **ALTO**
- Descrição técnica: requisições autenticadas são aceitas sem token CSRF e sem validação de origem.
- Cenário de exploração: vítima autenticada visita site malicioso que dispara ações invisíveis.
- Impacto: envio/exclusão de mensagens, marcações indevidas, encerramento de chamados.
- Recomendação técnica: token anti-CSRF por sessão + validação `Origin/Referer` + `SameSite` em cookie.

### 9. Upload inseguro + diretório público com permissão 777
- Tipo: Insecure File Upload
- Arquivo: `api-chat.php`, diretório `data/uploads`
- Linha aproximada: `api-chat.php:307-324`; permissão filesystem
- Nível de risco: **ALTO**
- Descrição técnica: validação fraca (extensão), sem inspeção de conteúdo/MIME robusto; uploads servidos publicamente e diretório `777`.
- Cenário de exploração: upload de arquivo malicioso/disfarçado e distribuição por URL pública.
- Impacto: malware hosting, phishing, persistência, possível RCE dependendo de configuração de execução.
- Recomendação técnica: validar MIME real, bloquear extensões ativas, randomizar nome+path, armazenar fora do webroot, permissões mínimas (`750`/`640`).

### 10. Segurança de sessão insuficiente
- Tipo: Session Management
- Arquivo: `config.php`, `index.php`, configuração PHP global
- Linha aproximada: `config.php:9-11`, `index.php:31-37`
- Nível de risco: **ALTO**
- Descrição técnica: ausência de `session_regenerate_id()` após login e cookies sem flags seguras (`HttpOnly`, `Secure`, `SameSite`).
- Cenário de exploração: fixation/hijacking de sessão em ambientes inseguros.
- Impacto: takeover de conta/sessão.
- Recomendação técnica: definir parâmetros seguros de cookie e regenerar sessão após autenticar.

### 11. Autenticação fraca por CPF/CNPJ apenas
- Tipo: Identification and Authentication Failures
- Arquivo: `index.php`
- Linha aproximada: `15-40`
- Nível de risco: **MÉDIO**
- Descrição técnica: autenticação sem senha/MFA/captcha/rate-limit.
- Cenário de exploração: enumeração e acesso indevido por tentativa de CPFs válidos.
- Impacto: acesso não autorizado a dados pessoais e faturas.
- Recomendação técnica: adicionar segredo de autenticação (senha/OTP), rate limiting, lockout progressivo, captcha e monitoramento.

### 12. Divulgação de erro interno para cliente
- Tipo: Information Disclosure
- Arquivo: `liberar-sinal-api.php`
- Linha aproximada: `151-157`
- Nível de risco: **MÉDIO**
- Descrição técnica: retorno de `$e->getMessage()` em resposta HTTP ao usuário.
- Cenário de exploração: atacante força erro e coleta detalhes internos.
- Impacto: facilita reconhecimento e exploração subsequente.
- Recomendação técnica: registrar detalhe apenas em log interno; retornar mensagem genérica para cliente.

### 13. Hardening HTTP incompleto
- Tipo: Security Misconfiguration
- Arquivo: `.htaccess`
- Linha aproximada: `37-43`
- Nível de risco: **MÉDIO**
- Descrição técnica: há headers básicos, mas faltam CSP, HSTS e políticas modernas.
- Cenário de exploração: maior superfície para XSS/clickjacking/MITM em contexto não forçado a HTTPS.
- Impacto: aumento do risco de exploração client-side.
- Recomendação técnica: adicionar CSP restritiva, HSTS (`includeSubDomains` quando aplicável), `Permissions-Policy` e revisar `X-XSS-Protection` legado.

### 14. Exposição de fingerprint do runtime
- Tipo: Information Disclosure
- Arquivo: configuração PHP global
- Linha aproximada: `expose_php => On`
- Nível de risco: **BAIXO**
- Descrição técnica: servidor revela fingerprint PHP em headers/comportamento.
- Cenário de exploração: auxilia mapeamento por atacante.
- Impacto: aumento de previsibilidade em ataques automatizados.
- Recomendação técnica: desativar `expose_php`.

## Problemas de Configuração
1. `data/uploads` com permissão `777`.
2. `.env`, backups e JSON de dados dentro do webroot e acessíveis por HTTP.
3. Scripts de debug/teste/instalação ativos em produção.
4. Sessão sem flags de cookie seguras.
5. Hardening incompleto de headers e `expose_php=On`.

## Pontos Positivos de Segurança
1. Uso consistente de PDO com `ATTR_EMULATE_PREPARES=false` e prepared statements nos repositórios.
2. `Options -Indexes` em `.htaccess` (mitiga listagem de diretório).
3. `display_errors` global em `Off` (PHP runtime).
4. Escapes com `htmlspecialchars` em vários trechos de template PHP.
5. `CURLOPT_SSL_VERIFYPEER=true` no cliente principal de API (`api_sgp.php`).

## Etapa 3 — Análise de Configuração do Servidor
1. PHP identificado: `8.4.11`.
2. Módulos relevantes: `PDO`, `pdo_mysql`, `mysqli`, `curl`, `openssl` habilitados.
3. `pdo_mysql` habilitado: **sim**.
4. Usuário web server: `www-data` (Apache + php-fpm em execução).
5. Permissões:
- `/var/www/html/portal-cliente` = `755`
- `/var/www/html/portal-cliente/data` = `755`
- `/var/www/html/portal-cliente/data/uploads` = `777` (**inseguro**)
6. Configurações sensíveis observadas no runtime:
- `session.cookie_httponly=Off`
- `session.cookie_secure=Off`
- `session.cookie_samesite` vazio
- `expose_php=On`

## Etapa 4 — Simulação de Ataque (Análise Lógica)
1. Manipulação de parâmetros GET: trocar `chamado_id`, `cpf`, `campanha_id` em `api-chat.php` para leitura de dados de terceiros.
2. Alteração de ID via URL: em `chat-cliente.php?chamado=...` acessar chamado de outro cliente (IDOR).
3. Bypass de autenticação: consumir `api-chat.php` e `api-encerrar-chamado.php` sem sessão válida.
4. Forçar acesso a páginas internas: abrir diretamente `chat-atendente.php` e `historico-atendimentos.php`.
5. Forjar requisições AJAX: enviar `POST/PUT/DELETE` cross-site sem CSRF token.
6. Alteração de cookies/sessão: ausência de hardening facilita abuso em cenários de interceptação/fixation.
7. Acesso direto a dados: baixar `.env`, `.tar.gz` e JSONs sensíveis diretamente por URL pública.

## Score Geral de Segurança (0 a 100)
**24 / 100**

Justificativa resumida:
- Presença de múltiplas falhas **CRÍTICAS** com impacto direto em confidencialidade, integridade e disponibilidade.
- Controles de sessão/CSRF e segregação de acesso insuficientes.
- Exposição pública de dados e segredos operacionais.

---

## SEGUNDA ANÁLISE DE SEGURANÇA (COMPLEMENTAR)

Esta seção documenta a **segunda análise** solicitada, focada em vetores adicionais.  
Os itens já cobertos na primeira análise **não foram repetidos**; aqui constam apenas novos achados e validações complementares.

### Resumo Executivo — Segunda Análise
- Novos achados relevantes: **6**
- Severidade (segunda análise):
1. Crítica: **1**
2. Alta: **1**
3. Média: **4**
4. Baixa/Informativa: **0**

Top 5 riscos críticos/prioritários (consolidado desta rodada):
1. Upload irrestrito em campanha (possível RCE via `.php` em diretório público).
2. Segredos hardcoded no código-fonte (`config.php`) com credenciais administrativas.
3. Open redirect baseado em URL externa retornada por API em `boleto.php`.
4. Fluxo suscetível a race condition na abertura de chamado (duplicidade de tickets).
5. Ausência de proteção contra brute force/credential stuffing no login.

---

### [I. ARQUIVOS E UPLOADS] - Upload de Arquivo Irrestrito em Campanhas (RCE Potencial)
Localização: `api-chat.php:217-227`, `chat-atendente.php:1112-1116`  
Severidade: **Crítica** (CVSS estimado 9.1)  
Descrição Técnica: No fluxo de campanha (`acao=campanha`), o backend aceita upload sem whitelist de extensões/MIME e grava arquivo em `data/uploads` (web-accessible). O `accept` do HTML é apenas client-side e pode ser burlado.  
Vetor de Ataque: atacante envia multipart manual para `api-chat.php` com arquivo `.php`/payload e acessa via URL pública para execução no servidor (dependendo do handler PHP do diretório).  
Impacto Potencial: execução remota de código, comprometimento total da aplicação e exfiltração de dados.  
Evidência no Código:
```php
// api-chat.php:219+
$extensao = strtolower(pathinfo($arquivo['name'], PATHINFO_EXTENSION));
$nome_arquivo = uniqid('campanha_') . '.' . $extensao;
$caminho_destino = __DIR__ . '/data/uploads/' . $nome_arquivo;
move_uploaded_file($arquivo['tmp_name'], $caminho_destino);
```
Recomendações de Correção:
1. Implementar whitelist server-side estrita de tipos permitidos.
2. Validar MIME real com `finfo_file` e assinatura mágica.
3. Armazenar uploads fora do webroot.
4. Bloquear execução de scripts no diretório de upload (`php_admin_flag engine off`/rules equivalentes).
5. Definir limite de tamanho e varredura antimalware.
Teste de Validação:
1. Tentar upload de `.php`/`.phtml` e confirmar bloqueio.
2. Tentar arquivo com dupla extensão (`.jpg.php`) e confirmar bloqueio.
3. Verificar que arquivos válidos são servidos como conteúdo estático sem execução.

### [B. AUTENTICAÇÃO E SESSÃO] - Credenciais e Segredos Hardcoded (CWE-798)
Localização: `config.php:15-23`, `config.php:32`  
Severidade: **Alta** (CVSS estimado 8.2)  
Descrição Técnica: Token de API, usuário/senha administrativos e senha padrão estão codificados no fonte.  
Vetor de Ataque: vazamento de repositório, backup, LFI, ou leitura indevida de arquivo resulta em comprometimento imediato de integrações e contas administrativas.  
Impacto Potencial: acesso indevido ao sistema externo (SGP), fraude operacional, pivô para comprometimento total.  
Evidência no Código:
```php
define('SGP_TOKEN', '...');
define('SGP_USERNAME', 'admin');
define('SGP_PASSWORD', '...');
define('SGP_SENHA_CENTRAL_PADRAO', '...');
```
Recomendações de Correção:
1. Mover segredos para cofre/variáveis de ambiente.
2. Rotacionar imediatamente credenciais expostas.
3. Segregar credenciais por ambiente (dev/stage/prod).
4. Implementar varredura de secrets no pipeline.
Teste de Validação:
1. Confirmar ausência de segredos no código e histórico Git.
2. Testar aplicação com segredos apenas por ambiente seguro.
3. Validar rotação efetiva no provedor SGP.

### [F. REQUESTS E HEADERS] - Open Redirect Externo em Fluxo de Boleto
Localização: `boleto.php:44-47`  
Severidade: **Média** (CVSS estimado 6.1)  
Descrição Técnica: resposta de API externa (`url_boleto`) é usada diretamente em `Location` sem validação de domínio/protocolo.  
Vetor de Ataque: manipulação da resposta da API (ou comprometimento do integrador) redireciona usuário para URL maliciosa.  
Impacto Potencial: phishing, roubo de credenciais, perda de confiança do usuário.  
Evidência no Código:
```php
if ($resultado && isset($resultado['data']['url_boleto'])) {
    header('Location: ' . $resultado['data']['url_boleto']);
    exit;
}
```
Recomendações de Correção:
1. Validar URL com allowlist de hosts/domínios confiáveis.
2. Exigir `https` e rejeitar esquemas inseguros.
3. Registrar e bloquear redirecionamentos fora de política.
Teste de Validação:
1. Simular `url_boleto` com domínio não permitido e confirmar bloqueio.
2. Simular URL válida permitida e confirmar fluxo normal.

### [H. BUSINESS LOGIC] - Race Condition na Abertura de Chamado
Localização: `abrir-chamado.php:35-47`, `abrir-chamado.php:103-119`  
Severidade: **Média** (CVSS estimado 5.9)  
Descrição Técnica: verificação de chamado aberto e criação de novo chamado ocorrem em etapas separadas, sem lock transacional/constraint de unicidade para chamado aberto por cliente.  
Vetor de Ataque: envio concorrente de múltiplas requisições pode criar tickets duplicados para o mesmo cliente.  
Impacto Potencial: inconsistência operacional, sobrecarga de atendimento, falhas de SLA.  
Evidência no Código:
```php
$chamados = $chamadoRepo->getByCpf($cpf);
// ... verifica se há aberto ...
$chamadoRepo->criar($novo_chamado);
```
Recomendações de Correção:
1. Criar controle atômico no banco (constraint/índice parcial/lock lógico).
2. Executar verificação+criação em transação.
3. Implementar idempotency key no endpoint de criação.
Teste de Validação:
1. Disparar 20 requisições simultâneas para abertura de chamado.
2. Confirmar criação de no máximo 1 chamado aberto por cliente.

### [B. AUTENTICAÇÃO E SESSÃO] - Ausência de Rate Limiting e Anti-Automação no Login
Localização: `index.php:15-40`  
Severidade: **Média** (CVSS estimado 6.3)  
Descrição Técnica: fluxo de login não apresenta controle de tentativas, lockout progressivo, captcha ou mecanismo anti-bot.  
Vetor de Ataque: brute force/credential stuffing com CPFs/CNPJs previsíveis ou vazados.  
Impacto Potencial: elevação da taxa de acessos indevidos a contas de clientes.  
Evidência no Código:
```php
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $cpf = trim($_POST['cpf'] ?? '');
    // valida e autentica sem throttling/lockout
}
```
Recomendações de Correção:
1. Implementar rate limit por IP + fingerprint + conta.
2. Lockout progressivo temporário e monitoramento de anomalias.
3. Captcha adaptativo e alertas de login suspeito.
Teste de Validação:
1. Executar 50 tentativas em janela curta e confirmar bloqueio/throttle.
2. Confirmar geração de log/alerta para comportamento automatizado.

---

## Validação de Categorias Solicitadas (Segunda Análise)

Categorias com **evidência adicional confirmada** nesta rodada:
1. A (injeções/processamento): reforço em vetores de processamento inseguro de upload.
2. B (autenticação/sessão): anti-automação insuficiente e segredos hardcoded.
3. F (requests/headers): open redirect em fluxo de boleto.
4. H (business logic): race condition em abertura de chamado.
5. I (arquivos/uploads): falha crítica de validação server-side.
6. G (configuração/infra): validação TLS desativada em rotinas cURL.

Categorias revisadas **sem nova evidência concreta adicional** além da primeira análise:
1. LDAP/XPath/XML injection, XXE, insecure deserialization, SSTI.
2. WebSocket, Service Worker, client-side storage sensível.
3. CORS wildcard permissivo (não identificado `Access-Control-Allow-Origin:*` no código da aplicação).
4. JWT flaws (não há uso de JWT observado).
5. GraphQL-specific issues (não há GraphQL no escopo).

## Padrões Inseguros Repetidos (Segunda Análise)
1. Confiança excessiva em validação client-side (`accept` de input file sem equivalente robusto server-side).
2. Mistura de artefatos de produção com scripts operacionais/debug dentro do webroot.
3. Ausência de defesa em profundidade para autenticação (throttling/risco de automação).

## Priorização (Quick Wins vs. Refatorações)

Ações imediatas (0-24h):
1. Bloquear upload irrestrito de campanha e desabilitar execução em `data/uploads`.
2. Rotacionar segredos hardcoded e removê-los do código.
3. Aplicar allowlist de redirecionamento em `boleto.php`.

Curto prazo (1-7 dias):
1. Implementar rate limiting e lockout no login.
2. Tornar criação de chamado atômica (constraint + transação).

Médio prazo (1-4 semanas):
1. Revisão arquitetural para segregar totalmente componentes administrativos/testes fora do webroot.
2. Pipeline DevSecOps com SAST + secret scanning + políticas de deploy seguro.

## Plano de Remediação Priorizado (Consolidado)
1. **Contenção crítica**: upload/RCE e gestão de segredos.
2. **Blindagem de acesso**: hardening de login e sessão + reforço de autorização por recurso.
3. **Integridade de fluxo**: correção de race conditions e validações transacionais.
4. **Governança contínua**: automação de testes de segurança e monitoramento contínuo.


### [G. CONFIGURAÇÕES E INFRAESTRUTURA] - Validação TLS Desativada em Integração (MITM Risk)
Localização: `painel.php:114`, `debug_api.php:186-187`, `debug_api.php:251`, `debug_completo.php:147`, `teste_token.php:242`, `teste_endpoint_correto.php:216`  
Severidade: **Média** (CVSS estimado 5.7)  
Descrição Técnica: múltiplos fluxos de integração cURL operam com `CURLOPT_SSL_VERIFYPEER=false`, desabilitando validação de certificado TLS.  
Vetor de Ataque: atacante em posição de rede (MITM) intercepta/modifica respostas entre aplicação e serviço externo.  
Impacto Potencial: adulteração de respostas, captura de credenciais e decisões incorretas de negócio baseadas em dados falsos.  
Evidência no Código:
```php
curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
```
Recomendações de Correção:
1. Forçar `CURLOPT_SSL_VERIFYPEER=true` e `CURLOPT_SSL_VERIFYHOST=2`.
2. Garantir cadeia CA atualizada no servidor.
3. Restringir scripts de debug para ambiente de desenvolvimento.
Teste de Validação:
1. Executar teste com certificado inválido e confirmar rejeição da conexão.
2. Validar integração funcional com certificado válido e pinagem/CA correta.
