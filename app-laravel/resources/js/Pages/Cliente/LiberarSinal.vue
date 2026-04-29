<script setup>
import { Head } from '@inertiajs/vue3';
import { ref } from 'vue';
import ClientPageLayout from '../../Layouts/ClientPageLayout.vue';
import { usePortalPath } from '../../composables/usePortalPath';

const props = defineProps({
  historico: { type: Array, default: () => [] },
  podeLiberar: { type: Boolean, default: true },
  ultimaLiberacao: { type: Object, default: null },
});

const { withBase } = usePortalPath();
const carregando = ref(false);
const resultado = ref(null);

const formatarData = (data) => {
  if (!data) return '-';
  const d = new Date(String(data).replace(' ', 'T'));
  if (Number.isNaN(d.getTime())) return data;
  return d.toLocaleDateString('pt-BR');
};

const historicoRecente = () => {
  const base = Array.isArray(props.historico) ? props.historico : [];
  return [...base].slice(-3).reverse();
};

const solicitarLiberacao = async () => {
  if (!window.confirm('Deseja realmente solicitar a liberacao de confianca?')) return;

  carregando.value = true;
  try {
    const { data } = await window.axios.post(withBase('/api/cliente/liberar-sinal'));
    resultado.value = data;
  } catch (error) {
    resultado.value = error?.response?.data || {
      success: false,
      mensagem: 'Erro ao processar solicitacao. Tente novamente.',
    };
  } finally {
    carregando.value = false;
  }
};
</script>

<template>
  <Head title="Auto-liberacao" />
  <ClientPageLayout title="Auto-liberacao">
    <section class="bg-white rounded-3xl p-8 border border-slate-200 shadow-sm text-center">
      <div class="w-20 h-20 bg-blue-50 rounded-full flex items-center justify-center text-blue-600 mx-auto mb-6 shadow-lg shadow-blue-50">
        <i class="fas fa-rocket text-3xl" />
      </div>
      <h2 class="text-xl font-black text-slate-900">Liberacao de Confianca</h2>
      <p class="text-sm text-slate-500 mt-2 leading-relaxed">
        Sua internet foi bloqueada por falta de pagamento? Voce pode liberar seu sinal por 48 horas enquanto providencia o pagamento.
      </p>

      <div class="mt-8 p-4 bg-slate-50 rounded-2xl border border-slate-100 text-left">
        <h4 class="text-xs font-black text-slate-400 uppercase tracking-wider mb-3">Regras do Servico</h4>
        <ul class="text-xs text-slate-600 space-y-2">
          <li class="flex items-center gap-2"><i class="fas fa-check text-emerald-500" />Valido por 1 vez a cada 30 dias.</li>
          <li class="flex items-center gap-2"><i class="fas fa-check text-emerald-500" />Liberacao imediata apos a solicitacao.</li>
          <li class="flex items-center gap-2"><i class="fas fa-check text-emerald-500" />Duracao de 48 horas corridas.</li>
        </ul>
      </div>

      <div class="mt-8">
        <button
          v-if="podeLiberar"
          :disabled="carregando"
          class="w-full bg-blue-600 text-white py-4 rounded-2xl font-bold hover:bg-blue-700 transition-all shadow-lg shadow-blue-100 flex items-center justify-center gap-2 disabled:opacity-60"
          @click="solicitarLiberacao"
        >
          <i :class="carregando ? 'fas fa-spinner fa-spin' : 'fas fa-bolt'" />
          {{ carregando ? 'PROCESSANDO...' : 'LIBERAR MEU SINAL AGORA' }}
        </button>
        <div v-else class="bg-amber-50 text-amber-700 p-4 rounded-2xl text-sm font-medium border border-amber-100">
          <i class="fas fa-exclamation-triangle mb-2 text-xl block" />
          Voce ja utilizou sua liberacao este mes.
          <br>
          <span class="text-xs opacity-75">Ultima vez: {{ formatarData(ultimaLiberacao?.data) }}</span>
        </div>
      </div>

      <div v-if="resultado" class="mt-5 p-4 rounded-2xl border text-left" :class="resultado.success ? 'bg-emerald-50 text-emerald-700 border-emerald-100' : 'bg-red-50 text-red-700 border-red-100'">
        <h4 class="font-bold mb-1">{{ resultado.success ? 'Sucesso!' : 'Nao foi possivel liberar' }}</h4>
        <p class="text-sm whitespace-pre-line">{{ resultado.mensagem }}</p>
      </div>
    </section>

    <section v-if="historicoRecente().length" class="space-y-3">
      <h3 class="text-xs font-black text-slate-400 uppercase tracking-widest px-2">Historico Recente</h3>
      <article v-for="item in historicoRecente()" :key="`${item.data}-${item.protocolo}`" class="bg-white p-4 rounded-2xl border border-slate-200 flex justify-between items-center">
        <div>
          <p class="text-sm font-bold text-slate-900">Sinal Liberado</p>
          <p class="text-[10px] text-slate-500 uppercase font-bold">Protocolo: {{ item.protocolo }}</p>
        </div>
        <span class="text-xs font-medium text-slate-400">{{ formatarData(item.data) }}</span>
      </article>
    </section>
  </ClientPageLayout>
</template>
