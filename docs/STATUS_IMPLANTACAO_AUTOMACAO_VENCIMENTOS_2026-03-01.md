# Status de Implantacao - Automacao de Vencimentos

Data: 2026-03-01

## Fases implementadas
- Fase 1 (Banco): concluida
  - `vencimentos_snapshot`
  - `vencimentos_notificacoes_enviadas`
  - `vencimentos_job_runs`
- Fase 2 (Servico de dominio): concluida
  - snapshot diario
  - regua automatica D-5, D-1, D0, D+1, D+3
  - envio manual por dia X
  - retencao (90 dias)
- Fase 3 (API admin): concluida
  - dashboard
  - executar snapshot
  - executar regua
  - envio manual por dia
- Fase 4 (Scheduler/Artisan): concluida em codigo
  - comandos artisan criados
  - agendamentos diarios adicionados em `routes/console.php`
- Fase 5 (Tela admin): concluida
  - pagina de vencimentos no admin
  - feedback visual de sucesso
  - botoes manuais
  - tabela por dia de vencimento
  - historico de execucoes

## Critérios de aceite (estado)
- Notificacao visual de sucesso apos envio manual: **OK**
- Botao manual para envio no dia X: **OK**
- Funcionalidades uteis extras na pagina (snapshot manual, regua manual, historico de runs, totalizadores): **OK**
- Acesso restrito ao admin: **OK**
- Timezone America/Bahia no agendamento: **OK**
- Retencao automatica de snapshot/log: **OK**
- Tratamento por contrato (nao apenas CPF): **OK**

## Validacoes tecnicas executadas
- `php -l` em arquivos alterados: OK
- `npm run build --silent`: OK
- `php artisan route:list` com rotas de vencimentos: OK
- `php artisan migrate --force`: OK (migration executada)

## Pendencia operacional (servidor)
Para o scheduler rodar automaticamente, confirmar no sistema operacional:
- cron com `* * * * * cd /var/www/html/portal-cliente/app-laravel && php artisan schedule:run >> /dev/null 2>&1`

Sem essa linha no cron, os jobs agendados nao disparam sozinhos.
