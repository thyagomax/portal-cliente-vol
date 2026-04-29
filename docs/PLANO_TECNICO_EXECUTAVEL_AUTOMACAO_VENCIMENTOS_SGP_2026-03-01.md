# Plano Tecnico Executavel - Automacao de Vencimentos SGP

Data: 2026-03-01  
Status: **Planejado (nao executado)**

## Objetivo
Implementar automacao diaria para:
- coletar vencimentos no SGP
- notificar clientes no sininho em **D-5, D-1, D0, D+1 e D+3**
- disponibilizar painel administrativo com contagem por dia de vencimento

Sem criar tabelas separadas (`venc05`, `venc10`, etc.).

---

## Escopo funcional
1. Coleta diaria de dados de vencimento (snapshot)
2. Disparo automatico de notificacoes por contrato
3. Controle anti-duplicidade de disparo
4. Painel informativo de vencimentos por dia
5. Retencao automatica de snapshot
6. Observabilidade (logs e alertas)

---

## Arquitetura de dados (MySQL)

## 1) Tabela de snapshot unico
Nome sugerido: `vencimentos_snapshot`

Campos:
- `id` (bigint auto increment)
- `referencia_data` (date) -> dia da coleta
- `cliente_cpf` (varchar 20)
- `contrato_id` (varchar 40)
- `data_vencimento` (date)
- `dia_vencimento` (tinyint unsigned)
- `valor` (decimal 10,2) nullable
- `status_titulo` (varchar 40) nullable
- `created_at`, `updated_at`

Indices:
- `idx_ref_data` (`referencia_data`)
- `idx_data_venc` (`data_vencimento`)
- `idx_dia_venc` (`dia_vencimento`)
- `idx_cpf_contrato` (`cliente_cpf`, `contrato_id`)
- `uk_ref_contrato_venc` unico (`referencia_data`, `cliente_cpf`, `contrato_id`, `data_vencimento`)

## 2) Tabela de controle de disparo
Nome sugerido: `vencimentos_notificacoes_enviadas`

Campos:
- `id` (bigint auto increment)
- `cliente_cpf` (varchar 20)
- `contrato_id` (varchar 40)
- `data_vencimento` (date)
- `marco` (enum: `D-5`, `D-1`, `D0`, `D+1`, `D+3`)
- `notificacao_id` (varchar 80) nullable
- `enviado_em` (datetime)
- `created_at`, `updated_at`

Indice unico:
- `uk_unico_envio` (`cliente_cpf`, `contrato_id`, `data_vencimento`, `marco`)

Observacao:
- Este indice unico garante idempotencia (nao duplica envio mesmo em reprocesso).

---

## Fluxo diario (jobs)

## Job A - Snapshot SGP
Horario: `02:10` (America/Bahia)

Responsabilidade:
- carregar base de clientes/contratos em lotes
- consultar vencimentos no SGP por lote
- gravar snapshot do dia com `upsert`

Regras:
- processar em lotes (ex.: 300 a 1000 CPFs por lote)
- retries com backoff para falha transitoria
- timeout por chamada
- continuar processamento em caso de erro pontual

Saida:
- total processado
- total com vencimento
- total de falhas
- duracao
- log consolidado

## Job B - Disparo de lembretes
Horario: `03:00` (America/Bahia)

Responsabilidade:
- ler snapshot do dia
- calcular marcos de notificacao:
  - D-5, D-1, D0, D+1, D+3
- gerar notificacoes no formato do sininho
- registrar envio na tabela de controle

Regra de calculo:
- `diff_dias = data_vencimento - hoje`
- mapear:
  - `5 => D-5`
  - `1 => D-1`
  - `0 => D0`
  - `-1 => D+1`
  - `-3 => D+3`

Obs:
- notificar por **contrato** (nao apenas CPF), para cliente com multiplos contratos.

## Job C - Retencao
Horario: `04:00` (America/Bahia)

Responsabilidade:
- remover snapshot antigo (ex.: `referencia_data < hoje - 90 dias`)
- manter tabela enxuta

---

## Integracao com notificacoes existentes (sininho)

