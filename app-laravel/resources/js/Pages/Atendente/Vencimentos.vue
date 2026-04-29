<script setup>
import { Head, Link } from '@inertiajs/vue3';
import { onMounted, ref } from 'vue';
import { usePortalPath } from '../../composables/usePortalPath';

const props = defineProps({
  atendente: { type: Object, default: () => ({}) },
  isAdmin: { type: Boolean, default: false },
});

const { withBase } = usePortalPath();

const carregando = ref(false);
const executandoSnapshot = ref(false);
const executandoRegua = ref(false);
const executandoManual = ref(false);
const prevendoCpf = ref(false);
const enviandoCpf = ref(false);
const enviandoTesteCpf = ref(false);

const erro = ref('');
const sucesso = ref('');
const dashboard = ref({
  referencia_data: null,
  totais: { total_registros: 0, total_clientes: 0, referencia_data: null },
  por_dia: [],
  ultimos_runs: [],
  tuning: {
    max_pages_atual: 0,
    target_ms: 0,
    step: 0,
    max_cap: 0,
    last_duration_ms: 0,
    last_paginas_lidas: 0,
    last_source: '',
    last_run_at: '',
  },
});

const formManual = ref({
  dia_vencimento: '',
});

const formCpf = ref({
  cpf: '',
  force: false,
});

const formTesteCpf = ref({
  cpf: '',
  titulo: 'VoLFibra',
  mensagem: 'Teste manual de notificacao.',
});

const previewCpf = ref(null);

const limparAlertas = () => {
  erro.value = '';
  sucesso.value = '';
};

const carregarDashboard = async () => {
  carregando.value = true;
  try {
    const { data } = await window.axios.get(withBase('/api/atendente/vencimentos/dashboard'));
    if (!data?.success) {
      erro.value = data?.erro || 'Nao foi possivel carregar o dashboard.';
      return;
    }
    dashboard.value = data.data || dashboard.value;
  } catch (e) {
    erro.value = e?.response?.data?.erro || 'Erro ao carregar dashboard de vencimentos.';
  } finally {
    carregando.value = false;
  }
};

const executarSnapshot = async () => {
  if (executandoSnapshot.value) return;
  limparAlertas();
  executandoSnapshot.value = true;
  try {
    const { data } = await window.axios.post(withBase('/api/atendente/vencimentos/snapshot'), { lote: 400 });
    if (!data?.success) {
      erro.value = data?.resultado?.erro || 'Falha ao executar snapshot.';
      return;
    }
    const r = data.resultado || {};
    sucesso.value = `Snapshot concluido [fonte: ${r.source || 'local'}]: ${r.total_registros || 0} registros (${r.total_cpfs || 0} CPFs, ${r.paginas_lidas || 0} paginas SGP).`;
    if (r.source === 'local_fallback' && r.source_erro) {
      erro.value = `Aviso: fallback local ativado. Motivo: ${r.source_erro}`;
    }
    await carregarDashboard();
  } catch (e) {
    erro.value = e?.response?.data?.resultado?.erro || e?.response?.data?.erro || 'Erro ao executar snapshot.';
  } finally {
    executandoSnapshot.value = false;
  }
};

const executarRegua = async () => {
  if (executandoRegua.value) return;
  limparAlertas();
  executandoRegua.value = true;
  try {
    const { data } = await window.axios.post(withBase('/api/atendente/vencimentos/notificar-regua'));
    if (!data?.success) {
      erro.value = data?.resultado?.erro || 'Falha ao executar regua.';
      return;
    }
    const r = data.resultado || {};
    sucesso.value = `Regua executada: ${r.enviados || 0} enviadas, ${r.ignoradas || 0} ja enviadas anteriormente, ${r.erros || 0} erros.`;
    await carregarDashboard();
  } catch (e) {
    erro.value = e?.response?.data?.resultado?.erro || e?.response?.data?.erro || 'Erro ao executar regua.';
  } finally {
    executandoRegua.value = false;
  }
};

