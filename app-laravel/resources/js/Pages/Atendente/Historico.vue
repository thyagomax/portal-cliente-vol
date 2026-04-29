<script setup>
import { Head } from '@inertiajs/vue3';
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { usePortalPath } from '../../composables/usePortalPath';

const props = defineProps({
  historico: { type: [Object, Array], default: () => ({}) },
  isAdmin: { type: Boolean, default: false },
});
const { withBase } = usePortalPath();
const isAdmin = computed(() => Boolean(props.isAdmin));

const filtroDataAtivo = ref('todos');
const termoBusca = ref('');
const paginaAtual = ref(1);
const itensPorPagina = 10;

const modalAberto = ref(false);
const clienteModal = ref(null);
const excluindo = ref(false);
const excluindoCliente = ref(false);

const normalizarHistorico = (entrada) => {
  if (Array.isArray(entrada)) {
    return entrada
      .filter((c) => c && typeof c === 'object')
      .map((c) => ({
        ...c,
        atendimentos: Array.isArray(c.atendimentos) ? c.atendimentos : [],
      }));
  }

  const obj = entrada && typeof entrada === 'object' ? entrada : {};
  return Object.entries(obj).map(([cpf, cliente]) => ({
    cliente_cpf: String(cliente?.cliente_cpf || cpf || ''),
    cliente_nome: String(cliente?.cliente_nome || 'Cliente'),
    cliente_telefone: String(cliente?.cliente_telefone || 'Nao informado'),
    cliente_endereco: String(cliente?.cliente_endereco || 'Nao informado'),
    total_atendimentos: Number(cliente?.total_atendimentos || 0),
    ultimo_contato: String(cliente?.ultimo_contato || ''),
    atendimentos: Array.isArray(cliente?.atendimentos) ? cliente.atendimentos : [],
  }));
};

const historicoBase = ref(normalizarHistorico(props.historico));

const atualizarDoServidor = async () => {
  try {
    const { data } = await window.axios.get(withBase('/historico-atendimentos.php'), {
      headers: { 'X-Inertia': true, 'X-Requested-With': 'XMLHttpRequest' },
    });

    if (data?.props?.historico) {
      historicoBase.value = normalizarHistorico(data.props.historico);
    }
  } catch {
    // noop
  }
};

const historicoOrdenado = computed(() => {
  const lista = [...historicoBase.value];
  lista.sort((a, b) => new Date(b.ultimo_contato || 0).getTime() - new Date(a.ultimo_contato || 0).getTime());
  return lista;
});

const porData = computed(() => {
  if (filtroDataAtivo.value === 'todos') {
    return historicoOrdenado.value;
  }

  const hoje = new Date();
  hoje.setHours(0, 0, 0, 0);

  const ontem = new Date(hoje);
  ontem.setDate(ontem.getDate() - 1);

  return historicoOrdenado.value.filter((item) => {
    const data = new Date(item.ultimo_contato || 0);
    data.setHours(0, 0, 0, 0);

    if (filtroDataAtivo.value === 'hoje') {
      return data.getTime() === hoje.getTime();
    }

    if (filtroDataAtivo.value === 'ontem') {
      return data.getTime() === ontem.getTime();
    }

    return true;
  });
});

const historicoFiltrado = computed(() => {
  const termo = termoBusca.value.trim().toLowerCase();
  if (!termo) return porData.value;

  return porData.value.filter((item) => {
    const nome = String(item.cliente_nome || '').toLowerCase();
    const cpf = String(item.cliente_cpf || '').toLowerCase();
    return nome.includes(termo) || cpf.includes(termo);
  });
});

const totalPaginas = computed(() => Math.max(1, Math.ceil(historicoFiltrado.value.length / itensPorPagina)));

const itensPagina = computed(() => {
  const inicio = (paginaAtual.value - 1) * itensPorPagina;
  return historicoFiltrado.value.slice(inicio, inicio + itensPorPagina);
});

const totalClientes = computed(() => historicoBase.value.length);
const totalAtendimentos = computed(() => historicoBase.value.reduce((acc, c) => acc + Number(c.total_atendimentos || c.atendimentos?.length || 0), 0));
const totalMensagens = computed(() => historicoBase.value.reduce((acc, c) => {
  const soma = (Array.isArray(c.atendimentos) ? c.atendimentos : []).reduce((s, a) => s + Number(a?.total_mensagens || 0), 0);
  return acc + soma;
}, 0));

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

