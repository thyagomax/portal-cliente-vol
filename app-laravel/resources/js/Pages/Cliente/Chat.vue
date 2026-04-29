<script setup>
import { Head, router } from '@inertiajs/vue3';
import { nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import { usePortalPath } from '../../composables/usePortalPath';

const props = defineProps({ mensagens: Array, chamadoId: String });

const mensagens = ref(props.mensagens || []);
const chamadoIdAtual = ref(String(props.chamadoId || ''));
const texto = ref('');
const arquivo = ref(null);
const anexandoArquivo = ref(false);
const enviando = ref(false);
const erro = ref('');
const toast = ref('');
const { withBase } = usePortalPath();
let timer = null;
let toastTimer = null;
const mensagensEl = ref(null);
const imageModalAberto = ref(false);
const imageModalUrl = ref('');
const arquivoPreviewUrl = ref('');
const imagensCarregadas = ref({});
const imagensErro = ref({});
const outroDigitando = ref(false);
const outroDigitandoNome = ref('Atendente');
let typingStopTimer = null;
let typingLastSentAt = 0;

const rolarParaFim = async () => {
  await nextTick();
  const el = mensagensEl.value;
  if (!el) return;
  el.scrollTop = el.scrollHeight;
};

const limparEVoltarPainel = () => {
  mensagens.value = [];
  chamadoIdAtual.value = '';
  outroDigitando.value = false;
  router.visit(withBase('/painel-modern.php'));
};

const sincronizarChamadoAtual = async () => {
  try {
    const { data } = await window.axios.get(withBase('/api/cliente/chamado-aberto'), {
      params: { t: Date.now() },
      headers: { 'Cache-Control': 'no-cache' },
    });
    const id = String(data?.chamado_id || '');
    if (id && id !== chamadoIdAtual.value) {
      chamadoIdAtual.value = id;
      mensagens.value = [];
      await carregar();
    }
    if (!id) {
      if (chamadoIdAtual.value) {
        limparEVoltarPainel();
        return;
      }
      chamadoIdAtual.value = '';
    }
  } catch {
    // noop
  }
};

const carregar = async () => {
  if (!chamadoIdAtual.value) {
    await sincronizarChamadoAtual();
    if (!chamadoIdAtual.value) return;
  }
  try {
    const { data } = await window.axios.get(withBase(`/api/chamados/${encodeURIComponent(chamadoIdAtual.value)}/mensagens`), {
      params: { t: Date.now() },
      headers: { 'Cache-Control': 'no-cache' },
    });
    if (data?.success) {
      mensagens.value = data.mensagens || [];
      await carregarStatusDigitando();
      await rolarParaFim();
    }
  } catch (e) {
    const status = Number(e?.response?.status || 0);
    if (status === 401 || status === 403 || status === 404) {
      await sincronizarChamadoAtual();
      if (!chamadoIdAtual.value) {
        limparEVoltarPainel();
      }
    }
  }
};

const notificarDigitando = async (digitando = true) => {
  if (!chamadoIdAtual.value) return;
  try {
    await window.axios.post(withBase(`/api/chamados/${encodeURIComponent(chamadoIdAtual.value)}/digitando`), {
      origem: 'cliente',
      digitando,
    });
  } catch {
    // noop
  }
};

const onDigitacaoLocal = () => {
  const agora = Date.now();
  if (agora - typingLastSentAt > 1200) {
    typingLastSentAt = agora;
    notificarDigitando(true);
  }
  if (typingStopTimer) {
    clearTimeout(typingStopTimer);
  }
  typingStopTimer = setTimeout(() => {
    notificarDigitando(false);
  }, 1800);
};

const carregarStatusDigitando = async () => {
  if (!chamadoIdAtual.value) {
    outroDigitando.value = false;
    return;
  }
  try {
    const { data } = await window.axios.get(withBase(`/api/chamados/${encodeURIComponent(chamadoIdAtual.value)}/digitando`), {
      params: { origem: 'cliente', t: Date.now() },
      headers: { 'Cache-Control': 'no-cache' },
    });
    outroDigitando.value = Boolean(data?.digitando);
    outroDigitandoNome.value = String(data?.nome || 'Atendente');
  } catch {
    outroDigitando.value = false;
  }
};

const enviar = async () => {
  if (!chamadoIdAtual.value || (!texto.value.trim() && !arquivo.value)) return;

  enviando.value = true;
  anexandoArquivo.value = Boolean(arquivo.value);
  erro.value = '';
  try {
    const payload = new FormData();
    payload.append('mensagem', texto.value);
    if (arquivo.value) payload.append('arquivo', arquivo.value);
    payload.append('origem', 'cliente');

    const { data } = await window.axios.post(withBase(`/api/chamados/${encodeURIComponent(chamadoIdAtual.value)}/mensagens`), payload);
    if (data?.success) {
      texto.value = '';
      arquivo.value = null;
      await notificarDigitando(false);
      if (arquivoPreviewUrl.value) {
        URL.revokeObjectURL(arquivoPreviewUrl.value);
      }
      arquivoPreviewUrl.value = '';
      await carregar();
    } else {
      erro.value = data?.erro || 'Erro ao enviar.';
    }
  } catch (e) {
    erro.value = e?.response?.data?.erro || 'Falha ao enviar mensagem.';
  } finally {
    enviando.value = false;
    anexandoArquivo.value = false;
  }
};

const onArquivo = (event) => {
  if (arquivoPreviewUrl.value) {
    URL.revokeObjectURL(arquivoPreviewUrl.value);
    arquivoPreviewUrl.value = '';
  }
  arquivo.value = event.target.files?.[0] || null;
  if (arquivo.value && String(arquivo.value.type || '').startsWith('image/')) {
    arquivoPreviewUrl.value = URL.createObjectURL(arquivo.value);
  }
};

const excluirMensagem = async (id) => {
  if (!id) return;
  if (!window.confirm('Deseja excluir esta mensagem?')) return;
  try {
    const { data } = await window.axios.delete(withBase(`/api/mensagens/${encodeURIComponent(id)}`), {
      data: { origem: 'cliente' },
    });
    if (data?.success) await carregar();
    else erro.value = data?.erro || 'Nao foi possivel apagar.';
  } catch {
    erro.value = 'Nao foi possivel apagar mensagem.';
  }
};

const copiarTexto = async (valor) => {
  const textoCopiar = String(valor || '').trim();
  if (!textoCopiar) return;
  try {
    await navigator.clipboard.writeText(textoCopiar);
    toast.value = 'Codigo PIX copiado com sucesso.';
    if (toastTimer) clearTimeout(toastTimer);
    toastTimer = setTimeout(() => {
      toast.value = '';
    }, 2200);
  } catch {
    erro.value = 'Nao foi possivel copiar.';
  }
};

const abrirLink = (url) => {
  const destino = String(url || '').trim();
  if (!destino) return;
  window.open(destino, '_blank', 'noopener,noreferrer');
};

const acaoBotao = (msg) => {
  const tipo = String(msg?.comando_tipo || '');
  if (tipo === 'pix') {
    copiarTexto(msg?.comando_url || '');
    return;
  }

  const alvo = String(msg?.comando_url || '').trim();
  if (/^https?:\/\//i.test(alvo)) {
    abrirLink(alvo);
    return;
  }
  copiarTexto(alvo);
};

const labelBotao = (msg) => {
  const tipo = String(msg?.comando_tipo || '');
  if (tipo === 'pix') return 'Copiar Codigo PIX';
  if (tipo === 'boleto') {
    const alvo = String(msg?.comando_url || '');
    return /^https?:\/\//i.test(alvo) ? 'Visualizar Boleto' : 'Copiar Codigo de Barras';
  }
  return String(msg?.comando_texto || 'Abrir');
};

const classeBotao = (msg) => {
  const tipo = String(msg?.comando_tipo || '');
  if (tipo === 'pix') {
    return 'mt-2 inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 border border-emerald-500 text-white font-semibold text-sm';
  }
  return 'mt-2 inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-white/20 hover:bg-white/30 border border-white/30 text-white font-semibold text-sm';
};

const arquivoHref = (url) => {
  const valor = String(url || '').replace(/^\/+/, '');
  const match = valor.match(/data\/uploads\/([^/]+)$/i);
  if (match?.[1]) {
    return withBase(`/arquivo-upload/${encodeURIComponent(match[1])}`);
  }
  return withBase('/' + valor);
};

const ehImagem = (url) => /\.(jpg|jpeg|png|gif|webp|bmp|svg)(\?|$)/i.test(String(url || ''));
const ehPdf = (url) => /\.(pdf)(\?|$)/i.test(String(url || ''));
const arquivoSelecionadoEhImagem = () => Boolean(arquivo.value && String(arquivo.value.type || '').startsWith('image/'));

const marcarImagemCarregada = (id) => {
  imagensCarregadas.value = { ...imagensCarregadas.value, [id]: true };
  if (imagensErro.value[id]) {
    const cp = { ...imagensErro.value };
    delete cp[id];
    imagensErro.value = cp;
  }
};

const marcarImagemErro = (id) => {
  imagensErro.value = { ...imagensErro.value, [id]: true };
};

const abrirImagemModal = (url) => {
  imageModalUrl.value = String(url || '');
  imageModalAberto.value = Boolean(imageModalUrl.value);
};

const fecharImagemModal = () => {
  imageModalAberto.value = false;
  imageModalUrl.value = '';
};

onMounted(async () => {
  await sincronizarChamadoAtual();
  await carregar();
  timer = setInterval(carregar, 4000);
});

watch(() => mensagens.value.length, async () => {
  await rolarParaFim();
});

onUnmounted(() => {
  notificarDigitando(false);
  if (timer) clearInterval(timer);
  if (toastTimer) clearTimeout(toastTimer);
  if (typingStopTimer) clearTimeout(typingStopTimer);
  if (arquivoPreviewUrl.value) {
    URL.revokeObjectURL(arquivoPreviewUrl.value);
  }
});
</script>

<template>
  <Head title="Chat Cliente" />

  <div class="bg-slate-100 fixed inset-0 flex flex-col">
    <header class="bg-white border-b border-slate-200 z-30 shadow-sm">
      <div class="max-w-lg mx-auto px-4 h-16 flex items-center gap-4">
        <button type="button" class="text-slate-400 hover:text-blue-600 transition-colors" @click="router.visit(withBase('/painel-modern.php'))">
          <i class="fas fa-arrow-left text-lg" />
        </button>
        <div class="flex items-center gap-3 flex-1">
          <div class="w-10 h-10 bg-emerald-500 rounded-full flex items-center justify-center text-white shadow-lg shadow-emerald-100">
            <i class="fas fa-headset" />
          </div>
          <div>
            <h1 class="text-sm font-bold text-slate-900">Suporte Online</h1>
            <div class="flex items-center gap-1.5">
              <span class="w-2 h-2 bg-emerald-500 rounded-full animate-pulse" />
              <span class="text-[10px] text-slate-500 font-bold uppercase tracking-wider">Atendimento Ativo</span>
            </div>
            <div v-if="outroDigitando" class="mt-1 inline-flex items-center gap-1.5 rounded-full bg-indigo-50 px-2 py-0.5 text-[10px] font-bold text-indigo-600">
              <i class="fas fa-ellipsis-h" />
              {{ outroDigitandoNome }} digitando...
            </div>
          </div>
        </div>
      </div>
    </header>

    <main ref="mensagensEl" class="max-w-lg mx-auto w-full p-4 space-y-4 overflow-y-auto flex-1">
      <div class="bg-blue-50 border border-blue-100 p-4 rounded-2xl">
        <p class="text-xs text-blue-700 leading-relaxed">
          <span class="font-bold">Protocolo:</span> {{ chamadoIdAtual || '---' }}<br>
          Aguarde um momento, um atendente entrara na conversa em breve.
        </p>
      </div>

      <div class="space-y-3">
        <div v-for="m in mensagens" :key="m.id" class="flex" :class="m.remetente === 'cliente' ? 'justify-end' : 'justify-start'">
          <div class="max-w-[85%] flex items-center gap-2" :class="m.remetente === 'cliente' ? 'flex-row-reverse' : ''">
            <button v-if="m.remetente === 'cliente'" class="w-6 h-6 rounded-full bg-red-100 text-red-500 text-[11px]" @click="excluirMensagem(m.id)">
              <i class="fas fa-trash" />
            </button>
            <div :class="m.remetente === 'cliente' ? 'chat-bubble-client' : 'chat-bubble-agent'">
              <p class="text-[11px] font-bold opacity-80">{{ m.remetente_nome || m.remetente }}</p>
              <p v-if="m.apagada" class="text-sm mt-1 opacity-90 italic flex items-center gap-1.5">
                <i class="fas fa-ban" />
                Mensagem apagada
              </p>
              <template v-else>
                <p
                  v-if="!(m.tipo === 'arquivo' && m.arquivo_nome && (!m.mensagem || m.mensagem === 'Arquivo enviado'))"
                  class="text-sm mt-1 whitespace-pre-wrap"
                >
                  {{ m.mensagem || '' }}
                </p>
                <template v-if="m.tipo === 'arquivo' && m.arquivo_url">
                  <div class="mt-1 inline-flex max-w-full items-center gap-2 rounded-lg bg-white/20 px-2.5 py-1 text-xs font-semibold">
                    <i class="fas" :class="ehPdf(m.arquivo_url) ? 'fa-file-pdf' : 'fa-paperclip'" />
                    <span class="truncate">{{ m.arquivo_nome || 'Arquivo enviado' }}</span>
                  </div>
                  <div v-if="ehImagem(m.arquivo_url)" class="relative mt-2 w-full max-w-[220px]">
                    <img
                      :src="arquivoHref(m.arquivo_url)"
                      alt="Imagem enviada"
                      class="w-full rounded-xl border border-white/20 cursor-pointer"
                      @click="abrirImagemModal(arquivoHref(m.arquivo_url))"
                      @load="marcarImagemCarregada(m.id)"
                      @error="marcarImagemErro(m.id)"
                    >
                    <div v-if="!imagensCarregadas[m.id] && !imagensErro[m.id]" class="absolute inset-0 rounded-xl bg-black/40 text-white text-xs flex items-center justify-center gap-2">
                      <i class="fas fa-spinner fa-spin" />
                      Carregando imagem...
                    </div>
                    <div v-if="imagensErro[m.id]" class="absolute inset-0 rounded-xl bg-red-900/70 text-white text-xs flex items-center justify-center">
                      Falha ao carregar
                    </div>
                  </div>
                  <a
                    v-else-if="ehPdf(m.arquivo_url)"
                    :href="arquivoHref(m.arquivo_url)"
                    class="text-xs underline mt-1 inline-block"
                    target="_blank"
                  >
                    Abrir PDF
                  </a>
                  <a
                    v-else
                    :href="arquivoHref(m.arquivo_url)"
                    class="text-xs underline mt-1 inline-block"
                    target="_blank"
                  >
                    Abrir anexo
                  </a>
                </template>
                <button
                  v-if="m.tipo === 'botao'"
                  type="button"
                  :class="classeBotao(m)"
                  @click="acaoBotao(m)"
                >
                  <i class="fas" :class="m.comando_tipo === 'pix' ? 'fa-qrcode' : 'fa-barcode'" />
                  {{ labelBotao(m) }}
                </button>
              </template>
            </div>
          </div>
        </div>
      </div>
    </main>

    <footer class="border-t border-slate-200 p-4 bg-white">
      <div class="max-w-lg mx-auto">
        <div v-if="arquivo" class="mb-2 rounded-xl border border-blue-200 bg-blue-50 px-3 py-2 text-xs text-blue-800 flex items-center justify-between gap-2">
          <div class="flex items-center gap-2 min-w-0">
            <i class="fas" :class="arquivoSelecionadoEhImagem() ? 'fa-image' : 'fa-file-pdf'" />
            <span class="truncate">{{ arquivo.name }}</span>
            <span v-if="anexandoArquivo" class="inline-flex items-center gap-1 text-blue-700">
              <i class="fas fa-spinner fa-spin" />
              Anexando...
            </span>
          </div>
          <button type="button" class="text-blue-700/80" :disabled="enviando" @click="arquivo = null; if (arquivoPreviewUrl) { URL.revokeObjectURL(arquivoPreviewUrl); arquivoPreviewUrl = '' }">
            <i class="fas fa-times" />
          </button>
        </div>
        <div v-if="arquivoPreviewUrl && arquivoSelecionadoEhImagem()" class="mb-2">
          <img :src="arquivoPreviewUrl" alt="Preview da imagem" class="max-h-24 rounded-lg border border-slate-200">
        </div>
        <div class="flex items-end gap-2">
          <div class="flex-1 bg-slate-100 rounded-2xl px-4 py-2 flex items-center gap-2 border border-slate-200">
            <input v-model="texto" class="flex-1 bg-transparent border-none focus:outline-none py-2 text-[16px]" placeholder="Digite sua mensagem..." @input="onDigitacaoLocal" @keyup.enter="enviar" />
            <label class="cursor-pointer text-slate-400 hover:text-blue-600 transition-colors">
              <i class="fas fa-paperclip text-lg" />
              <input type="file" accept="image/*,.pdf" class="hidden" @change="onArquivo" />
            </label>
          </div>
          <button class="w-12 h-12 flex-shrink-0 bg-blue-600 text-white rounded-2xl flex items-center justify-center shadow-lg shadow-blue-100 hover:bg-blue-700 transition-all" :disabled="enviando" @click="enviar">
            <i class="fas" :class="anexandoArquivo ? 'fa-spinner fa-spin' : 'fa-paper-plane'" />
          </button>
        </div>
        <p v-if="erro" class="text-sm text-red-600 mt-2">{{ erro }}</p>
      </div>
    </footer>

    <transition name="toast-fade">
      <div
        v-if="toast"
        class="fixed left-1/2 top-1/2 -translate-x-1/2 -translate-y-1/2 z-[80] bg-emerald-600 text-white px-5 py-3 rounded-xl shadow-2xl text-sm font-semibold"
      >
        {{ toast }}
      </div>
    </transition>

    <div v-if="imageModalAberto" class="fixed inset-0 z-[85] bg-black/80 flex items-center justify-center p-4" @click.self="fecharImagemModal">
      <button class="absolute top-4 right-4 w-10 h-10 rounded-full bg-white/20 text-white" @click="fecharImagemModal">
        <i class="fas fa-times" />
      </button>
      <img :src="imageModalUrl" alt="Imagem ampliada" class="max-h-[82vh] w-auto max-w-full rounded-xl border border-white/20 shadow-2xl">
    </div>
  </div>
</template>

<style scoped>
.toast-fade-enter-active,
.toast-fade-leave-active {
  transition: opacity 0.2s ease, transform 0.2s ease;
}

.toast-fade-enter-from,
.toast-fade-leave-to {
  opacity: 0;
  transform: translate(-50%, -42%);
}
</style>
