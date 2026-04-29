# RELATORIO_AUDITORIA_2.md

## Quarta Analise de Seguranca (reavaliacao apos novas mudancas)
- Data: 15/02/2026
- Escopo: `/var/www/html/portal-cliente` + validacao HTTP em `https://monitormk.com/portal-cliente`
- Metodo: revisao estatica (PHP/JS/config) + validacao de exposicao externa/headers.

## Comparativo de Contagem
- Total anterior (3a analise): **8**
- Total atual (4a analise): **3**
- Resultado: **nao** manteve o mesmo numero; houve reducao de **5** vulnerabilidades.

## Resumo Executivo
- Nivel geral atual: **MEDIO-BAIXO**
- Criticas: **0**
- Altas: **1**
- Medias: **2**
- Baixas: **0**

## Vulnerabilidades que ainda permanecem

### [B. AUTENTICACAO] Login de cliente baseado apenas em CPF/CNPJ
- Localizacao: `portal-cliente/index.php:17`, `portal-cliente/index.php:35`, `portal-cliente/index.php:41`
- Severidade: **Alta**
- Descricao tecnica: a sessao de cliente ainda e criada com CPF/CNPJ + desafio anti-bot, sem segredo do titular (senha/OTP).
- Vetor de ataque: uso de CPF/CNPJ obtido por vazamento/OSINT para tentativa de autenticacao.
- Impacto potencial: acesso indevido a dados de clientes.
- Evidencia no codigo: `$_SESSION['cliente_logado'] = true` apos consulta por CPF/CNPJ.
- Recomendacoes: exigir segundo fator/segredo (senha ou OTP) e MFA para operacoes sensiveis.
- Teste de validacao: CPF/CNPJ isolado nao deve autenticar sem segundo fator.

### [G. CONFIGURACAO DE BORDA] HSTS efetivo desabilitado no dominio publico
- Localizacao: resposta HTTP de `https://monitormk.com/portal-cliente/index.php`
- Severidade: **Media**
- Descricao tecnica: o servidor de borda responde com `strict-transport-security: max-age=0`, neutralizando a protecao HSTS em producao.
- Vetor de ataque: aumento de risco de SSL stripping em primeira conexao sob MITM.
- Impacto potencial: enfraquecimento da garantia de transporte seguro.
- Evidencia: header observado externamente em producao.
- Recomendacoes: ajustar HSTS no Cloudflare/edge para `max-age>=31536000` (e avaliar `includeSubDomains`).
- Teste de validacao: resposta HTTPS deve retornar HSTS com `max-age` alto.

### [E/F. CLIENT-SIDE/HEADERS] CSP permissiva para scripts (`unsafe-inline` e `unsafe-eval`)
- Localizacao: `portal-cliente/.htaccess:81`
- Severidade: **Media**
- Descricao tecnica: a politica CSP ainda permite inline scripts e eval, reduzindo eficacia contra XSS.
- Vetor de ataque: eventuais injeções JS residuais ficam mais exploraveis.
- Impacto potencial: aumento do impacto de XSS caso uma injeção ocorra.
- Evidencia no codigo: `script-src 'self' 'unsafe-inline' 'unsafe-eval' ...`.
- Recomendacoes: remover `unsafe-eval`, migrar scripts inline para nonce/hash e endurecer CSP gradualmente.
- Teste de validacao: CSP sem `unsafe-*` e aplicacao funcional com nonce/hash.

---

## Correções confirmadas nesta rodada (antes presentes na 3a analise)
- `investigar_api.php` removido do webroot (`404` externo), eliminando exposicao critica anterior.
- RBAC de cadastro de atendente implementado com role admin (`portal-cliente/cadastro-atendente.php:12`).
- Politica de senha reforcada para atendentes (minimo 8 + complexidade) em cadastro e alteracao.
- Rate limiting alterado para fail-closed em erro de banco (`portal-cliente/inc/security.php:123`).
- Fallback hardcoded de chave Turnstile removido (agora depende de `.env`, sem segredo padrao em codigo).

## Status de superficie externa (amostragem)
- `investigar_api.php` => `404`
- `_debug_backup/*` => `403`
- `tools/teste_mensagem_cliente.php` => `403`
- `cadastro-atendente.php` sem sessao => `302` para login
- `api-chat.php?listar_chamados=1` sem sessao => `403`
- Cookie de sessao em HTTPS observado com `Secure; HttpOnly; SameSite=Strict`

## Score Geral de Seguranca (estado atual)
- **91/100**