const totalMensagensCliente = (cliente) => {
  const lista = Array.isArray(cliente?.atendimentos) ? cliente.atendimentos : [];
  return lista.reduce((acc, a) => acc + Number(a?.total_mensagens || 0), 0);
};

const abrirConversas = (cliente) => {
  clienteModal.value = cliente;
  modalAberto.value = true;
  setTimeout(() => {
    const el = document.getElementById('modalBodyHistorico');
    if (el) {
      el.scrollTop = el.scrollHeight;
    }
  }, 0);
};

const fecharModal = () => {
  modalAberto.value = false;
  clienteModal.value = null;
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
  if (texto.startsWith('/')) return withBase(texto);
  return withBase('/' + limpo);
};

const isImageFile = (msg) => {
  const tipo = String(msg?.arquivo_tipo || '').toLowerCase();
  if (tipo) {
    return ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'svg'].includes(tipo);
  }
  return /\.(jpg|jpeg|png|gif|webp|bmp|svg)(\?|$)/i.test(String(msg?.arquivo_url || ''));
};

const removerAtendimentoLocal = (atendimentoId) => {
  const alvo = String(atendimentoId || '');
  if (!alvo) return;

  const removerDeLista = (atendimentos) => (Array.isArray(atendimentos) ? atendimentos : []).filter((atendimento) => {
    const id = String(atendimento?.id || '');
    const chamadoId = String(atendimento?.chamado_id || '');
    return id !== alvo && chamadoId !== alvo;
  });

  historicoBase.value = historicoBase.value
    .map((cliente) => {
      const novo = removerDeLista(cliente?.atendimentos);
      if (novo.length === (Array.isArray(cliente?.atendimentos) ? cliente.atendimentos.length : 0)) {
        return cliente;
      }

      return {
        ...cliente,
        atendimentos: novo,
        total_atendimentos: novo.length,
        ultimo_contato: String(novo[0]?.data_encerramento || novo[0]?.data_criacao || ''),
      };
    })
    .filter((cliente) => (Array.isArray(cliente?.atendimentos) ? cliente.atendimentos.length : 0) > 0);

  if (clienteModal.value) {
    const novoModal = removerDeLista(clienteModal.value.atendimentos);
    if (novoModal.length === 0) {
      fecharModal();
      return;
    }
    clienteModal.value = {
      ...clienteModal.value,
      atendimentos: novoModal,
      total_atendimentos: novoModal.length,
      ultimo_contato: String(novoModal[0]?.data_encerramento || novoModal[0]?.data_criacao || ''),
    };
  }
};

const removerClienteLocal = (cpfRaw) => {
  const cpf = String(cpfRaw || '').replace(/\D+/g, '');
  if (!cpf) return;

  historicoBase.value = historicoBase.value.filter((cliente) => String(cliente?.cliente_cpf || '').replace(/\D+/g, '') !== cpf);

  if (clienteModal.value && String(clienteModal.value?.cliente_cpf || '').replace(/\D+/g, '') === cpf) {
    fecharModal();
  }
};

const excluirAtendimento = async (atendimento) => {
  const id = String(atendimento?.id || atendimento?.chamado_id || '');
  const chamado = String(atendimento?.chamado_id || id);
  if (!id || excluindo.value) return;

  if (!window.confirm(`Deseja realmente excluir o historico do atendimento #${chamado}?`)) {
    return;
  }

  excluindo.value = true;
  try {
    const { data } = await window.axios.delete(withBase(`/api/atendente/historico/atendimentos/${encodeURIComponent(id)}`));
    if (!data?.success) {
      window.alert(data?.erro || 'Erro ao excluir historico.');
      return;
    }

    removerAtendimentoLocal(id);
    await atualizarDoServidor();
  } catch (e) {
    const status = Number(e?.response?.status || 0);
    if (status === 404) {
      removerAtendimentoLocal(id);
      await atualizarDoServidor();
      window.alert('Este atendimento ja havia sido excluido.');
      return;
    }
    window.alert('Erro ao excluir historico.');
  } finally {
    excluindo.value = false;
  }
};

