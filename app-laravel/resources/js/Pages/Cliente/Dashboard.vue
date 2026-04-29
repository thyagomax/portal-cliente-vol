<script setup>
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { usePortalPath } from '../../composables/usePortalPath';
import ClientLayout from '../../Layouts/ClientLayout.vue';

const props = defineProps({
  cliente: Object,
  contratos: Array,
  proximaFatura: Object,
  statusContrato: String,
  contratoAtivoId: String,
});
const { withBase } = usePortalPath();
const page = usePage();

const contratoAtivo = ref(
  String(props.contratoAtivoId || '').trim() || ((props.contratos && props.contratos[0]) ? props.contratos[0].id : '')
);
const listaNotificacoes = ref([]);
const modalAberto = ref(false);
const detalhe = ref(null);
const pushLoading = ref(false);
const pushAtivo = ref(false);
const pushErro = ref('');
const pushPermissao = ref(typeof window !== 'undefined' && 'Notification' in window ? Notification.permission : 'default');
const pushSuportado = computed(
  () => typeof window !== 'undefined' && 'Notification' in window && 'serviceWorker' in navigator && 'PushManager' in window
);
let notificacoesTimer = null;

const contratoAtual = computed(() => {
  return (props.contratos || []).find((c) => c.id === contratoAtivo.value) || { id: '---', plano: 'Plano', vencimento: '' };
});

const diaVencimentoExibicao = computed(() => {
  const atual = String(contratoAtual.value?.vencimento || '').trim();
  if (atual) return atual;

  const prox = String(props.proximaFatura?.vencimento || '').trim();
  if (!prox) return '--';

  const matchIso = prox.match(/^(\d{4})-(\d{2})-(\d{2})$/);
  if (matchIso) return matchIso[3];

  const matchBr = prox.match(/^(\d{2})\/(\d{2})\/(\d{4})$/);
  if (matchBr) return matchBr[1];

  return '--';
});

const statusAtual = computed(() => {
  if ((contratoAtual.value?.status || '').toLowerCase() === 'bloqueado') return 'Bloqueado';
  if ((props.statusContrato || '').toLowerCase() === 'bloqueado') return 'Bloqueado';
  return 'Ativo';
});

const naoLidas = computed(() => listaNotificacoes.value.filter((n) => !n.lida).length);

const faturaPainel = computed(() => {
  if (!props.proximaFatura) return null;
  const base = props.proximaFatura;
  const hoje = new Date();
  const inicioHoje = new Date(hoje.getFullYear(), hoje.getMonth(), hoje.getDate());
  const venc = base.vencimento ? new Date(`${base.vencimento}T00:00:00`) : null;
  const vencida = venc ? venc < inicioHoje : false;

  return {
    ...base,
    vencida,
    titulo: vencida ? 'Fatura em Aberto' : 'Proximo Vencimento',
    badge: `${vencida ? 'Venceu em ' : 'Vence em '}${formatarData(base.vencimento)}`,
  };
});

const carregarNotificacoes = async () => {
  try {
    const { data } = await window.axios.get(withBase('/api/cliente/notificacoes'));
    if (data?.success) {
      listaNotificacoes.value = data.notificacoes || [];
      return;
    }
    listaNotificacoes.value = [];
  } catch {
    listaNotificacoes.value = [];
  }
};

const marcarLida = async (id) => {
  try {
    await window.axios.put(withBase(`/api/cliente/notificacoes/${encodeURIComponent(id)}/lida`));
    await carregarNotificacoes();
  } catch {
    // noop
  }
};

const excluirNotificacao = async (id) => {
  if (!id) return;
  if (!window.confirm('Deseja realmente excluir esta notificacao?')) return;
  try {
    await window.axios.delete(withBase(`/api/cliente/notificacoes/${encodeURIComponent(id)}`));
    listaNotificacoes.value = (listaNotificacoes.value || []).filter((n) => String(n.id) !== String(id));
    await carregarNotificacoes();
  } catch {
    window.alert('Nao foi possivel excluir a notificacao.');
  }
};

const abrirDetalhe = async (notif) => {
  detalhe.value = notif;
  if (!notif.lida) await marcarLida(notif.id);
};