Reaproveitar estrutura atual:
- `notificacoes`
- `notificacoes_leituras`
- `notificacoes_excluidas`

Formato de notificacao sugerido:
- titulo:
  - `Lembrete de vencimento`
  - `Fatura vence amanha`
  - `Fatura vence hoje`
  - `Fatura vencida ha 1 dia`
  - `Fatura vencida ha 3 dias`
- mensagem:
  - incluir vencimento e valor
  - opcionalmente incluir instrucoes curtas

Destino:
- por CPF no mapa de leituras (como ja usado em campanhas)

---

## Painel administrativo informativo

Rota/pagina nova (somente admin):
- exemplo: `/portal-cliente/vencimentos-dashboard.php`

Cards sugeridos:
- total de clientes com vencimento hoje
- total por dia de vencimento (1..31)
- total por marco (D-5, D-1, D0, D+1, D+3)
- ultimo processamento e status (ok/erro)

Filtros:
- por dia de vencimento
- por data de referencia

---

## Escalabilidade (base grande) - obrigatorio

Implementar:
- lote/paginacao na consulta ao SGP
- limite de concorrencia controlada (ex.: 5 a 10 workers)
- circuit breaker simples por falhas seguidas
- cache curto para chamadas repetidas no mesmo dia

Recomendacao inicial:
- modo sequencial em lote no primeiro deploy
- depois evoluir para fila se necessario

---

## Timezone e consistencia de datas

Padrao:
- Aplicacao: `America/Bahia`
- Banco: salvar `date`/`datetime` consistente
- Jobs: comparar datas com timezone explicito

Checklist tecnico:
- validar `APP_TIMEZONE=America/Bahia`
- usar `now('America/Bahia')` ou Carbon com timezone
- nao misturar UTC em regra de negocio de vencimento

---

## Tolerancia a falhas (queda do SGP)

Comportamento esperado:
- falha no SGP **nao derruba o portal**
- job registra erro e segue os demais lotes
- status final do job marcado como `parcial` ou `falha`
- dispara alerta para admin (pode usar Wasender ja existente)

Campos minimos de observabilidade:
- `job_name`
- `inicio`, `fim`, `duracao_ms`
- `processados`, `ok`, `erro`
- `mensagem_erro`

---

## Seguranca e integridade

- nao persistir credenciais SGP em tabelas de negocio
- mascarar CPF em logs quando possivel
- limitar acesso do painel e endpoints de jobs a admin/console
- evitar duplicidade por indice unico e transacao

---

## Plano de implementacao (ordem segura)

Fase 1 - Banco e estrutura (baixo risco)
1. criar migrations das 2 tabelas novas
2. criar indices
3. criar tabela de logs de job (opcional, recomendada)

Fase 2 - Servicos de dominio
1. `VencimentosSnapshotService`
2. `VencimentosNotificacaoService`
3. `VencimentosDashboardService`

Fase 3 - Comandos Artisan
1. `portal:vencimentos:snapshot`
2. `portal:vencimentos:notificar`
3. `portal:vencimentos:retencao`

Fase 4 - Scheduler
1. registrar no `routes/console.php`
2. configurar cron do servidor (`* * * * * php artisan schedule:run`)

Fase 5 - UI admin
1. pagina informativa com agregados
2. exibir ultimo status de execucao

Fase 6 - Validacao controlada
1. executar em homologacao
2. testar marcos D-5/D-1/D0/D+1/D+3
3. testar idempotencia (rodar comando 2x)
4. validar volume alto com lote pequeno e depois ajustar

---

## Critérios de aceite

- notificacoes aparecem no sininho conforme marco correto
- cliente com mais de um contrato recebe notificação por contrato
- nao ha duplicidade no mesmo marco
- job suporta base grande sem timeout geral
- em falha SGP, portal continua normal e ha log/alerta
- retencao remove snapshot > 90 dias

---

## Itens explicitamente fora deste passo

- Execucao de migrations
- Criacao de comandos/jobs no codigo
- Alteracao de telas e endpoints
- Configuracao de cron na VPS

Este documento define o **plano executavel**, mas ainda sem aplicacao em producao.