const excluirHistoricoClienteCompleto = async () => {
  if (!props.isAdmin || excluindoCliente.value || !clienteModal.value) return;

  const cpf = String(clienteModal.value?.cliente_cpf || '').replace(/\D+/g, '');
  if (!cpf) return;

  const nome = String(clienteModal.value?.cliente_nome || 'cliente');
  if (!window.confirm(`Deseja realmente excluir TODO o historico de ${nome} (CPF ${cpf})? Esta acao nao pode ser desfeita.`)) {
    return;
  }

  excluindoCliente.value = true;
  try {
    const { data } = await window.axios.delete(withBase(`/api/atendente/historico/clientes/${encodeURIComponent(cpf)}`));
    if (!data?.success) {
      window.alert(data?.erro || 'Erro ao excluir historico completo do cliente.');
      return;
    }

    removerClienteLocal(cpf);
    await atualizarDoServidor();
  } catch (e) {
    const status = Number(e?.response?.status || 0);
    if (status === 404) {
      removerClienteLocal(cpf);
      await atualizarDoServidor();
      window.alert('Este historico ja havia sido excluido.');
      return;
    }
    window.alert(e?.response?.data?.erro || 'Erro ao excluir historico completo do cliente.');
  } finally {
    excluindoCliente.value = false;
  }
};

const aplicarFiltro = (filtro) => {
  filtroDataAtivo.value = filtro;
  paginaAtual.value = 1;
};

const mudarPagina = (nova) => {
  if (nova < 1 || nova > totalPaginas.value) return;
  paginaAtual.value = nova;
  window.scrollTo({ top: 0, behavior: 'smooth' });
};

const onEsc = (e) => {
  if (e.key === 'Escape') {
    fecharModal();
  }
};

onMounted(() => {
  const cpfParam = new URLSearchParams(window.location.search).get('cpf');
  if (cpfParam) {
    termoBusca.value = cpfParam;
  }
  window.addEventListener('keydown', onEsc);
});

onUnmounted(() => {
  window.removeEventListener('keydown', onEsc);
});
</script>