const aplicarContrato = () => {
  window.location.href = withBase(`/painel-modern.php?contrato_id=${encodeURIComponent(contratoAtivo.value)}`);
};

const copiarPixPainel = async (codigo) => {
  try {
    await navigator.clipboard.writeText(codigo);
    window.alert('Codigo copiado com sucesso!');
  } catch {
    window.alert('Erro ao copiar codigo.');
  }
};

const formatarData = (data) => {
  if (!data) return '-';
  const d = new Date(`${data}T00:00:00`);
  if (Number.isNaN(d.getTime())) return data;
  return d.toLocaleDateString('pt-BR');
};

const formatarValorSemPrefixo = (valor) => Number(valor || 0).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

const arquivoHref = (url) => {
  const valor = String(url || '').replace(/^\/+/, '');
  if (!valor) return '';
  const match = valor.match(/data\/uploads\/([^/]+)$/i);
  if (match?.[1]) {
    return withBase(`/arquivo-upload/${encodeURIComponent(match[1])}`);
  }
  return withBase('/' + valor);
};

const ehImagem = (url) => /\.(jpg|jpeg|png|gif|webp|bmp|svg)(\?|$)/i.test(String(url || ''));

const urlBase64ToUint8Array = (base64String) => {
  const padding = '='.repeat((4 - (base64String.length % 4)) % 4);
  const base64 = (base64String + padding).replace(/-/g, '+').replace(/_/g, '/');
  const rawData = window.atob(base64);
  return Uint8Array.from([...rawData].map((char) => char.charCodeAt(0)));
};

const publicKeyPush = () => String(page.props.app?.webPushPublicKey || '');

const enviarSubscriptionAoServidor = async (subscription) => {
  await window.axios.post(withBase('/api/cliente/push-subscriptions'), subscription.toJSON());
};

const sincronizarPushExistente = async () => {
  if (!pushSuportado.value) return;

  const publicKey = publicKeyPush();
  if (!publicKey) return;

  try {
    pushPermissao.value = Notification.permission;
    if (Notification.permission !== 'granted') return;

    const registration = await navigator.serviceWorker.ready;
    let subscription = await registration.pushManager.getSubscription();

    if (!subscription) {
      subscription = await registration.pushManager.subscribe({
        userVisibleOnly: true,
        applicationServerKey: urlBase64ToUint8Array(publicKey),
      });
    }

    await enviarSubscriptionAoServidor(subscription);
    pushAtivo.value = true;
  } catch {
    // Mantem o estado atual; em aparelhos restritos isso pode falhar temporariamente.
  }
};

const atualizarStatusPush = async () => {
  if (!pushSuportado.value) {
    pushAtivo.value = false;
    return;
  }

  try {
    pushPermissao.value = Notification.permission;
    const registration = await navigator.serviceWorker.ready;
    const subscription = await registration.pushManager.getSubscription();
    pushAtivo.value = !!subscription;
  } catch {
    pushAtivo.value = false;
  }
};

const mensagemPermissaoBloqueada = () =>
  'O navegador bloqueou notificacoes para este site. No Chrome Android: cadeado na barra de endereco > Permissoes > Notificacoes > Permitir. Depois recarregue a pagina e tente novamente.';

const ativarPush = async () => {
  if (!pushSuportado.value || pushLoading.value) return;

  const publicKey = publicKeyPush();
  if (!publicKey) {
    pushErro.value = 'Configuracao de notificacao indisponivel.';
    return;
  }

  pushErro.value = '';
  pushLoading.value = true;

  try {
    if (Notification.permission === 'denied') {
      pushPermissao.value = 'denied';
      pushErro.value = mensagemPermissaoBloqueada();
      return;
    }

    const permissao = await Notification.requestPermission();
    pushPermissao.value = permissao;
    if (permissao !== 'granted') {
      pushErro.value = permissao === 'denied'
        ? mensagemPermissaoBloqueada()
        : 'Permissao de notificacao nao concedida.';
      return;
    }

    const registration = await navigator.serviceWorker.ready;
    let subscription = await registration.pushManager.getSubscription();

    if (!subscription) {
      subscription = await registration.pushManager.subscribe({
        userVisibleOnly: true,
        applicationServerKey: urlBase64ToUint8Array(publicKey),
      });
    }

    await enviarSubscriptionAoServidor(subscription);
    pushAtivo.value = true;
  } catch {
    pushErro.value = 'Nao foi possivel ativar notificacoes push.';
  } finally {
    pushLoading.value = false;
  }
};