const executarManualDia = async () => {
  if (executandoManual.value) return;
  const dia = Number(formManual.value.dia_vencimento || 0);
  if (!dia || dia < 1 || dia > 31) {
    erro.value = 'Informe um dia valido entre 1 e 31.';
    return;
  }

  limparAlertas();
  executandoManual.value = true;
  try {
    const { data } = await window.axios.post(withBase('/api/atendente/vencimentos/notificar-dia'), {
      dia_vencimento: dia,
    });
    if (!data?.success) {
      erro.value = data?.resultado?.erro || 'Falha no envio manual.';
      return;
    }
    const r = data.resultado || {};
    sucesso.value = `${r.mensagem || `Enviado com sucesso a todos os clientes do dia ${dia}.`} Total enviado: ${r.enviados || 0}.`;
    await carregarDashboard();
  } catch (e) {
    erro.value = e?.response?.data?.resultado?.erro || e?.response?.data?.erro || 'Erro ao enviar notificacao manual.';
  } finally {
    executandoManual.value = false;
  }
};

const normalizarCpf = (v) => String(v || '').replace(/\D+/g, '').slice(0, 11);

const formatarCpf = (cpf) => {
  const d = normalizarCpf(cpf);
  if (d.length !== 11) return d;
  return `${d.slice(0, 3)}.${d.slice(3, 6)}.${d.slice(6, 9)}-${d.slice(9)}`;
};

const formatarValor = (valor) => Number(valor || 0).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

const previsualizarCpf = async () => {
  if (prevendoCpf.value) return;
  limparAlertas();
  previewCpf.value = null;

  const cpf = normalizarCpf(formCpf.value.cpf);
  if (cpf.length !== 11) {
    erro.value = 'Informe um CPF valido com 11 digitos.';
    return;
  }

  prevendoCpf.value = true;
  try {
    const { data } = await window.axios.post(withBase('/api/atendente/vencimentos/prever-cpf'), { cpf });
    if (!data?.success) {
      erro.value = data?.resultado?.erro || 'Falha ao consultar CPF.';
      return;
    }
    previewCpf.value = data.resultado || null;
    sucesso.value = 'CPF validado com sucesso. Revise os dados e confirme o envio.';
  } catch (e) {
    erro.value = e?.response?.data?.resultado?.erro || e?.response?.data?.erro || 'Erro ao consultar CPF no SGP.';
  } finally {
    prevendoCpf.value = false;
  }
};

const enviarPorCpf = async () => {
  if (enviandoCpf.value) return;
  limparAlertas();

  const cpf = normalizarCpf(formCpf.value.cpf);
  if (cpf.length !== 11) {
    erro.value = 'Informe um CPF valido com 11 digitos.';
    return;
  }
  if (!previewCpf.value || String(previewCpf.value.cpf || '') !== cpf) {
    erro.value = 'Primeiro faça a pre-visualizacao do CPF.';
    return;
  }

  const p = previewCpf.value;
  const resumo = `Confirmar envio manual para ${p.cliente_nome}\nCPF: ${formatarCpf(p.cpf)}\nContrato: ${p.contrato_id}\nVencimento: ${p.data_vencimento}\nValor: R$ ${formatarValor(p.valor)}${p.ja_enviado_hoje ? '\n\nATENCAO: ja houve envio hoje para este CPF.' : ''}`;
  if (!window.confirm(resumo)) return;

  enviandoCpf.value = true;
  try {
    const { data } = await window.axios.post(withBase('/api/atendente/vencimentos/notificar-cpf'), {
      cpf,
      force: !!formCpf.value.force,
    });
    if (!data?.success) {
      erro.value = data?.resultado?.erro || 'Falha ao enviar notificacao por CPF.';
      return;
    }
    sucesso.value = data?.resultado?.mensagem || 'Notificacao enviada com sucesso para o CPF informado.';
    await carregarDashboard();
    await previsualizarCpf();
  } catch (e) {
    erro.value = e?.response?.data?.resultado?.erro || e?.response?.data?.erro || 'Erro ao enviar notificacao por CPF.';
  } finally {
    enviandoCpf.value = false;
  }
};

