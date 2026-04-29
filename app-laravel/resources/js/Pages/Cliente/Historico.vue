<script setup>
import { Head, Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { usePortalPath } from '../../composables/usePortalPath';

const props = defineProps({ historico: Object });
const { withBase } = usePortalPath();

const modalAberto = ref(false);
const atendimentoAtual = ref(null);

const clienteAtual = computed(() => {
  const base = props.historico && typeof props.historico === 'object' ? props.historico : {};
  const chave = Object.keys(base)[0];
  if (!chave) return null;
  const cliente = base[chave] || {};
  return {
    cpf: chave,
    nome: String(cliente?.cliente_nome || 'Cliente'),
    atendimentos: Array.isArray(cliente?.atendimentos) ? cliente.atendimentos : [],
  };
});

const atendimentosLista = computed(() => {
  const lista = Array.isArray(clienteAtual.value?.atendimentos) ? [...clienteAtual.value.atendimentos] : [];
  lista.sort((a, b) => new Date(b?.data_encerramento || b?.data_criacao || 0).getTime() - new Date(a?.data_encerramento || a?.data_criacao || 0).getTime());
  return lista;
});

const abrirAtendimento = (atendimento) => {
  atendimentoAtual.value = atendimento || null;
  modalAberto.value = Boolean(atendimentoAtual.value);
};

const fecharModal = () => {
  modalAberto.value = false;
  atendimentoAtual.value = null;
};

const formatarData = (valor) => {
  if (!valor) return '-';
  const data = new Date(valor);
  if (Number.isNaN(data.getTime())) return '-';
  return data.toLocaleString('pt-BR');
};

const formatarHora = (valor) => {
  if (!valor) return '--:--';
  const data = new Date(valor);
  if (Number.isNaN(data.getTime())) return '--:--';
  return data.toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' });
};

const mediaUrl = (url) => {
  const texto = String(url || '').trim();
  if (!texto) return '';
  if (/^https?:\/\//i.test(texto)) return texto;
  const limpo = texto.replace(/^\/+/, '');
  const match = limpo.match(/data\/uploads\/([^/]+)$/i);
  if (match?.[1]) {
    return withBase(`/arquivo-upload/${encodeURIComponent(match[1])}`);
  }
  return withBase('/' + limpo);
};

const isImageFile = (msg) => {
  const tipo = String(msg?.arquivo_tipo || '').toLowerCase();
  if (tipo) {
    return ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'svg'].includes(tipo);
  }
  return /\.(jpg|jpeg|png|gif|webp|bmp|svg)(\?|$)/i.test(String(msg?.arquivo_url || ''));
};
</script>

<template>
  <Head title="Meu Historico" />

  <div class="min-h-dvh bg-gradient-to-b from-blue-500 to-indigo-700 p-4 pb-24">
    <div class="max-w-lg mx-auto space-y-4">
      <Link :href="withBase('/painel-modern.php')" class="inline-flex items-center gap-2 bg-white text-blue-600 px-4 py-2 rounded-xl font-semibold shadow-sm">
        <i class="fas fa-arrow-left" />
        Voltar ao Painel
      </Link>

      <section class="bg-white rounded-3xl p-6 shadow-sm">
        <h1 class="text-4xl sm:text-3xl font-black text-slate-900 flex items-center gap-3">
          <i class="fas fa-comments text-slate-800" />
          Meu Historico de Atendimento
        </h1>
        <p class="text-sm text-slate-500 mt-2">Visualize todas as conversas anteriores com nosso suporte.</p>
      </section>

      <section class="bg-white rounded-3xl p-8 text-center shadow-sm" v-if="!Object.keys(historico || {}).length || !clienteAtual">
        <div class="w-20 h-20 mx-auto rounded-2xl bg-purple-100 text-purple-400 flex items-center justify-center text-4xl mb-4">
          <i class="fas fa-inbox" />
        </div>
        <h2 class="text-3xl sm:text-2xl font-black text-slate-900">Nenhum historico encontrado</h2>
        <p class="text-sm text-slate-500 mt-2">Voce ainda nao possui atendimentos encerrados</p>
      </section>

      <section v-else class="space-y-3">
        <article class="bg-white rounded-3xl p-5 shadow-sm">
          <h3 class="text-lg font-bold text-slate-900">{{ clienteAtual.nome }}</h3>
          <p class="text-xs text-slate-500 mt-1">CPF: {{ clienteAtual.cpf }} | Atendimentos: {{ atendimentosLista.length }}</p>

          <div class="mt-3 space-y-2" v-if="atendimentosLista.length">
            <button
              v-for="a in atendimentosLista"
              :key="a.id || a.chamado_id"
              type="button"
              class="w-full text-left bg-slate-50 border border-slate-200 rounded-xl p-3 hover:border-blue-400 hover:bg-blue-50 transition-colors"
              @click="abrirAtendimento(a)"
            >
              <p class="text-sm font-semibold text-slate-900">{{ a.tipo }} - {{ a.chamado_id }}</p>
              <p class="text-xs text-slate-500 mt-1">{{ a.descricao_inicial || 'Sem descricao' }}</p>
              <p class="text-[11px] text-slate-400 mt-1">{{ formatarData(a.data_encerramento || a.data_criacao) }}</p>
            </button>
          </div>
        </article>
      </section>
    </div>

    <nav class="fixed bottom-0 left-0 right-0 bg-white/90 backdrop-blur border-t border-slate-200 px-6 py-3 z-40">
      <div class="max-w-lg mx-auto flex justify-between items-center">
        <Link :href="withBase('/painel-modern.php')" class="flex flex-col items-center gap-1 text-slate-400 hover:text-blue-600 transition-colors">
          <i class="fas fa-home text-xl" />
          <span class="text-[10px] font-bold uppercase">Inicio</span>
        </Link>
        <Link :href="withBase('/minhas-faturas.php')" class="flex flex-col items-center gap-1 text-slate-400 hover:text-blue-600 transition-colors">
          <i class="fas fa-file-invoice-dollar text-xl" />
          <span class="text-[10px] font-bold uppercase">Faturas</span>
        </Link>
        <Link :href="withBase('/abrir-chamado.php')" class="flex flex-col items-center gap-1 text-slate-400 hover:text-blue-600 transition-colors">
          <i class="fas fa-comment-dots text-xl" />
          <span class="text-[10px] font-bold uppercase">Suporte</span>
        </Link>
        <Link :href="withBase('/meus-dados.php')" class="flex flex-col items-center gap-1 text-slate-400 hover:text-blue-600 transition-colors">
          <i class="fas fa-user-circle text-xl" />
          <span class="text-[10px] font-bold uppercase">Dados</span>
        </Link>
      </div>
    </nav>

    <div v-if="modalAberto && atendimentoAtual" class="fixed inset-0 z-50 bg-black/60 flex items-center justify-center p-4" @click.self="fecharModal">
      <div class="bg-white w-full max-w-lg max-h-[85vh] rounded-3xl shadow-2xl overflow-hidden flex flex-col">
        <header class="bg-gradient-to-r from-blue-600 to-indigo-600 text-white p-4 flex items-start justify-between">
          <div>
            <h3 class="text-base font-bold">Atendimento {{ atendimentoAtual.chamado_id }}</h3>
            <p class="text-xs opacity-90 mt-1">{{ atendimentoAtual.tipo }} • {{ formatarData(atendimentoAtual.data_encerramento || atendimentoAtual.data_criacao) }}</p>
          </div>
          <button type="button" class="w-8 h-8 rounded-full bg-white/20" @click="fecharModal">
            <i class="fas fa-times" />
          </button>
        </header>

        <main class="flex-1 overflow-y-auto p-4 space-y-3 bg-slate-50">
          <div class="bg-white rounded-2xl p-3 border border-slate-200">
            <p class="text-[11px] uppercase font-bold text-slate-400">Descricao inicial</p>
            <p class="text-sm text-slate-800 mt-1">{{ atendimentoAtual.descricao_inicial || '-' }}</p>
          </div>

          <div
            v-for="msg in (atendimentoAtual.mensagens || [])"
            :key="msg.id"
            class="flex"
            :class="msg.remetente === 'cliente' ? 'justify-start' : 'justify-end'"
          >
            <div class="max-w-[85%] rounded-2xl px-3 py-2"
                 :class="msg.remetente === 'cliente' ? 'bg-white border border-slate-200 text-slate-900' : 'bg-blue-600 text-white'">
              <p class="text-[11px] font-bold opacity-80">{{ msg.remetente_nome || msg.remetente }}</p>
              <p v-if="msg.apagada" class="text-sm mt-1 italic opacity-80">Mensagem apagada</p>
              <template v-else-if="msg.tipo === 'arquivo' && msg.arquivo_url">
                <img
                  v-if="isImageFile(msg)"
                  :src="mediaUrl(msg.arquivo_url)"
                  alt="Arquivo"
                  class="mt-1 max-w-full max-h-56 rounded-xl border border-white/20"
                >
                <a v-else :href="mediaUrl(msg.arquivo_url)" target="_blank" class="text-xs underline mt-1 inline-block">
                  Abrir anexo
                </a>
              </template>
              <p v-else class="text-sm mt-1 whitespace-pre-wrap">{{ msg.mensagem || '' }}</p>
              <p class="text-[10px] opacity-70 mt-1 text-right">{{ formatarHora(msg.data_envio) }}</p>
            </div>
          </div>
        </main>
      </div>
    </div>
  </div>
</template>