const desativarPush = async () => {
  if (!pushSuportado.value || pushLoading.value) return;

  pushErro.value = '';
  pushLoading.value = true;

  try {
    const registration = await navigator.serviceWorker.ready;
    const subscription = await registration.pushManager.getSubscription();
    const endpoint = subscription?.endpoint || '';

    if (subscription) {
      await subscription.unsubscribe();
    }

    await window.axios.delete(withBase('/api/cliente/push-subscriptions'), {
      data: { endpoint },
    });

    pushAtivo.value = false;
  } catch {
    pushErro.value = 'Nao foi possivel desativar notificacoes push.';
  } finally {
    pushLoading.value = false;
  }
};

onMounted(() => {
  carregarNotificacoes();
  atualizarStatusPush();
  sincronizarPushExistente();
  notificacoesTimer = window.setInterval(carregarNotificacoes, 30000);
  document.addEventListener('visibilitychange', sincronizarQuandoVoltar);
});

onBeforeUnmount(() => {
  if (notificacoesTimer) {
    window.clearInterval(notificacoesTimer);
    notificacoesTimer = null;
  }
  document.removeEventListener('visibilitychange', sincronizarQuandoVoltar);
});

const sincronizarQuandoVoltar = () => {
  if (document.visibilityState === 'visible') {
    sincronizarPushExistente();
  }
};
</script>

