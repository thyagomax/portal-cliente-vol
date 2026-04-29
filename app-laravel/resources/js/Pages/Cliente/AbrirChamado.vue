<script setup>
import { Head, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import { usePortalPath } from '../../composables/usePortalPath';
import ClientPageLayout from '../../Layouts/ClientPageLayout.vue';

const tipos = [
  { nome: 'Lentidao', label: 'Lentidao', icon: 'fa-gauge-high' },
  { nome: 'Sem Conexao', label: 'Sem Sinal', icon: 'fa-wifi' },
  { nome: 'Financeiro', label: 'Financeiro', icon: 'fa-file-invoice-dollar' },
  { nome: 'Outros', label: 'Outros', icon: 'fa-ellipsis' },
];
const tipo = ref('Outros');
const descricao = ref('');
const loading = ref(false);
const erro = ref('');
const { withBase } = usePortalPath();

const abrir = async () => {
  erro.value = '';
  if (!descricao.value.trim()) {
    erro.value = 'Descreva seu problema.';
    return;
  }

  loading.value = true;
  try {
    const { data } = await window.axios.post(withBase('/api/cliente/chamados'), {
      tipo: tipo.value,
      descricao: descricao.value,
    });

    if (data?.success && data?.chamado_id) {
      router.visit(withBase(`/chat-cliente.php?chamado_id=${encodeURIComponent(data.chamado_id)}`));
      return;
    }

    erro.value = data?.erro || 'Nao foi possivel abrir o chamado.';
  } catch (e) {
    erro.value = e?.response?.data?.erro || 'Falha ao abrir chamado.';
  } finally {
    loading.value = false;
  }
};
</script>

<template>
  <Head title="Suporte Tecnico" />
  <ClientPageLayout title="Suporte Tecnico">
    <section class="panel-card p-6 space-y-5">
      <div>
        <h2 class="text-3xl sm:text-xl font-black">Como podemos ajudar?</h2>
        <p class="text-sm text-slate-500 mt-1">Selecione o motivo do seu contato e descreva o problema.</p>
      </div>

      <div>
        <label class="text-xs font-bold text-slate-400 uppercase tracking-wider mb-3 block">Motivo do Atendimento</label>
        <div class="grid grid-cols-2 gap-3">
          <button
            v-for="item in tipos"
            :key="item.nome"
            type="button"
            class="rounded-2xl border p-4 text-sm font-bold flex flex-col items-center gap-2 justify-center"
            :class="tipo === item.nome ? 'border-blue-600 bg-blue-50 text-blue-700' : 'border-slate-200 text-slate-500 bg-white'"
            @click="tipo = item.nome"
          >
            <i class="fas text-lg" :class="item.icon" />
            {{ item.label }}
          </button>
        </div>
      </div>

      <div>
        <label for="descricao" class="text-xs font-bold text-slate-400 uppercase tracking-wider mb-3 block">Descricao do Problema</label>
        <textarea
          id="descricao"
          v-model="descricao"
          class="w-full rounded-2xl border border-slate-300 p-4 min-h-28 bg-slate-50"
          placeholder="Conte-nos o que esta acontecendo..."
        />
      </div>

      <p v-if="erro" class="text-sm text-red-600">{{ erro }}</p>

      <button class="w-full bg-blue-600 text-white py-4 rounded-2xl font-bold hover:bg-blue-700 transition-all shadow-lg shadow-blue-100 flex items-center justify-center gap-2" :disabled="loading" @click="abrir">
        <i class="fas fa-paper-plane" />
        {{ loading ? 'INICIANDO...' : 'INICIAR ATENDIMENTO' }}
      </button>
    </section>

    <section class="bg-blue-50 p-6 rounded-3xl border border-blue-100 flex items-start gap-4">
      <div class="w-10 h-10 bg-blue-600 rounded-xl flex items-center justify-center text-white shrink-0">
        <i class="fas fa-info-circle" />
      </div>
      <div>
        <h4 class="text-sm font-bold text-blue-900">Atendimento Humanizado</h4>
        <p class="text-xs text-blue-700 mt-1 leading-relaxed">Apos abrir o chamado, voce sera direcionado para o nosso chat onde um atendente ira te auxiliar em tempo real.</p>
      </div>
    </section>
  </ClientPageLayout>
</template>