const enviarTestePorCpf = async () => {
  if (enviandoTesteCpf.value) return;
  limparAlertas();

  const cpf = normalizarCpf(formTesteCpf.value.cpf);
  const titulo = String(formTesteCpf.value.titulo || '').trim();
  const mensagem = String(formTesteCpf.value.mensagem || '').trim();

  if (cpf.length !== 11) {
    erro.value = 'Informe um CPF valido com 11 digitos para o teste.';
    return;
  }
  if (!titulo) {
    erro.value = 'Informe um titulo para a notificacao de teste.';
    return;
  }
  if (!mensagem) {
    erro.value = 'Informe uma mensagem para a notificacao de teste.';
    return;
  }

  const resumo = `Enviar teste agora para ${formatarCpf(cpf)}\n\nTitulo: ${titulo}\nMensagem: ${mensagem}\n\nEsse envio vai para o sininho e tenta entregar push imediatamente.`;
  if (!window.confirm(resumo)) return;

  enviandoTesteCpf.value = true;
  try {
    const { data } = await window.axios.post(withBase('/api/atendente/vencimentos/testar-cpf'), {
      cpf,
      titulo,
      mensagem,
      url: '/portal-cliente/painel-modern.php',
    });
    if (!data?.success) {
      erro.value = data?.resultado?.erro || 'Falha ao enviar notificacao de teste por CPF.';
      return;
    }
    const r = data.resultado || {};
    sucesso.value = `${r.mensagem || 'Notificacao de teste enviada.'} Push: ${r.push?.sent || 0} enviado(s), ${r.push?.failed || 0} falha(s).`;
    await carregarDashboard();
  } catch (e) {
    erro.value = e?.response?.data?.resultado?.erro || e?.response?.data?.erro || 'Erro ao enviar notificacao de teste por CPF.';
  } finally {
    enviandoTesteCpf.value = false;
  }
};

const formatarData = (valor) => {
  if (!valor) return '-';
  const d = new Date(valor);
  if (Number.isNaN(d.getTime())) return String(valor);
  return d.toLocaleString('pt-BR');
};

onMounted(() => {
  carregarDashboard();
});
</script>