<template>
  <Head title="Painel" />
  <ClientLayout>
    <template #header-actions>
      <button class="relative notif-bell w-10 h-10 flex items-center justify-center text-slate-400 hover:text-blue-600 transition-colors" :class="naoLidas ? 'shake' : ''" @click="modalAberto = true">
        <i class="fas fa-bell text-lg" />
        <span v-if="naoLidas" class="notif-badge">{{ naoLidas }}</span>
      </button>
    </template>

    <section class="bg-white rounded-[1.5rem] p-4 border border-slate-200 shadow-sm">
      <div class="flex items-center justify-between gap-3">
        <div>
          <p class="text-xs font-bold uppercase tracking-wide text-slate-500">Notificacoes Push</p>
          <p class="text-sm text-slate-700">{{ pushAtivo ? 'Ativadas neste dispositivo' : 'Desativadas neste dispositivo' }}</p>
        </div>
        <button
          v-if="pushSuportado"
          class="px-4 py-2 rounded-xl text-sm font-bold transition-colors"
          :class="pushAtivo ? 'bg-slate-200 text-slate-700 hover:bg-slate-300' : 'bg-blue-600 text-white hover:bg-blue-700'"
          :disabled="pushLoading"
          @click="pushAtivo ? desativarPush() : ativarPush()"
        >
          {{ pushLoading ? 'Aguarde...' : (pushAtivo ? 'Desativar' : 'Ativar') }}
        </button>
        <span v-else class="text-xs text-amber-700 bg-amber-50 px-2 py-1 rounded-lg">Nao suportado</span>
      </div>
      <p v-if="pushErro" class="mt-3 text-xs text-red-600">{{ pushErro }}</p>
    </section>

    <section class="panel-card p-4" v-if="(contratos || []).length > 1">
      <label class="text-xs font-bold text-slate-400 uppercase tracking-wider mb-3 block">Selecione seu contrato</label>
      <div class="flex gap-2">
        <select v-model="contratoAtivo" class="flex-grow bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-sm font-medium focus:outline-none focus:ring-2 focus:ring-blue-500">
          <option v-for="c in contratos" :key="c.id" :value="c.id">ID: {{ c.id }} - {{ c.plano }}</option>
        </select>
        <button class="bg-slate-900 text-white px-4 py-2 rounded-xl text-sm font-bold" @click="aplicarContrato">OK</button>
      </div>
    </section>

    <section class="card-gradient p-6 rounded-[2rem] text-white shadow-xl shadow-blue-200 relative overflow-hidden">
      <div class="relative z-10">
        <div class="flex justify-between items-start mb-6">
          <div>
            <span class="px-3 py-1 bg-white/20 backdrop-blur-md rounded-full text-[10px] font-bold uppercase tracking-widest">Meu Plano</span>
            <h2 class="text-2xl font-black mt-2 leading-tight">{{ contratoAtual.plano }}</h2>
          </div>
          <div class="flex items-center gap-2 bg-white/20 backdrop-blur-md px-3 py-1 rounded-full">
            <div class="w-2 h-2 rounded-full animate-pulse" :class="statusAtual === 'Bloqueado' ? 'bg-red-500' : 'bg-emerald-500'" />
            <span class="text-[10px] font-bold uppercase">{{ statusAtual }}</span>
          </div>
        </div>

        <div class="grid grid-cols-2 gap-4">
          <div class="bg-white/10 backdrop-blur-sm p-3 rounded-2xl">
            <p class="text-[10px] text-blue-100 font-medium uppercase">Contrato</p>
            <p class="text-sm font-bold">#{{ contratoAtual.id }}</p>
          </div>
          <div class="bg-white/10 backdrop-blur-sm p-3 rounded-2xl">
            <p class="text-[10px] text-blue-100 font-medium uppercase">Vencimento</p>
            <p class="text-sm font-bold">Dia {{ diaVencimentoExibicao }}</p>
          </div>
        </div>
      </div>
      <div class="absolute -right-10 -bottom-10 w-40 h-40 bg-white/10 rounded-full blur-3xl" />
    </section>

    <section v-if="faturaPainel" class="bg-white rounded-[2rem] p-6 border border-slate-200 shadow-sm">
      <div class="flex items-center justify-between mb-6 gap-3">
        <h3 class="text-lg font-bold text-slate-900">{{ faturaPainel.titulo }}</h3>
        <span class="text-xs font-bold px-3 py-1 rounded-full" :class="faturaPainel.vencida ? 'text-red-500 bg-red-50' : 'text-amber-600 bg-amber-50'">{{ faturaPainel.badge }}</span>
      </div>

      <div class="flex items-baseline gap-1 mb-6">
        <span class="text-slate-400 text-sm font-medium">R$</span>
        <span class="text-4xl font-black text-slate-900">{{ formatarValorSemPrefixo(faturaPainel.valor) }}</span>
      </div>

      <div class="grid grid-cols-1 gap-3">
        <a v-if="faturaPainel.link" :href="faturaPainel.link" target="_blank" rel="noopener noreferrer" class="flex items-center justify-center gap-2 bg-blue-600 text-white py-4 rounded-2xl font-bold hover:bg-blue-700 transition-all shadow-lg shadow-blue-100">
          <i class="fas fa-file-pdf" />
          Visualizar Boleto PDF
        </a>
        <button v-else disabled class="flex items-center justify-center gap-2 bg-slate-400 text-white py-4 rounded-2xl font-bold cursor-not-allowed opacity-50">
          <i class="fas fa-file-pdf" />
          Boleto Indisponivel
        </button>

        <div v-if="faturaPainel.codigoBarras" class="grid grid-cols-2 gap-3">
          <button v-if="faturaPainel.codigoPix" class="flex flex-col items-center justify-center gap-1 bg-emerald-50 text-emerald-600 py-3 rounded-2xl text-sm font-bold text-center leading-tight hover:bg-emerald-100 transition-all border border-emerald-100" @click="copiarPixPainel(faturaPainel.codigoPix)">
            <i class="fas fa-copy" />
            Copiar Codigo PIX
          </button>
          <button v-else disabled class="flex flex-col items-center justify-center gap-1 bg-slate-50 text-slate-400 py-3 rounded-2xl text-sm font-bold text-center leading-tight cursor-not-allowed opacity-50 border border-slate-200">
            <i class="fas fa-copy" />
            PIX Indisponivel
          </button>
          <button class="flex flex-col items-center justify-center gap-1 bg-amber-50 text-amber-700 py-3 rounded-2xl text-sm font-bold text-center leading-tight hover:bg-amber-100 transition-all border border-amber-100" @click="copiarPixPainel(faturaPainel.codigoBarras)">
            <i class="fas fa-barcode" />
            Copiar Codigo de Barras
          </button>
        </div>
        <button v-else-if="faturaPainel.codigoPix" class="flex flex-col items-center justify-center gap-1 bg-emerald-50 text-emerald-600 py-3 rounded-2xl text-sm font-bold text-center leading-tight hover:bg-emerald-100 transition-all border border-emerald-100" @click="copiarPixPainel(faturaPainel.codigoPix)">
          <i class="fas fa-copy" />
          Copiar Codigo PIX
        </button>
      </div>
    </section>

    <section v-else class="bg-emerald-50 rounded-[2rem] p-8 text-center border border-emerald-100">
      <div class="w-16 h-16 bg-emerald-500 rounded-full flex items-center justify-center text-white mx-auto mb-4 shadow-lg shadow-emerald-200">
        <i class="fas fa-check text-2xl" />
      </div>
      <h3 class="text-lg font-bold text-emerald-900">Tudo em dia!</h3>
      <p class="text-sm text-emerald-700 mt-1">Nao encontramos faturas pendentes em seu nome.</p>
    </section>

    <section>
      <h3 class="text-sm font-bold text-slate-400 uppercase tracking-widest mb-4 px-2">Acoes Rapidas</h3>
      <div class="grid grid-cols-2 gap-4">
        <Link :href="withBase('/liberar-sinal.php')" class="bg-white p-5 rounded-3xl border border-slate-200 shadow-sm hover:border-blue-500 transition-all group">
          <div class="w-12 h-12 bg-blue-50 rounded-2xl flex items-center justify-center text-blue-600 mb-4 group-hover:bg-blue-600 group-hover:text-white transition-all">
            <i class="fas fa-rocket text-xl" />
          </div>
          <p class="text-sm font-bold text-slate-900">Auto-liberacao</p>
          <p class="text-[10px] text-slate-500 mt-1">Desbloqueio de sinal</p>
        </Link>
        <Link :href="withBase('/minhas-faturas.php')" class="bg-white p-5 rounded-3xl border border-slate-200 shadow-sm hover:border-blue-500 transition-all group">
          <div class="w-12 h-12 bg-amber-50 rounded-2xl flex items-center justify-center text-amber-600 mb-4 group-hover:bg-amber-600 group-hover:text-white transition-all">
            <i class="fas fa-history text-xl" />
          </div>
          <p class="text-sm font-bold text-slate-900">Minhas Faturas</p>
          <p class="text-[10px] text-slate-500 mt-1">Historico completo</p>
        </Link>
        <Link :href="withBase('/abrir-chamado.php')" class="bg-white p-5 rounded-3xl border border-slate-200 shadow-sm hover:border-blue-500 transition-all group">
          <div class="w-12 h-12 bg-emerald-50 rounded-2xl flex items-center justify-center text-emerald-600 mb-4 group-hover:bg-emerald-600 group-hover:text-white transition-all">
            <i class="fas fa-headset text-xl" />
          </div>
          <p class="text-sm font-bold text-slate-900">Suporte Tecnico</p>
          <p class="text-[10px] text-slate-500 mt-1">Abrir novo chamado</p>
        </Link>
        <Link :href="withBase('/meu-historico.php')" class="bg-white p-5 rounded-3xl border border-slate-200 shadow-sm hover:border-blue-500 transition-all group">
          <div class="w-12 h-12 bg-purple-50 rounded-2xl flex items-center justify-center text-purple-600 mb-4 group-hover:bg-purple-600 group-hover:text-white transition-all">
            <i class="fas fa-history text-xl" />
          </div>
          <p class="text-sm font-bold text-slate-900">Historico de atendimento</p>
          <p class="text-[10px] text-slate-500 mt-1">Ver conversas anteriores</p>
        </Link>
      </div>
    </section>

    <div v-if="modalAberto" class="notif-modal" @click.self="modalAberto = false">
      <div class="notif-content">
        <div class="notif-header">
          <h2 class="text-lg font-bold flex items-center gap-2">
            <i class="fas fa-bell" />
            Notificacoes
          </h2>
          <button class="text-white hover:bg-white/20 w-8 h-8 rounded-full flex items-center justify-center transition-all" @click="modalAberto = false">
            <i class="fas fa-times" />
          </button>
        </div>

        <div class="notif-body">
          <template v-if="listaNotificacoes.length">
            <div v-for="n in listaNotificacoes" :key="n.id" class="notif-item" :class="!n.lida ? 'unread' : ''">
              <div class="flex-1 cursor-pointer" @click="abrirDetalhe(n)">
                <div class="flex items-start justify-between mb-2">
                  <h3 class="font-bold text-sm text-slate-900">{{ n.titulo }}</h3>
                  <span v-if="!n.lida" class="text-xs bg-blue-600 text-white px-2 py-1 rounded-full font-bold">NOVA</span>
                </div>
                <p class="text-xs text-slate-600 line-clamp-2 mb-2">{{ n.mensagem }}</p>
              </div>
              <button class="notif-delete-btn" title="Excluir notificacao" @click.stop="excluirNotificacao(n.id)">
                <i class="fas fa-trash" />
              </button>
            </div>
          </template>
          <div v-else class="notif-empty">
            <i class="fas fa-bell-slash text-4xl mb-3" />
            <p class="font-medium">Nenhuma notificacao</p>
          </div>
        </div>
      </div>
    </div>

    <div v-if="detalhe" class="notif-modal" @click.self="detalhe = null">
      <article class="notif-content">
        <div class="notif-header">
          <h2 class="text-lg font-bold">{{ detalhe.titulo }}</h2>
          <button class="text-white hover:bg-white/20 w-8 h-8 rounded-full flex items-center justify-center transition-all" @click="detalhe = null">
            <i class="fas fa-times" />
          </button>
        </div>
        <div class="notif-body">
          <p class="text-sm text-slate-700 whitespace-pre-wrap">{{ detalhe.mensagem }}</p>
          <div v-if="detalhe.arquivo_url" class="mt-4">
            <img
              v-if="ehImagem(detalhe.arquivo_url)"
              :src="arquivoHref(detalhe.arquivo_url)"
              alt="Anexo da campanha"
              class="w-full max-h-80 object-contain rounded-xl border border-slate-200 bg-slate-50"
            >
            <a
              v-else
              :href="arquivoHref(detalhe.arquivo_url)"
              target="_blank"
              class="inline-flex items-center gap-2 text-sm font-semibold text-blue-600 hover:text-blue-700"
            >
              <i class="fas fa-paperclip" />
              Abrir arquivo anexado
            </a>
          </div>
        </div>
      </article>
    </div>
  </ClientLayout>