<template>
  <Head title="Historico de Atendimentos" />

  <div class="header">
    <h1><i class="fas fa-history" /> Historico de Atendimentos</h1>
    <p>Visualize todas as conversas anteriores organizadas por cliente</p>
  </div>

  <div class="container">
    <a :href="withBase('/chat-atendente.php')" class="back-btn">
      <i class="fas fa-arrow-left" /> Voltar para Atendimentos
    </a>

    <div class="filters-row">
      <button class="filter-btn" :class="{ active: filtroDataAtivo === 'todos' }" @click="aplicarFiltro('todos')">
        <i class="fas fa-list" /> Todos
      </button>
      <button class="filter-btn" :class="{ active: filtroDataAtivo === 'hoje' }" @click="aplicarFiltro('hoje')">
        <i class="fas fa-calendar-day" /> Hoje
      </button>
      <button class="filter-btn" :class="{ active: filtroDataAtivo === 'ontem' }" @click="aplicarFiltro('ontem')">
        <i class="fas fa-calendar-minus" /> Ontem
      </button>

      <div class="search-box">
        <div class="search-input-wrapper">
          <input v-model="termoBusca" class="search-input" type="text" placeholder="Buscar por nome do cliente ou CPF..." @input="paginaAtual = 1">
          <i class="fas fa-search search-icon" />
        </div>
      </div>
    </div>

    <div class="stats">
      <div class="stat-card">
        <div class="stat-card-value">{{ totalClientes }}</div>
        <div class="stat-card-label">Clientes Atendidos</div>
      </div>
      <div class="stat-card">
        <div class="stat-card-value">{{ totalAtendimentos }}</div>
        <div class="stat-card-label">Total de Atendimentos</div>
      </div>
      <div class="stat-card">
        <div class="stat-card-value">{{ totalMensagens }}</div>
        <div class="stat-card-label">Total de Mensagens</div>
      </div>
    </div>

    <div class="historico-list">
      <div v-if="itensPagina.length === 0" class="empty-state">
        <i class="fas fa-search" />
        <h3>Nenhum resultado encontrado</h3>
        <p>Tente buscar por outro termo ou mudar o filtro de data</p>
      </div>

      <article v-for="item in itensPagina" :key="item.cliente_cpf" class="historico-item" @click="abrirConversas(item)">
        <div class="historico-item-header">
          <div>
            <div class="historico-item-cliente">{{ item.cliente_nome }}</div>
            <div class="historico-item-cpf">CPF: {{ item.cliente_cpf }}</div>
          </div>
          <span class="historico-item-badge">{{ item.total_atendimentos || item.atendimentos?.length || 0 }} atendimento(s)</span>
        </div>

        <div class="historico-item-info">
          <div><i class="fas fa-phone" /> <span>{{ item.cliente_telefone || 'Nao informado' }}</span></div>
          <div><i class="fas fa-map-marker-alt" /> <span>{{ item.cliente_endereco || 'Nao informado' }}</span></div>
        </div>

        <div class="historico-item-stats">
          <span><i class="fas fa-clock" /> Ultimo contato: {{ formatarData(item.ultimo_contato) }}</span>
          <span><i class="fas fa-comments" /> {{ totalMensagensCliente(item) }} mensagens</span>
        </div>
      </article>
    </div>

    <div v-if="historicoFiltrado.length > itensPorPagina" class="pagination">
      <button class="pagination-btn" :disabled="paginaAtual === 1" @click="mudarPagina(paginaAtual - 1)">
        <i class="fas fa-chevron-left" /> Anterior
      </button>
      <span class="pagination-info">Pagina {{ paginaAtual }} de {{ totalPaginas }}</span>
      <button class="pagination-btn" :disabled="paginaAtual === totalPaginas" @click="mudarPagina(paginaAtual + 1)">
        Proxima <i class="fas fa-chevron-right" />
      </button>
    </div>
  </div>

  <div class="modal" :class="{ active: modalAberto }" @click.self="fecharModal">
    <div class="modal-content" v-if="clienteModal">
      <div class="modal-header">
        <div>
          <h2>{{ clienteModal.cliente_nome }}</h2>
          <p>{{ clienteModal.total_atendimentos || clienteModal.atendimentos?.length || 0 }} atendimento(s) - CPF: {{ clienteModal.cliente_cpf }}</p>
        </div>
        <div class="modal-header-actions">
          <button
            v-if="isAdmin"
            class="btn-excluir-cliente"
            :disabled="excluindoCliente"
            @click.stop="excluirHistoricoClienteCompleto"
          >
            <i class="fas fa-trash-alt" /> {{ excluindoCliente ? 'Excluindo...' : 'Excluir Chat Completo' }}
          </button>
          <button class="modal-close" @click="fecharModal"><i class="fas fa-times" /></button>
        </div>
      </div>

      <div id="modalBodyHistorico" class="modal-body">
        <section v-for="atendimento in (clienteModal.atendimentos || [])" :key="atendimento.id || atendimento.chamado_id">
          <div class="atendimento-separador">
            <span>
              <i class="fas fa-ticket-alt" />
              Atendimento #{{ atendimento.chamado_id }} - {{ atendimento.tipo }} - {{ formatarData(atendimento.data_criacao) }}
            </span>
            <button class="btn-excluir-atendimento" :disabled="excluindo" @click.stop="excluirAtendimento(atendimento)">
              <i class="fas fa-trash-alt" /> Excluir
            </button>
          </div>

          <div class="conversa-mensagem cliente">
            <div class="conversa-mensagem-bubble">
              <div class="conversa-mensagem-sender">Cliente</div>
              <div class="conversa-mensagem-text">{{ atendimento.descricao_inicial }}</div>
              <div class="conversa-mensagem-time">{{ formatarHora(atendimento.data_criacao) }}</div>
            </div>
          </div>

          <div
            v-for="msg in (atendimento.mensagens || [])"
            :key="msg.id"
            class="conversa-mensagem"
            :class="msg.remetente === 'cliente' ? 'cliente' : 'atendente'"
          >
            <div class="conversa-mensagem-bubble">
              <div class="conversa-mensagem-sender">{{ msg.remetente_nome || msg.remetente }}</div>
              <template v-if="msg.tipo === 'arquivo' && msg.arquivo_url">
                <img v-if="isImageFile(msg)" :src="mediaUrl(msg.arquivo_url)" class="conversa-mensagem-image" alt="Arquivo">
                <a v-else :href="mediaUrl(msg.arquivo_url)" target="_blank" class="conversa-mensagem-link">Abrir anexo</a>
              </template>
              <div v-else class="conversa-mensagem-text">{{ msg.apagada ? 'Mensagem apagada' : (msg.mensagem || '') }}</div>
              <div class="conversa-mensagem-time">{{ formatarHora(msg.data_envio) }}</div>
            </div>
          </div>
        </section>
      </div>
    </div>
  </div>
</template>

<style>
* {
  box-sizing: border-box;
}

:root {
  --primary-blue: #3b82f6;
  --primary-purple: #6366f1;
  --bg-light: #f5f7fa;
  --text-dark: #1e293b;
  --text-gray: #64748b;
  --border-light: #e2e8f0;
}