<template>
  <Head title="Dashboard de Vencimentos - Admin" />

  <div class="min-h-screen bg-slate-100 p-4 md:p-8">
    <div class="max-w-6xl mx-auto space-y-4">
      <div class="bg-white rounded-2xl shadow-sm border border-slate-200 p-4 md:p-6">
        <div class="flex items-center justify-between gap-3 flex-wrap">
          <div>
            <h1 class="text-2xl font-extrabold text-slate-900">Automacao de Vencimentos</h1>
            <p class="text-sm text-slate-500">Painel administrativo de snapshots e disparos de notificacao</p>
          </div>
          <div class="flex items-center gap-2">
            <Link :href="withBase('/chat-atendente.php')" class="px-4 py-2 rounded-xl bg-slate-200 text-slate-700 font-semibold hover:bg-slate-300">
              Voltar ao chat
            </Link>
          </div>
        </div>
      </div>

      <div v-if="erro" class="bg-red-50 border border-red-200 text-red-700 rounded-xl px-4 py-3 text-sm">{{ erro }}</div>
      <div v-if="sucesso" class="bg-emerald-50 border border-emerald-200 text-emerald-700 rounded-xl px-4 py-3 text-sm font-semibold">{{ sucesso }}</div>

      <div v-if="!isAdmin" class="bg-amber-50 border border-amber-200 text-amber-700 rounded-xl px-4 py-3 text-sm">
        Acesso restrito ao administrador.
      </div>

      <template v-else>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
          <div class="bg-white rounded-2xl shadow-sm border border-slate-200 p-5">
            <p class="text-xs font-semibold text-slate-500 uppercase">Referencia</p>
            <p class="text-xl font-bold text-slate-900 mt-2">{{ dashboard.referencia_data || '-' }}</p>
          </div>
          <div class="bg-white rounded-2xl shadow-sm border border-slate-200 p-5">
            <p class="text-xs font-semibold text-slate-500 uppercase">Total de Registros</p>
            <p class="text-xl font-bold text-slate-900 mt-2">{{ dashboard.totais?.total_registros || 0 }}</p>
          </div>
          <div class="bg-white rounded-2xl shadow-sm border border-slate-200 p-5">
            <p class="text-xs font-semibold text-slate-500 uppercase">Total de Clientes</p>
            <p class="text-xl font-bold text-slate-900 mt-2">{{ dashboard.totais?.total_clientes || 0 }}</p>
          </div>
        </div>

        <div class="bg-white rounded-2xl shadow-sm border border-slate-200 p-4 md:p-5">
          <h2 class="text-lg font-bold text-slate-900 mb-2">Ajuste progressivo (SGP)</h2>
          <p class="text-sm text-slate-500 mb-3">O sistema ajusta automaticamente o limite de paginas por codigo com base no tempo do snapshot.</p>
          <div class="grid grid-cols-1 md:grid-cols-4 gap-3 text-sm">
            <div class="rounded-xl bg-slate-50 border border-slate-200 p-3">
              <p class="text-xs uppercase text-slate-500 font-semibold">Cap atual</p>
              <p class="text-xl font-bold text-slate-900">{{ dashboard.tuning?.max_pages_atual || 0 }}</p>
            </div>
            <div class="rounded-xl bg-slate-50 border border-slate-200 p-3">
              <p class="text-xs uppercase text-slate-500 font-semibold">Meta de tempo</p>
              <p class="text-xl font-bold text-slate-900">{{ dashboard.tuning?.target_ms || 0 }} ms</p>
            </div>
            <div class="rounded-xl bg-slate-50 border border-slate-200 p-3">
              <p class="text-xs uppercase text-slate-500 font-semibold">Ultima duracao</p>
              <p class="text-xl font-bold text-slate-900">{{ dashboard.tuning?.last_duration_ms || 0 }} ms</p>
            </div>
            <div class="rounded-xl bg-slate-50 border border-slate-200 p-3">
              <p class="text-xs uppercase text-slate-500 font-semibold">Ultimas paginas</p>
              <p class="text-xl font-bold text-slate-900">{{ dashboard.tuning?.last_paginas_lidas || 0 }}</p>
            </div>
          </div>
          <p class="text-xs text-slate-500 mt-3">
            Ultima fonte: <strong>{{ dashboard.tuning?.last_source || '-' }}</strong> |
            Ultima execucao: <strong>{{ dashboard.tuning?.last_run_at || '-' }}</strong> |
            Passo: <strong>{{ dashboard.tuning?.step || 0 }}</strong> |
            Limite maximo: <strong>{{ dashboard.tuning?.max_cap || 0 }}</strong>
          </p>
        </div>

        <div class="bg-white rounded-2xl shadow-sm border border-slate-200 p-4 md:p-5 space-y-3">
          <h2 class="text-lg font-bold text-slate-900">Acoes manuais (contingencia)</h2>
          <p class="text-sm text-slate-500">
            Use os botoes abaixo caso haja falha de rotina, indisponibilidade temporaria do SGP ou necessidade operacional.
          </p>

          <div class="flex flex-wrap gap-2">
            <button
              class="px-4 py-2 rounded-xl bg-blue-600 text-white font-semibold hover:bg-blue-700 disabled:opacity-60"
              :disabled="executandoSnapshot"
              @click="executarSnapshot"
            >
              {{ executandoSnapshot ? 'Executando snapshot...' : 'Executar snapshot agora' }}
            </button>

            <button
              class="px-4 py-2 rounded-xl bg-indigo-600 text-white font-semibold hover:bg-indigo-700 disabled:opacity-60"
              :disabled="executandoRegua"
              @click="executarRegua"
            >
              {{ executandoRegua ? 'Executando regua...' : 'Disparar regua (D-5, D-1, D0, D+1, D+3)' }}
            </button>
          </div>

          <div class="pt-2 border-t border-slate-100 flex flex-wrap items-end gap-2">
            <div>
              <label class="block text-xs font-semibold text-slate-500 uppercase mb-1">Envio manual por dia de vencimento</label>
              <input
                v-model="formManual.dia_vencimento"
                type="number"
                min="1"
                max="31"
                class="w-40 rounded-xl border border-slate-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500"
                placeholder="Ex: 05"
              >
            </div>
            <button
              class="px-4 py-2 rounded-xl bg-emerald-600 text-white font-semibold hover:bg-emerald-700 disabled:opacity-60"
              :disabled="executandoManual"
              @click="executarManualDia"
            >
              {{ executandoManual ? 'Enviando...' : 'Enviar manualmente para o dia X' }}
            </button>
          </div>

          <div class="pt-3 border-t border-slate-100 space-y-2">
            <label class="block text-xs font-semibold text-slate-500 uppercase">Envio manual por CPF (contingencia segura)</label>
            <div class="flex flex-wrap items-end gap-2">
              <div>
                <input
                  v-model="formCpf.cpf"
                  type="text"
                  maxlength="14"
                  class="w-52 rounded-xl border border-slate-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500"
                  placeholder="CPF (somente numeros)"
                  @input="formCpf.cpf = normalizarCpf(formCpf.cpf)"
                >
              </div>
              <label class="inline-flex items-center gap-2 text-sm text-slate-700 select-none">
                <input v-model="formCpf.force" type="checkbox" class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
                Forcar reenvio (se ja enviado hoje)
              </label>
              <button
                class="px-4 py-2 rounded-xl bg-slate-600 text-white font-semibold hover:bg-slate-700 disabled:opacity-60"
                :disabled="prevendoCpf"
                @click="previsualizarCpf"
              >
                {{ prevendoCpf ? 'Consultando...' : 'Pre-visualizar CPF' }}
              </button>
              <button
                class="px-4 py-2 rounded-xl bg-amber-600 text-white font-semibold hover:bg-amber-700 disabled:opacity-60"
                :disabled="enviandoCpf"
                @click="enviarPorCpf"
              >
                {{ enviandoCpf ? 'Enviando...' : 'Enviar para este CPF' }}
              </button>
            </div>

            <div v-if="previewCpf" class="rounded-xl border border-slate-200 bg-slate-50 p-3 text-sm text-slate-700">
              <p><strong>Cliente:</strong> {{ previewCpf.cliente_nome }}</p>
              <p><strong>CPF:</strong> {{ formatarCpf(previewCpf.cpf) }}</p>
              <p><strong>Contrato:</strong> {{ previewCpf.contrato_id }}</p>
              <p><strong>Vencimento selecionado:</strong> {{ previewCpf.data_vencimento }}</p>
              <p><strong>Valor:</strong> R$ {{ formatarValor(previewCpf.valor) }}</p>
              <p><strong>Marco:</strong> {{ previewCpf.marco }}</p>
              <p v-if="previewCpf.ja_enviado_hoje" class="text-amber-700 font-semibold mt-1">
                Aviso: ja existe envio manual hoje para este CPF.
              </p>
            </div>
          </div>

          <div class="pt-3 border-t border-slate-100 space-y-2">
            <label class="block text-xs font-semibold text-slate-500 uppercase">Teste imediato por CPF (sininho + push)</label>
            <p class="text-sm text-slate-500">
              Use este bloco para testar notificacoes na hora, sem depender de vencimento, boleto aberto ou dia especifico.
            </p>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-2">
              <input
                v-model="formTesteCpf.cpf"
                type="text"
                maxlength="14"
                class="rounded-xl border border-slate-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500"
                placeholder="CPF (somente numeros)"
                @input="formTesteCpf.cpf = normalizarCpf(formTesteCpf.cpf)"
              >
              <input
                v-model="formTesteCpf.titulo"
                type="text"
                maxlength="80"
                class="rounded-xl border border-slate-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500"
                placeholder="Titulo da notificacao"
              >
              <input
                v-model="formTesteCpf.mensagem"
                type="text"
                maxlength="180"
                class="rounded-xl border border-slate-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-blue-500"
                placeholder="Mensagem da notificacao"
              >
            </div>
            <div class="flex flex-wrap gap-2">
              <button
                class="px-4 py-2 rounded-xl bg-fuchsia-600 text-white font-semibold hover:bg-fuchsia-700 disabled:opacity-60"
                :disabled="enviandoTesteCpf"
                @click="enviarTestePorCpf"
              >
                {{ enviandoTesteCpf ? 'Enviando teste...' : 'Enviar teste agora' }}
              </button>
            </div>
          </div>
        </div>

        <div class="bg-white rounded-2xl shadow-sm border border-slate-200 p-4 md:p-5">
          <div class="flex items-center justify-between mb-3">
            <h2 class="text-lg font-bold text-slate-900">Clientes por dia de vencimento</h2>
            <button
              class="px-3 py-1.5 rounded-lg bg-slate-100 text-slate-700 text-sm font-semibold hover:bg-slate-200"
              :disabled="carregando"
              @click="carregarDashboard"
            >
              {{ carregando ? 'Atualizando...' : 'Atualizar' }}
            </button>
          </div>

          <div class="overflow-auto">
            <table class="min-w-full text-sm">
              <thead>
                <tr class="text-left border-b border-slate-200 text-slate-500 uppercase text-xs">
                  <th class="py-2 pr-4">Dia</th>
                  <th class="py-2 pr-4">Registros</th>
                  <th class="py-2 pr-4">Clientes</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="row in dashboard.por_dia || []" :key="row.dia_vencimento" class="border-b border-slate-100">
                  <td class="py-2 pr-4 font-semibold text-slate-900">{{ row.dia_vencimento }}</td>
                  <td class="py-2 pr-4 text-slate-700">{{ row.total_registros }}</td>
                  <td class="py-2 pr-4 text-slate-700">{{ row.total_clientes }}</td>
                </tr>
                <tr v-if="!(dashboard.por_dia || []).length">
                  <td colspan="3" class="py-6 text-center text-slate-400">Sem dados de snapshot ainda.</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <div class="bg-white rounded-2xl shadow-sm border border-slate-200 p-4 md:p-5">
          <h2 class="text-lg font-bold text-slate-900 mb-3">Ultimas execucoes</h2>
          <div class="overflow-auto">
            <table class="min-w-full text-sm">
              <thead>
                <tr class="text-left border-b border-slate-200 text-slate-500 uppercase text-xs">
                  <th class="py-2 pr-4">Job</th>
                  <th class="py-2 pr-4">Status</th>
                  <th class="py-2 pr-4">Referencia</th>
                  <th class="py-2 pr-4">Processados</th>
                  <th class="py-2 pr-4">Enviados</th>
                  <th class="py-2 pr-4">Erros</th>
                  <th class="py-2 pr-4">Quando</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="run in dashboard.ultimos_runs || []" :key="run.id" class="border-b border-slate-100">
                  <td class="py-2 pr-4 font-semibold text-slate-900">{{ run.job_name }}</td>
                  <td class="py-2 pr-4">
                    <span class="px-2 py-1 rounded-full text-xs font-bold"
                          :class="run.status === 'ok' ? 'bg-emerald-100 text-emerald-700' : 'bg-red-100 text-red-700'">
                      {{ run.status }}
                    </span>
                  </td>
                  <td class="py-2 pr-4 text-slate-700">{{ run.referencia_data || '-' }}</td>
                  <td class="py-2 pr-4 text-slate-700">{{ run.total_processados || 0 }}</td>
                  <td class="py-2 pr-4 text-slate-700">{{ run.total_enviados || 0 }}</td>
                  <td class="py-2 pr-4 text-slate-700">{{ run.total_erros || 0 }}</td>
                  <td class="py-2 pr-4 text-slate-700">{{ formatarData(run.started_at) }}</td>
                </tr>
                <tr v-if="!(dashboard.ultimos_runs || []).length">
                  <td colspan="7" class="py-6 text-center text-slate-400">Nenhuma execucao registrada ainda.</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </template>
    </div>
  </div>
</template>
