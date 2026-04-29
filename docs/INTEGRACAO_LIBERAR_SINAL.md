# Integração Técnica: Liberação de Sinal (Promessa de Pagamento)

## 1) Objetivo
Implementar a liberação temporária de sinal via SGP (promessa de pagamento), com regras de negócio controladas no portal:
- Limite de **1 liberação por mês** por cliente/contrato.
- Limite de **até 2 faturas vencidas** para permitir liberação.
- Registro local de protocolo e data de liberação.

---

## 2) Componentes envolvidos

### 2.1 Backend
- `api_sgp.php`
  - Método `SGP_API::liberarSinal($cpf_cnpj, $senha, $contrato_id)`
  - Responsável por chamar o endpoint SGP de promessa de pagamento.
- `api-chat.php`
  - Processa comando `comando=liberar` no fluxo do chat.
  - Aplica validações de negócio e responde com mensagem formatada.
- `liberar-sinal-api.php`
  - Endpoint do botão **Liberar Sinal** no painel principal.
  - Reaplica as mesmas validações do fluxo do chat.

### 2.2 Frontend
- `painel-modern.php`
  - Botão/atalho “Liberar Sinal” chama `fetch('liberar-sinal-api.php', { method: 'POST' })`.
- `chat-atendente.php`
  - Botão de atalho no topo do chat envia `enviarComandoAtendente('liberar')` para `api-chat.php`.

### 2.3 Persistência local
- `data/liberacoes.json`
  - Guarda histórico de liberação por chave `CPF_CONTRATO`.
  - Estrutura por item: `{ data, protocolo }`.

---

## 3) Configuração necessária
Arquivo: `config.php`

Constantes relevantes:
- `SGP_API_URL`
- `SGP_TOKEN`
- `SGP_APP`
- `SGP_SENHA_CENTRAL_PADRAO`

> Observação: para liberação automática funcionar, `SGP_SENHA_CENTRAL_PADRAO` deve estar configurada conforme padrão da central na cidade/tenant em uso.

---

## 4) Fluxo técnico

## 4.1 Fluxo via Painel Principal (`liberar-sinal-api.php`)
1. Valida método HTTP (`POST`).
2. Valida sessão (`cliente_logado`) e identifica `cpf` + `contratoId`.
3. Verifica limite mensal em `data/liberacoes.json`.
4. Busca faturas via `buscarFaturasSGP($cpf)`.
5. Conta apenas faturas vencidas (`contarFaturasVencidasPainel`).
6. Se vencidas > 2, bloqueia e retorna mensagem de regra.
7. Valida `SGP_SENHA_CENTRAL_PADRAO`.
8. Executa `SGP_API::liberarSinal(...)`.
9. Se sucesso (`liberado === true`), registra protocolo e retorna sucesso.
10. Se falha, retorna motivo técnico (`msg`, `error` ou `raw_response`).

## 4.2 Fluxo via Chat (`api-chat.php` com `comando=liberar`)
1. Recebe comando especial no POST.
2. Resolve `cpf` e `contrato_id` pelo chamado.
3. Executa mesmas regras de limite mensal e faturas vencidas.
4. Chama `SGP_API::liberarSinal(...)`.
5. Persiste em `data/liberacoes.json` quando sucesso.
6. Cria mensagem de retorno no chat (sucesso/erro) para usuário.

---

## 5) Regras de negócio implementadas

### 5.1 Limite mensal
- Chave de controle: `cpf + '_' + contrato_id`.
- Janela: mês corrente (`Y-m`).
- Se já houver liberação no mês, bloqueia nova tentativa.

### 5.2 Critério de inadimplência
- A validação considera **somente vencidas**, não “abertas a vencer”.
- Regra: permite liberação se `totalVencidas <= 2`.

### 5.3 Janela de validade da liberação
- Mensagem de retorno informa validade de 2 dias (`date('+2 days')`).
- Registro local mantém protocolo e timestamp da solicitação.

---

## 6) Integração com SGP

Método principal:
- `SGP_API::liberarSinal($cpf_cnpj, $senha, $contrato_id)`

Payload enviado (multipart):
- `token`
- `app`
- `cpfcnpj`
- `senha`
- `contrato`

Endpoints testados em fallback:
- `/api/central/promessapagamento/`
- `/api/central/promessapagamento`
- `/central/promessapagamento/`

Critério de sucesso:
- resposta contendo `liberado === true`.

Critério de erro:
- ausência de `liberado === true`, ou resposta com `msg/error/raw_response`.

---

## 7) Tratamento de mensagens e erros

Mensagens de erro padronizadas para:
- sessão inválida;
- método inválido;
- contrato não identificado;
- limite mensal atingido;
- excesso de faturas vencidas;
- senha de central não configurada;
- erro de comunicação/retorno inesperado do SGP.

No frontend do painel, o retorno JSON é renderizado no modal com quebra de linha (`\n` -> `<br>`).

---

## 8) Observações operacionais

1. O histórico de liberação é **compartilhado** entre painel e chat via `data/liberacoes.json`.
2. Se uma cidade usa senha da central diferente, é necessário ajustar `SGP_SENHA_CENTRAL_PADRAO` para aquele ambiente.
3. A funcionalidade foi mantida no atendente e painel principal; o disparo por botões no chat do cliente foi desativado por decisão funcional.

---

## 9) Pontos de manutenção futura

- Externalizar regras (`dias liberacao`, `limite mensal`, `limite vencidas`) para constantes de configuração.
- Persistir auditoria adicional (IP, usuário solicitante, origem: painel/chat-atendente).
- Implementar rotação/limpeza de histórico antigo em `data/liberacoes.json`.
- Adicionar monitoramento de taxa de erro por endpoint SGP.