body {
  margin: 0;
  font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
  background: var(--bg-light);
  min-height: 100vh;
}

.header {
  background: linear-gradient(135deg, var(--primary-blue), var(--primary-purple));
  color: #fff;
  padding: 24px;
  box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
}

.header h1 {
  margin: 0 0 8px;
  font-size: 24px;
}

.header p {
  margin: 0;
  opacity: 0.9;
  font-size: 14px;
}

.container {
  max-width: 1200px;
  margin: 0 auto;
  padding: 24px;
}

.back-btn {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  margin-bottom: 24px;
  padding: 10px 20px;
  border-radius: 8px;
  background: #fff;
  color: var(--primary-blue);
  text-decoration: none;
  font-size: 14px;
  font-weight: 600;
}

.filters-row {
  display: flex;
  gap: 12px;
  margin-bottom: 24px;
  flex-wrap: wrap;
}

.filter-btn {
  border: 2px solid var(--border-light);
  border-radius: 8px;
  background: #fff;
  padding: 10px 20px;
  font-size: 14px;
  font-weight: 600;
  display: inline-flex;
  align-items: center;
  gap: 8px;
  cursor: pointer;
}

.filter-btn.active {
  background: var(--primary-blue);
  color: #fff;
  border-color: var(--primary-blue);
}

.search-box {
  flex: 1;
  background: #fff;
  border-radius: 12px;
}

.search-input-wrapper {
  position: relative;
}

.search-input {
  width: 100%;
  border: 2px solid var(--border-light);
  border-radius: 12px;
  padding: 14px 48px 14px 16px;
  font-size: 15px;
}

.search-input:focus {
  outline: none;
  border-color: var(--primary-blue);
}

.search-icon {
  position: absolute;
  right: 16px;
  top: 50%;
  transform: translateY(-50%);
  color: var(--text-gray);
}

.stats {
  display: flex;
  gap: 16px;
  margin-bottom: 24px;
  flex-wrap: wrap;
}

.stat-card {
  flex: 1;
  min-width: 200px;
  background: #fff;
  border-radius: 12px;
  padding: 20px;
  box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
}

.stat-card-value {
  font-size: 42px;
  font-weight: 700;
  color: var(--primary-blue);
  line-height: 1;
  margin-bottom: 8px;
}

.stat-card-label {
  font-size: 13px;
  color: var(--text-gray);
  font-weight: 600;
}

.historico-list {
  display: grid;
  gap: 16px;
}

.historico-item {
  background: #fff;
  border-radius: 12px;
  padding: 20px;
  box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
  cursor: pointer;
}

.historico-item-header {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  margin-bottom: 12px;
}

.historico-item-cliente {
  font-size: 18px;
  font-weight: 700;
  color: var(--text-dark);
  margin-bottom: 4px;
}

.historico-item-cpf {
  font-size: 12px;
  color: var(--text-gray);
}

.historico-item-badge {
  background: #e0f2fe;
  color: #0284c7;
  border-radius: 20px;
  padding: 6px 12px;
  font-size: 11px;
  font-weight: 700;
  text-transform: uppercase;
}

.historico-item-info {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
  gap: 12px;
  margin-bottom: 12px;
  font-size: 13px;
  color: var(--text-gray);
}

.historico-item-info div {
  display: flex;
  align-items: center;
  gap: 6px;
}

.historico-item-info i {
  color: var(--primary-blue);
}

.historico-item-stats {
  padding-top: 12px;
  border-top: 1px solid var(--border-light);
  display: flex;
  gap: 16px;
  font-size: 12px;
  color: var(--text-gray);
}

.historico-item-stats span {
  display: inline-flex;
  align-items: center;
  gap: 4px;
}

.pagination {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  margin-top: 24px;
}

.pagination-btn {
  border: 2px solid var(--border-light);
  border-radius: 8px;
  background: #fff;
  padding: 10px 16px;
  font-size: 14px;
  font-weight: 600;
  cursor: pointer;
}

.pagination-btn:disabled {
  opacity: 0.4;
  cursor: not-allowed;
}

.pagination-info {
  padding: 10px 16px;
  font-size: 14px;
  color: var(--text-gray);
}

.empty-state {
  text-align: center;
  color: var(--text-gray);
  padding: 64px 24px;
}

.empty-state i {
  font-size: 64px;
  opacity: 0.3;
  margin-bottom: 16px;
}

