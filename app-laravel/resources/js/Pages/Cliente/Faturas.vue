<script setup>
import { Head } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import ClientPageLayout from '../../Layouts/ClientPageLayout.vue';
import { usePortalPath } from '../../composables/usePortalPath';

const props = defineProps({ faturas: Array, contratos: Array });
const { withBase } = usePortalPath();
const contratoAtivo = ref((props.contratos && props.contratos[0]) ? props.contratos[0].id : '');

const aplicarContrato = () => {
  window.location.href = withBase(`/minhas-faturas.php?contrato_id=${encodeURIComponent(contratoAtivo.value)}`);
};

const itens = computed(() => (props.faturas || []).map((f) => {
  const hoje = new Date();
  const hojeZero = new Date(hoje.getFullYear(), hoje.getMonth(), hoje.getDate());
  const venc = f.vencimento ? new Date(`${f.vencimento}T00:00:00`) : null;
  const vencida = venc ? venc < hojeZero : false;
  const diasRestantes = venc ? Math.ceil((venc.getTime() - hojeZero.getTime()) / (24 * 60 * 60 * 1000)) : null;

  let statusLabel = 'A vencer';
  let statusClass = 'bg-blue-50 text-blue-600';
  if (vencida) {
    statusLabel = 'Vencida';
    statusClass = 'bg-red-50 text-red-600';
  } else if (typeof diasRestantes === 'number' && diasRestantes <= 5) {
    statusLabel = `Vence em ${diasRestantes} dias`;
    statusClass = 'bg-amber-50 text-amber-600';
  }

  return { ...f, vencida, statusLabel, statusClass };
}));

const formatarData = (data) => {
  if (!data) return '-';
  const d = new Date(`${data}T00:00:00`);
  if (Number.isNaN(d.getTime())) return data;
  return d.toLocaleDateString('pt-BR');
};

const valorSemPrefixo = (valor) => Number(valor || 0).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

const copiarPix = async (codigo) => {
  try {
    await navigator.clipboard.writeText(codigo);
    window.alert('Codigo copiado com sucesso!');
  } catch {
    window.alert('Erro ao copiar codigo.');
  }
};
</script>

<template>
  <Head title="Minhas Faturas" />
  <ClientPageLayout title="Minhas Faturas">
    <section class="panel-card p-4" v-if="(contratos || []).length > 1">
      <label class="text-xs font-bold text-slate-400 uppercase tracking-wider mb-3 block">Filtrar por Contrato</label>
      <div class="flex gap-2">
        <select v-model="contratoAtivo" class="flex-grow bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-sm font-medium focus:outline-none focus:ring-2 focus:ring-blue-500">
          <option v-for="c in contratos" :key="c.id" :value="c.id">ID: {{ c.id }} - {{ c.plano }}</option>
        </select>
        <button class="bg-slate-900 text-white px-4 py-2 rounded-xl text-sm font-bold" @click="aplicarContrato">OK</button>
      </div>
    </section>

    <section class="space-y-4" v-if="itens.length">
      <article v-for="f in itens" :key="f.id" class="bg-white rounded-3xl p-5 border border-slate-200 shadow-sm hover:border-blue-500 transition-all">
        <div class="flex justify-between items-start mb-4 gap-3">
          <div>
            <h3 class="font-bold text-slate-900">{{ f.descricao || 'Mensalidade Internet' }}</h3>
            <p class="text-xs text-slate-500 mt-1">Vencimento: {{ formatarData(f.vencimento) }}</p>
          </div>
          <span class="text-[10px] font-black uppercase px-3 py-1 rounded-full" :class="f.statusClass">{{ f.statusLabel }}</span>
        </div>

        <div class="flex items-baseline gap-1 mb-5">
          <span class="text-slate-400 text-xs font-medium">R$</span>
          <span class="text-4xl sm:text-2xl font-black text-slate-900">{{ valorSemPrefixo(f.valor) }}</span>
        </div>

        <div class="grid grid-cols-2 gap-3">
          <a v-if="f.link" :href="f.link" target="_blank" rel="noopener noreferrer" class="col-span-2 flex items-center justify-center gap-2 bg-slate-50 text-slate-700 py-3 rounded-xl text-xs font-bold hover:bg-slate-100 transition-all border border-slate-100">
            <i class="fas fa-file-pdf" />
            PDF
          </a>
          <button v-else disabled class="col-span-2 flex items-center justify-center gap-2 bg-slate-50 text-slate-400 py-3 rounded-xl text-xs font-bold border border-slate-100 opacity-50 cursor-not-allowed">
            <i class="fas fa-file-pdf" />
            PDF
          </button>

          <button v-if="f.codigoPix" class="flex flex-col items-center justify-center gap-1 bg-emerald-50 text-emerald-600 py-3 rounded-xl text-xs font-bold text-center leading-tight hover:bg-emerald-100 transition-all border border-emerald-100" :class="!f.codigoBarras ? 'col-span-2' : ''" @click="copiarPix(f.codigoPix)">
            <i class="fas fa-copy" />
            Copiar PIX
          </button>
          <button v-else disabled class="flex flex-col items-center justify-center gap-1 bg-slate-50 text-slate-400 py-3 rounded-xl text-xs font-bold text-center leading-tight border border-slate-100 opacity-50 cursor-not-allowed" :class="!f.codigoBarras ? 'col-span-2' : ''">
            <i class="fas fa-copy" />
            PIX
          </button>

          <button v-if="f.codigoBarras" class="flex flex-col items-center justify-center gap-1 bg-amber-50 text-amber-700 py-3 rounded-xl text-xs font-bold text-center leading-tight hover:bg-amber-100 transition-all border border-amber-100" @click="copiarPix(f.codigoBarras)">
            <i class="fas fa-barcode" />
            Codigo de Barras
          </button>
        </div>
      </article>
    </section>

    <section v-else class="bg-white rounded-3xl p-12 text-center border border-slate-200 shadow-sm">
      <div class="w-20 h-20 bg-slate-50 rounded-full flex items-center justify-center text-slate-300 mx-auto mb-4">
        <i class="fas fa-file-invoice text-3xl" />
      </div>
      <h3 class="text-lg font-bold text-slate-900">Nenhuma fatura</h3>
      <p class="text-sm text-slate-500 mt-1">Voce nao possui faturas em aberto no momento.</p>
    </section>
  </ClientPageLayout>
</template>
