# Estudo de Viabilidade - Automacao de Avisos de Vencimento (SGP)

Data: 2026-03-01
Sistema: `portal-cliente` (Laravel + Inertia + Vue + MySQL)

## 1) Entendimento da sua logica
Entendi assim:
- Todo dia, de madrugada, o sistema consulta o SGP para obter/atualizar vencimentos de clientes.
- Esses clientes ficam organizados por dia de vencimento (ex.: dia 05, dia 10 etc.).
- Depois, o sistema dispara notificacoes no sininho da tela inicial em 3 marcos:
  - 5 dias antes do vencimento
  - 1 dia antes do vencimento
  - no dia do vencimento
- Como a base muda diariamente (novos clientes/alteracoes), a consulta precisa ser diaria.
- Voce quer tambem uma pagina informativa com quantidade de clientes por dia de vencimento.

## 2) Viabilidade tecnica no sistema atual
Sim, **e totalmente possivel** sem quebrar o que ja existe.

Base tecnica ja pronta no seu codigo:
- Integracao SGP para contratos/faturas: `app/Services/SgpApiService.php`
- Estrutura de notificacoes (sininho):
  - `notificacoes`, `notificacoes_leituras`, `notificacoes_excluidas`
  - consumo no cliente por `/api/cliente/notificacoes`
- Laravel com suporte a agendamento via `routes/console.php` (hoje ainda sem tarefas customizadas).

Ou seja: o caminho mais seguro e **adicionar automacao por cima da estrutura existente de notificacoes**, sem reescrever dashboard nem sininho.

## 3) Ajuste importante de modelagem (recomendacao)
Sua ideia de criar tabelas separadas (`venc05`, `venc10`, etc.) funciona, mas tecnicamente nao e o melhor caminho.

### Melhor alternativa (mais simples e robusta)
Criar **uma tabela unica** com indice por dia de vencimento:
- Exemplo: `vencimentos_clientes_snapshot`
- Campos principais:
  - `cliente_cpf`
  - `contrato_id`
  - `data_vencimento` (date)
  - `dia_vencimento` (tinyint 1..31)
  - `valor`
  - `referencia_snapshot` (date da coleta)
  - `updated_at`
- Indices:
  - `(dia_vencimento)`
  - `(data_vencimento)`
  - `(cliente_cpf, contrato_id)` unico

Vantagens:
- evita criar/manter 31 tabelas
- consultas mais rapidas e limpas
- manutencao e backup mais simples
- menor risco de erro de logica

## 4) Como ficaria o fluxo diario (proposta segura)

### Etapa A - Coleta noturna (snapshot)
Horario sugerido: `02:10` (America/Bahia)
- Job busca/atualiza vencimentos no SGP.
- Grava somente dados necessarios (cpf, contrato, data vencimento, valor).
- Registra log de execucao (total processado, erros, duracao).

### Etapa B - Disparo de notificacoes
Horario sugerido: `03:00`
- Job calcula clientes que entram em:
  - D-5
  - D-1
  - D0
- Cria notificacao no formato atual do sininho.
- Marca destinatarios via `leituras` por CPF (como ja existe hoje).
- Usa regra de **idempotencia** para nao duplicar notificação no mesmo dia/marco.

### Etapa C - Painel informativo
- Pagina administrativa simples com agregacao por dia de vencimento:
  - “Dia 05: X clientes”, “Dia 10: Y clientes” etc.
- Fonte: tabela snapshot.

## 5) Regras para evitar notificacao duplicada
Criar tabela de controle, por exemplo `vencimento_notificacoes_enviadas`:
- `cliente_cpf`
- `contrato_id`
- `data_vencimento`
- `marco` (`D5`, `D1`, `D0`)
- `data_envio`
- indice unico em (`cliente_cpf`, `contrato_id`, `data_vencimento`, `marco`)

Isso garante que, mesmo se o job rodar 2 vezes, nao duplica aviso.

## 6) Pontos de atencao (importante)
- Escala da consulta no SGP: se a base for grande, precisa lote/paginacao para nao sobrecarregar.
- Timezone: manter tudo em `America/Bahia` para nao disparar aviso em dia errado.
- Cliente com mais de um contrato: tratar por contrato, nao so por CPF.
- Queda do SGP: job deve falhar com log/alerta sem afetar portal.
- Retencao: manter snapshot por janela (ex. 90 dias) para nao crescer infinito.

## 7) Sua ideia adicional (insight aplicado)
Uma melhoria de alto valor operacional:

### “Regua de cobranca inteligente”
Alem de D-5, D-1 e D0, incluir:
- D+1 e D+3 para quem nao pagou
- mensagem personalizada por status (ativo/bloqueado)
- opcao de CTA no sininho:
  - “Copiar PIX”
  - “Visualizar boleto”

Isso aproveita seu fluxo atual de faturas e aumenta conversao de pagamento sem depender de atendimento humano.

## 8) Conclusao objetiva
- **Sim, e viavel** implementar exatamente sua logica.
- **Recomendado:** nao criar tabelas `venc05/venc10/...`; usar tabela unica com indice por dia.
- O sistema atual ja tem base pronta (SGP + notificacoes + MySQL), entao a implementacao pode ser incremental e de baixo risco.

Se voce quiser, no proximo passo eu transformo este estudo em um plano tecnico executavel (migrations + comandos + cron + endpoints do painel) em etapas pequenas e seguras.