.modal {
  display: none;
  position: fixed;
  inset: 0;
  background: rgba(0, 0, 0, 0.6);
  z-index: 1000;
  align-items: center;
  justify-content: center;
}

.modal.active {
  display: flex;
}

.modal-content {
  width: 90%;
  max-width: 900px;
  max-height: 90vh;
  background: #fff;
  border-radius: 16px;
  overflow: hidden;
  display: flex;
  flex-direction: column;
}

.modal-header {
  background: linear-gradient(135deg, var(--primary-blue), var(--primary-purple));
  color: #fff;
  padding: 24px;
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 12px;
}

.modal-header h2 {
  margin: 0 0 4px;
  font-size: 20px;
}

.modal-header p {
  margin: 0;
  font-size: 12px;
  opacity: 0.9;
}

.modal-close {
  border: none;
  border-radius: 50%;
  width: 36px;
  height: 36px;
  background: rgba(255, 255, 255, 0.2);
  color: #fff;
  cursor: pointer;
}

.modal-header-actions {
  display: flex;
  align-items: center;
  gap: 8px;
}

.btn-excluir-cliente {
  border: none;
  border-radius: 8px;
  background: #ef4444;
  color: #fff;
  padding: 8px 12px;
  font-size: 12px;
  font-weight: 700;
  cursor: pointer;
  display: inline-flex;
  align-items: center;
  gap: 6px;
  white-space: nowrap;
}

.btn-excluir-cliente:disabled {
  opacity: 0.65;
  cursor: not-allowed;
}

.modal-body {
  flex: 1;
  overflow-y: auto;
  padding: 24px;
  background: #f8fafc;
}

.atendimento-separador {
  margin: 24px 0 16px;
  border-radius: 8px;
  background: var(--primary-blue);
  color: #fff;
  padding: 12px 16px;
  font-size: 13px;
  font-weight: 700;
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  flex-wrap: wrap;
}

.atendimento-separador:first-child {
  margin-top: 0;
}

.btn-excluir-atendimento {
  border: none;
  border-radius: 6px;
  background: #ef4444;
  color: #fff;
  padding: 6px 14px;
  font-size: 12px;
  font-weight: 600;
  cursor: pointer;
  display: inline-flex;
  align-items: center;
  gap: 6px;
}

.btn-excluir-atendimento:disabled {
  opacity: 0.65;
  cursor: not-allowed;
}

.conversa-mensagem {
  display: flex;
  margin-bottom: 16px;
}

.conversa-mensagem.cliente {
  justify-content: flex-start;
}

.conversa-mensagem.atendente {
  justify-content: flex-end;
}

.conversa-mensagem-bubble {
  max-width: 70%;
  border-radius: 16px;
  padding: 12px 16px;
}

.conversa-mensagem.cliente .conversa-mensagem-bubble {
  background: #fff;
  color: var(--text-dark);
  border-bottom-left-radius: 4px;
}

.conversa-mensagem.atendente .conversa-mensagem-bubble {
  background: var(--primary-purple);
  color: #fff;
  border-bottom-right-radius: 4px;
}

.conversa-mensagem-sender {
  font-size: 11px;
  font-weight: 700;
  margin-bottom: 4px;
}

.conversa-mensagem.atendente .conversa-mensagem-sender {
  display: inline-block;
  border-radius: 12px;
  background: var(--primary-blue);
  padding: 4px 10px;
}

.conversa-mensagem-text {
  font-size: 14px;
  line-height: 1.4;
  white-space: pre-wrap;
}

.conversa-mensagem-time {
  margin-top: 4px;
  font-size: 10px;
  opacity: 0.7;
  text-align: right;
}

.conversa-mensagem-image {
  max-width: 250px;
  border-radius: 8px;
  margin-top: 8px;
}

.conversa-mensagem-link {
  display: inline-block;
  margin-top: 8px;
  font-size: 12px;
  font-weight: 700;
  text-decoration: underline;
  color: #1d4ed8;
}

@media (max-width: 768px) {
  .container {
    padding: 16px;
  }

  .header {
    padding: 16px;
  }

  .header h1 {
    font-size: 20px;
  }

  .stat-card-value {
    font-size: 34px;
  }

  .historico-item-cliente {
    font-size: 18px;
  }

  .historico-item-header {
    gap: 8px;
  }

  .conversa-mensagem-bubble {
    max-width: 88%;
  }

  .modal-header {
    flex-wrap: wrap;
  }

  .modal-header-actions {
    width: 100%;
    justify-content: flex-end;
  }
}
</style>