</template>

<style scoped>
.notif-badge {
  position: absolute;
  top: -4px;
  right: -4px;
  background: #ef4444;
  color: #fff;
  font-size: 10px;
  font-weight: 700;
  padding: 2px 6px;
  border-radius: 10px;
  min-width: 18px;
  text-align: center;
  box-shadow: 0 2px 8px rgba(239, 68, 68, 0.4);
}

.notif-modal {
  position: fixed;
  inset: 0;
  background: rgba(0, 0, 0, 0.5);
  z-index: 999;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 16px;
}

.notif-content {
  background: #fff;
  border-radius: 20px;
  width: 90%;
  max-width: 500px;
  max-height: 80vh;
  overflow: hidden;
  display: flex;
  flex-direction: column;
  box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
}

.notif-header {
  background: linear-gradient(135deg, #3b82f6, #1e40af);
  color: white;
  padding: 20px;
  display: flex;
  justify-content: space-between;
  align-items: center;
}

.notif-body {
  flex: 1;
  overflow-y: auto;
  padding: 20px;
}

.notif-item {
  background: #f8fafc;
  border: 2px solid #e2e8f0;
  border-radius: 16px;
  padding: 16px;
  margin-bottom: 12px;
  display: flex;
  align-items: flex-start;
  gap: 12px;
}

.notif-item.unread {
  background: #eff6ff;
  border-color: #3b82f6;
}

.notif-delete-btn {
  flex-shrink: 0;
  width: 32px;
  height: 32px;
  border-radius: 8px;
  border: none;
  background: #fee2e2;
  color: #dc2626;
  cursor: pointer;
}

.notif-empty {
  text-align: center;
  padding: 40px 20px;
  color: #94a3b8;
}
</style>
