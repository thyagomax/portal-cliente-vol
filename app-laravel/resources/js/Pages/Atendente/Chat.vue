<script setup>
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import { usePortalPath } from '../../composables/usePortalPath';

const page = usePage();
const { withBase } = usePortalPath();

const atendenteAtual = computed(() => String(page.props.atendente || 'Atendente'));
const isAdmin = computed(() => String(page.props?.sessionUser?.atendente_role || '') === 'admin');

const chamados = ref([]);
const mensagens = ref([]);
const campanhas = ref([]);
const loginSgp = ref('');
const pppoeStatus = ref(null);

const chamadoAtualId = ref('');
const chatInput = ref('');
const busca = ref('');
const arquivoChat = ref(null);
const arquivoChatPreviewUrl = ref('');
const inputArquivoChat = ref(null);
const enviando = ref(false);
const erro = ref('');

const campanhaModalAberto = ref(false);
const gerenciarModalAberto = ref(false);
const campanhaTexto = ref('');
const campanhaArquivo = ref(null);
const campanhaEnviando = ref(false);
const abaAtivaCampanhas = ref('manuais');
const excluindoCampanhasAutomaticas = ref(false);
const filtroDestinatariosAutomaticas = ref('todos');

const imageModalAberto = ref(false);
const imageModalUrl = ref('');

const shortcutsAberto = ref(false);
const shortcutSelecionado = ref(0);

const sidebarMobileHidden = ref(false);

const loadingUpload = ref(false);

const darkMode = ref(false);
const toastNotificacao = ref('');
const mostrarToastNotificacao = ref(false);
const carregamentoMensagensInicializado = ref(false);
const tituloBase = 'Central de Atendimento - VOLFIBRA';
const digitandoPorChamado = ref({});

const chatMessagesEl = ref(null);
let timerChamados = null;
let timerMensagens = null;
let toastTimer = null;
let typingStopTimer = null;
let typingLastSentAt = 0;

const atalhos = [
  { cmd: '/bd', texto: 'Bom dia! :)' },
  { cmd: '/bt', texto: 'Boa tarde! :)' },
  { cmd: '/bn', texto: 'Boa noite! :)' },
  { cmd: '/obg', texto: 'Obrigado!' },
  { cmd: '/dn', texto: 'De nada!' },
  { cmd: '/ag', texto: 'Aguarde um momento, por favor.' },
  { cmd: '/ok', texto: 'Ok, entendido!' },
  { cmd: '/enc', texto: 'Vou encerrar o chamado. Qualquer duvida, estamos a disposicao!' },
  { cmd: '/pix', texto: 'Segue o codigo PIX para pagamento.' },
  { cmd: '/bol', texto: 'Segue o boleto para pagamento.' },
  { cmd: '/lib', texto: 'Sua conexao foi liberada com sucesso!' },
  { cmd: '/vol', texto: 'Volte sempre que precisar! :)' },
];

const formatarCPF = (cpf) => {
  if (!cpf) return '';
  const nums = String(cpf).replace(/\D/g, '');
  if (nums.length === 11) {
    return nums.replace(/(\d{3})(\d{3})(\d{3})(\d{2})/, '$1.$2.$3-$4');
  }
  if (nums.length === 14) {
    return nums.replace(/(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})/, '$1.$2.$3/$4-$5');
  }
  return cpf;
};

const dataBr = (data) => {
  if (!data) return '';
  const d = new Date(data);
  if (Number.isNaN(d.getTime())) return '';
  return d.toLocaleString('pt-BR');
};

const horaBr = (data) => {
  if (!data) return '';
  const d = new Date(data);
  if (Number.isNaN(d.getTime())) return '';
  return d.toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' });
};

const ehImagem = (msg) => {
  if (!msg?.arquivo_url) return false;
  const tipo = String(msg?.arquivo_tipo || '').toLowerCase();
  if (tipo) {
    return ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'svg'].includes(tipo);
  }
  return /\.(jpg|jpeg|png|gif|webp|bmp|svg)(\?|$)/i.test(String(msg.arquivo_url));
};

const ehImagemUrl = (url) => {
  if (!url) return false;
  const urlStr = String(url).toLowerCase().trim();
  if (!urlStr) return false;
  // Remove query string e âncoras
  const urlLimpa = urlStr.split('?')[0].split('#')[0];
  return /\.(jpg|jpeg|png|gif|webp|bmp|svg|jfif)$/i.test(urlLimpa);
};

const ehPdfUrl = (url) => {
  if (!url) return false;
  const urlStr = String(url).toLowerCase().trim();
  if (!urlStr) return false;
  const urlLimpa = urlStr.split('?')[0].split('#')[0];
  return /\.pdf$/i.test(urlLimpa);
};

const abrirImagemModal = (url) => {
  imageModalUrl.value = arquivoHref(url);
  imageModalAberto.value = true;
};

const arquivoHref = (url) => {
  const valor = String(url || '').replace(/^\/+/, '');
  const match = valor.match(/data\/uploads\/([^/]+)$/i);
  if (match?.[1]) {
    return withBase(`/arquivo-upload/${encodeURIComponent(match[1])}`);
  }
  return withBase('/' + valor);
};

const mensagensPorChamado = computed(() => {
  const map = {};
  for (const msg of mensagens.value) {
    const id = String(msg?.chamado_id || '');
    if (!id) continue;
    if (!map[id]) map[id] = [];
    map[id].push(msg);
  }

  for (const id of Object.keys(map)) {
    map[id].sort((a, b) => {
      const da = new Date(a?.data_envio || 0).getTime();
      const db = new Date(b?.data_envio || 0).getTime();
      return da - db;
    });
  }

  return map;
});

const chamadoAtual = computed(() => chamados.value.find((c) => String(c.id) === String(chamadoAtualId.value)) || null);

const mensagensAtuais = computed(() => {
  if (!chamadoAtualId.value) return [];
  return mensagensPorChamado.value[String(chamadoAtualId.value)] || [];
});

const digitandoChamadoAtual = computed(() => {
  const id = String(chamadoAtualId.value || '');
  if (!id) return null;
  return digitandoPorChamado.value[id] || null;
});

const mensagemEstaLida = (msg) => {
  const valor = msg?.lida;
  return valor === true || valor === 1 || valor === '1';
};

const totalNaoLidas = computed(() => mensagens.value.filter((m) => m.remetente === 'cliente' && !mensagemEstaLida(m)).length);

const chamadosOrdenados = computed(() => {
  const lista = chamados.value.map((ch) => {
    const id = String(ch.id);
    const msgs = mensagensPorChamado.value[id] || [];
    const ultima = msgs.length > 0 ? msgs[msgs.length - 1] : null;
    const preview = (ultima?.mensagem || ch.descricao || '').toString();
    const ultimaData = ultima?.data_envio || ch.data_criacao || '';
    const unread = msgs.filter((m) => m.remetente === 'cliente' && !mensagemEstaLida(m)).length;

    return {
      ...ch,
      _preview: preview,
      _ultimaData: ultimaData,
      _unread: unread,
    };
  });

  lista.sort((a, b) => new Date(b._ultimaData || 0).getTime() - new Date(a._ultimaData || 0).getTime());

  const termo = busca.value.trim().toLowerCase();
  if (!termo) return lista;

  return lista.filter((ch) => {
    const texto = [
      String(ch.id || ''),
      String(ch.cliente_nome || ''),
      String(ch.descricao || ''),
      String(ch._preview || ''),
    ].join(' ').toLowerCase();
    return texto.includes(termo);
  });
});

const atalhosFiltrados = computed(() => {
  const valor = chatInput.value.trim().toLowerCase();
  if (!valor.startsWith('/')) return [];
  return atalhos.filter((a) => a.cmd.startsWith(valor) || a.texto.toLowerCase().includes(valor.slice(1)));
});

const campanhasManuais = computed(() => {
  return campanhas.value.filter((c) => (c.remetente || 'atendente') === 'atendente');
});

const campanhasAutomaticas = computed(() => {
  return campanhas.value.filter((c) => (c.remetente || 'atendente') === 'sistema');
});

const campanhasFiltradas = computed(() => {
  if (abaAtivaCampanhas.value === 'manuais') {
    return campanhasManuais.value;
  }

  if (filtroDestinatariosAutomaticas.value === 'visualizados') {
    return campanhasAutomaticas.value.filter((camp) => Number(camp?.visualizadas || 0) > 0);
  }

  return campanhasAutomaticas.value;
});

const destinatariosExibidos = (camp) => {
  const lista = Array.isArray(camp?.destinatarios) ? camp.destinatarios : [];
  if (abaAtivaCampanhas.value !== 'automaticas' || filtroDestinatariosAutomaticas.value !== 'visualizados') {
    return lista;
  }
  return lista.filter((dest) => !!dest?.lida);
};

const scrollChatParaFim = async () => {
  await nextTick();
  const el = chatMessagesEl.value;
  if (!el) return;
  el.scrollTop = el.scrollHeight;
};

const onChatImagemCarregada = async () => {
  await scrollChatParaFim();
};

const mostrarNotificacaoNovaMensagem = async (texto) => {
  toastNotificacao.value = texto;
  mostrarToastNotificacao.value = true;
  if (toastTimer) {
    clearTimeout(toastTimer);
  }
  toastTimer = window.setTimeout(() => {
    mostrarToastNotificacao.value = false;
  }, 4000);

  try {
    const AudioCtx = window.AudioContext || window.webkitAudioContext;
    if (!AudioCtx) return;
    const ctx = new AudioCtx();
    const oscillator = ctx.createOscillator();
    const gain = ctx.createGain();
    oscillator.type = 'sine';
    oscillator.frequency.value = 880;
    gain.gain.value = 0.05;
    oscillator.connect(gain);
    gain.connect(ctx.destination);
    oscillator.start();
    oscillator.stop(ctx.currentTime + 0.12);
  } catch {
    // noop
  }
};

const marcarMensagensLidasChamadoAtual = async () => {
  if (!chamadoAtualId.value) return;
  const chamadoId = String(chamadoAtualId.value);

  const existemNaoLidas = mensagens.value.some(
    (m) => String(m.chamado_id || '') === chamadoId && m.remetente === 'cliente' && !mensagemEstaLida(m),
  );
  if (!existemNaoLidas) return;

  mensagens.value = mensagens.value.map((m) => {
    if (String(m.chamado_id || '') !== chamadoId || m.remetente !== 'cliente') {
      return m;
    }
    return { ...m, lida: true };
  });

  try {
    await window.axios.post(withBase(`/api/atendente/chamados/${encodeURIComponent(chamadoId)}/marcar-lidas`));
  } catch {
    await carregarMensagens();
  }
};

const notificarDigitando = async (digitando = true) => {
  if (!chamadoAtualId.value) return;
  try {
    await window.axios.post(withBase(`/api/chamados/${encodeURIComponent(chamadoAtualId.value)}/digitando`), {
      origem: 'atendente',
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
  typingStopTimer = window.setTimeout(() => {
    notificarDigitando(false);
  }, 1800);
};

const carregarDigitandoAtendente = async () => {
  try {
    const { data } = await window.axios.get(withBase('/api/atendente/digitando'), {
      params: { t: Date.now() },
      headers: { 'Cache-Control': 'no-cache' },
    });
    digitandoPorChamado.value = (data?.success && data?.digitando && typeof data.digitando === 'object')
      ? data.digitando
      : {};
  } catch {
    digitandoPorChamado.value = {};
  }
};

watch(atalhosFiltrados, (lista) => {
  if (!lista.length) {
    shortcutsAberto.value = false;
    shortcutSelecionado.value = 0;
    return;
  }
  shortcutsAberto.value = true;
  if (shortcutSelecionado.value >= lista.length) {
    shortcutSelecionado.value = 0;
  }
});

watch(chamadoAtualId, async () => {
  if (window.innerWidth <= 768 && chamadoAtualId.value) {
    sidebarMobileHidden.value = true;
  }
  await scrollChatParaFim();
  await marcarMensagensLidasChamadoAtual();
  await carregarLoginEStatus();
  await carregarDigitandoAtendente();
});

watch(
  mensagensAtuais,
  async (novas, antigas) => {
    const idNovo = String(novas[novas.length - 1]?.id || '');
    const idAntigo = String(antigas?.[antigas.length - 1]?.id || '');
    if (novas.length !== (antigas?.length || 0) || idNovo !== idAntigo) {
      await scrollChatParaFim();
      await marcarMensagensLidasChamadoAtual();
    }
  },
  { deep: false },
);

watch(totalNaoLidas, (valor) => {
  document.title = valor > 0 ? `(${valor}) ${tituloBase}` : tituloBase;
  if (valor <= 0) {
    mostrarToastNotificacao.value = false;
  }
});

const carregarChamados = async () => {
  try {
    const { data } = await window.axios.get(withBase('/api/atendente/chamados'), {
      params: { t: Date.now() },
      headers: { 'Cache-Control': 'no-cache' },
    });
    if (!data?.success) return;

    chamados.value = data.chamados || [];

    if (chamadoAtualId.value && !chamados.value.find((c) => String(c.id) === String(chamadoAtualId.value))) {
      chamadoAtualId.value = '';
    }

    if (!chamadoAtualId.value && chamados.value.length > 0) {
      chamadoAtualId.value = String(chamados.value[0].id);
    }
  } catch {
    // noop
  }
};

const carregarMensagens = async () => {
  try {
    const mensagensAnteriores = Array.isArray(mensagens.value) ? mensagens.value : [];
    const mapaNaoLidasAntes = {};
    for (const msg of mensagensAnteriores) {
      if (msg?.remetente !== 'cliente' || mensagemEstaLida(msg)) continue;
      const id = String(msg?.chamado_id || '');
      if (!id) continue;
      mapaNaoLidasAntes[id] = (mapaNaoLidasAntes[id] || 0) + 1;
    }

    const { data } = await window.axios.get(withBase('/api/atendente/mensagens'), {
      params: { t: Date.now() },
      headers: { 'Cache-Control': 'no-cache' },
    });
    if (data?.success) {
      mensagens.value = Array.isArray(data.mensagens) ? data.mensagens : [];

      const mapaNaoLidasDepois = {};
      for (const msg of mensagens.value) {
        if (msg?.remetente !== 'cliente' || mensagemEstaLida(msg)) continue;
        const id = String(msg?.chamado_id || '');
        if (!id) continue;
        mapaNaoLidasDepois[id] = (mapaNaoLidasDepois[id] || 0) + 1;
      }

      if (carregamentoMensagensInicializado.value) {
        let chamadoComNovaMsg = '';
        for (const [id, qtd] of Object.entries(mapaNaoLidasDepois)) {
          const anterior = Number(mapaNaoLidasAntes[id] || 0);
          if (qtd > anterior) {
            chamadoComNovaMsg = id;
            break;
          }
        }

        if (chamadoComNovaMsg) {
          const chamado = chamados.value.find((c) => String(c.id) === chamadoComNovaMsg);
          const nomeCliente = String(chamado?.cliente_nome || 'Cliente');
          await mostrarNotificacaoNovaMensagem(`Nova mensagem de ${nomeCliente}`);
        }
      } else {
        carregamentoMensagensInicializado.value = true;
      }

      await carregarDigitandoAtendente();
    }
  } catch {
    // noop
  }
};

const carregarCampanhas = async () => {
  try {
    const { data } = await window.axios.get(withBase('/api/atendente/campanhas'));
    campanhas.value = data?.success ? (data.campanhas || []) : [];
  } catch {
    campanhas.value = [];
  }
};

const selecionarChamado = (id) => {
  chamadoAtualId.value = String(id);
  busca.value = '';
  mostrarToastNotificacao.value = false;
};

const carregarLoginEStatus = async () => {
  loginSgp.value = '';
  pppoeStatus.value = null;
  if (!chamadoAtual.value?.cliente_cpf) return;

  try {
    const { data } = await window.axios.get(withBase('/api/atendente/sgp-login'), {
      params: { cpf: chamadoAtual.value.cliente_cpf, contrato_id: chamadoAtual.value.contrato_id || '' },
    });
    loginSgp.value = String(data?.login || '');
    const telefone = String(data?.telefone || '').trim();
    const endereco = String(data?.endereco || '').trim();
    if (telefone || endereco) {
      chamados.value = chamados.value.map((c) => {
        if (String(c.id) !== String(chamadoAtualId.value)) return c;
        return {
          ...c,
          cliente_telefone: telefone || c.cliente_telefone || '',
          cliente_endereco: endereco || c.cliente_endereco || '',
        };
      });
    }
  } catch {
    loginSgp.value = '';
  }

  if (!loginSgp.value) return;

  try {
    pppoeStatus.value = { status: 'verificando' };
    const { data } = await window.axios.get(withBase('/api/atendente/mikrotik-status'), {
      params: { login: loginSgp.value },
    });
    if (data?.success) {
      pppoeStatus.value = data;
    }
  } catch {
    pppoeStatus.value = { status: 'erro' };
  }
};

const enviarMensagem = async () => {
  if (!chamadoAtualId.value || enviando.value) return;
  const texto = chatInput.value.trim();
  if (!texto && !arquivoChat.value) return;

  enviando.value = true;
  erro.value = '';

  try {
    const fd = new FormData();
    if (texto) fd.append('mensagem', texto);
    if (arquivoChat.value) fd.append('arquivo', arquivoChat.value);
    fd.append('origem', 'atendente');

    const { data } = await window.axios.post(
      withBase(`/api/chamados/${encodeURIComponent(chamadoAtualId.value)}/mensagens`),
      fd,
    );

    if (!data?.success) {
      erro.value = data?.erro || 'Falha ao enviar mensagem.';
      return;
    }

    chatInput.value = '';
    await notificarDigitando(false);
    arquivoChat.value = null;
    if (arquivoChatPreviewUrl.value) {
      URL.revokeObjectURL(arquivoChatPreviewUrl.value);
      arquivoChatPreviewUrl.value = '';
    }
    if (inputArquivoChat.value) {
      inputArquivoChat.value.value = '';
    }
    shortcutsAberto.value = false;
    await carregarMensagens();
    await carregarChamados();
  } catch (e) {
    erro.value = e?.response?.data?.erro || 'Falha ao enviar mensagem.';
  } finally {
    enviando.value = false;
  }
};

const enviarComando = async (tipo) => {
  if (!chamadoAtualId.value || enviando.value) return;
  enviando.value = true;
  erro.value = '';

  try {
    const fd = new FormData();
    fd.append('comando', tipo);
    fd.append('origem', 'atendente');

    const { data } = await window.axios.post(
      withBase(`/api/chamados/${encodeURIComponent(chamadoAtualId.value)}/mensagens`),
      fd,
    );

    if (!data?.success) {
      erro.value = data?.erro || 'Falha ao executar comando.';
      return;
    }

    await carregarMensagens();
    await carregarChamados();
  } catch (e) {
    erro.value = e?.response?.data?.erro || 'Falha ao executar comando.';
  } finally {
    enviando.value = false;
  }
};

const excluirMensagem = async (msg) => {
  if (!msg?.id) return;
  if (!window.confirm('Deseja excluir esta mensagem?')) return;

  try {
    const { data } = await window.axios.delete(withBase(`/api/mensagens/${encodeURIComponent(msg.id)}`), {
      data: { origem: 'atendente' },
    });
    if (data?.success) {
      await carregarMensagens();
    }
  } catch {
    // noop
  }
};

const encerrarChamado = async () => {
  if (!chamadoAtualId.value) return;
  if (!window.confirm(`Tem certeza que deseja encerrar o atendimento de ${chamadoAtual.value?.cliente_nome || 'Cliente'}?`)) {
    return;
  }

  try {
    const { data } = await window.axios.post(withBase(`/api/chamados/${encodeURIComponent(chamadoAtualId.value)}/encerrar`));
    if (!data?.success) return;

    chamadoAtualId.value = '';
    await carregarChamados();
    await carregarMensagens();
  } catch {
    // noop
  }
};

const onSelecionarArquivoChat = (event) => {
  if (arquivoChatPreviewUrl.value) {
    URL.revokeObjectURL(arquivoChatPreviewUrl.value);
    arquivoChatPreviewUrl.value = '';
  }
  arquivoChat.value = event.target.files?.[0] || null;
  if (arquivoChat.value && String(arquivoChat.value.type || '').startsWith('image/')) {
    arquivoChatPreviewUrl.value = URL.createObjectURL(arquivoChat.value);
  }
};

const removerArquivoChat = () => {
  arquivoChat.value = null;
  if (arquivoChatPreviewUrl.value) {
    URL.revokeObjectURL(arquivoChatPreviewUrl.value);
    arquivoChatPreviewUrl.value = '';
  }
  if (inputArquivoChat.value) {
    inputArquivoChat.value.value = '';
  }
};

const copiarTexto = async (texto) => {
  if (!texto) return;
  try {
    await navigator.clipboard.writeText(String(texto));
    window.alert('Copiado com sucesso!');
  } catch {
    window.alert('Nao foi possivel copiar.');
  }
};

const abrirLink = (url) => {
  if (!url) return;
  const destino = String(url).trim();
  if (!destino) return;

  const link = document.createElement('a');
  link.href = destino;
  link.target = '_blank';
  link.rel = 'noopener noreferrer';
  link.style.display = 'none';
  document.body.appendChild(link);
  link.click();
  document.body.removeChild(link);
};

const acaoMensagemBotao = (msg) => {
  const tipo = String(msg?.comando_tipo || '');
  if (tipo === 'pix') {
    return () => copiarTexto(msg?.comando_url || msg?.comando_texto || '');
  }
  if (tipo === 'liberar') {
    return () => copiarTexto(msg?.comando_texto || '');
  }

  return () => {
    const alvo = msg?.comando_url || '';
    if (alvo && /^https?:\/\//i.test(String(alvo))) {
      abrirLink(alvo);
      return;
    }
    if (alvo) {
      copiarTexto(alvo);
    }
  };
};

const labelMensagemBotao = (msg) => {
  const tipo = String(msg?.comando_tipo || '');
  if (tipo === 'pix') return 'Copiar Codigo PIX';
  if (tipo === 'liberar') return String(msg?.comando_texto || 'Liberar Sinal');
  if (tipo === 'boleto') {
    const alvo = String(msg?.comando_url || '');
    if (alvo && /^https?:\/\//i.test(alvo)) return String(msg?.comando_texto || 'Visualizar Boleto');
    if (alvo) return 'Copiar Codigo de Barras';
    return String(msg?.comando_texto || 'Boleto');
  }
  return String(msg?.comando_texto || 'Abrir');
};

const classeBotaoMensagem = (msg) => {
  const tipo = String(msg?.comando_tipo || '');
  if (tipo === 'pix') return 'chat-botao-acao chat-botao-pix';
  if (tipo === 'liberar') return 'chat-botao-acao chat-botao-liberar';
  return 'chat-botao-acao chat-botao-boleto';
};

const abrirHistoricoCliente = () => {
  const cpf = String(chamadoAtual.value?.cliente_cpf || '');
  if (!cpf) return;
  window.open(withBase(`/historico-atendimentos.php?cpf=${encodeURIComponent(cpf)}`), '_blank', 'noopener');
};

const toggleTheme = () => {
  darkMode.value = !darkMode.value;
  localStorage.setItem('chat-theme', darkMode.value ? 'dark' : 'light');
  document.body.classList.toggle('dark', darkMode.value);
};

const voltarParaLista = () => {
  sidebarMobileHidden.value = false;
};

const usarAtalho = (texto) => {
  chatInput.value = texto;
  shortcutsAberto.value = false;
};

const onInputTeclado = (event) => {
  if (!shortcutsAberto.value || atalhosFiltrados.value.length === 0) {
    if (event.key === 'Enter' && !event.shiftKey) {
      event.preventDefault();
      enviarMensagem();
    }
    return;
  }

  if (event.key === 'ArrowDown') {
    event.preventDefault();
    shortcutSelecionado.value = (shortcutSelecionado.value + 1) % atalhosFiltrados.value.length;
    return;
  }

  if (event.key === 'ArrowUp') {
    event.preventDefault();
    shortcutSelecionado.value = shortcutSelecionado.value <= 0
      ? atalhosFiltrados.value.length - 1
      : shortcutSelecionado.value - 1;
    return;
  }

  if (event.key === 'Tab') {
    event.preventDefault();
    const item = atalhosFiltrados.value[shortcutSelecionado.value];
    if (item) usarAtalho(item.texto);
    return;
  }

  if (event.key === 'Escape') {
    shortcutsAberto.value = false;
    return;
  }

  if (event.key === 'Enter' && !event.shiftKey) {
    event.preventDefault();
    const item = atalhosFiltrados.value[shortcutSelecionado.value];
    if (item) {
      usarAtalho(item.texto);
      return;
    }
    enviarMensagem();
  }
};

const fecharImagemModal = () => {
  imageModalAberto.value = false;
  imageModalUrl.value = '';
};

const abrirModalCampanha = () => {
  campanhaTexto.value = '';
  campanhaArquivo.value = null;
  campanhaModalAberto.value = true;
};

const fecharModalCampanha = () => {
  campanhaModalAberto.value = false;
  campanhaTexto.value = '';
  campanhaArquivo.value = null;
};

const onSelecionarArquivoCampanha = (event) => {
  campanhaArquivo.value = event.target.files?.[0] || null;
};

const enviarCampanha = async () => {
  const texto = campanhaTexto.value.trim();
  if (!texto || campanhaEnviando.value) return;

  if (!window.confirm('Deseja enviar esta mensagem para todos os clientes com chamados em aberto?')) {
    return;
  }

  campanhaEnviando.value = true;
  loadingUpload.value = true;

  try {
    const fd = new FormData();
    fd.append('mensagem', texto);
    if (campanhaArquivo.value) {
      fd.append('arquivo', campanhaArquivo.value);
    }

    const { data } = await window.axios.post(withBase('/api/atendente/campanhas'), fd);
    if (data?.success) {
      window.alert('Campanha enviada com sucesso!');
      fecharModalCampanha();
      await carregarCampanhas();
    } else {
      window.alert(data?.erro || 'Falha ao enviar campanha.');
    }
  } catch {
    window.alert('Falha ao enviar campanha.');
  } finally {
    campanhaEnviando.value = false;
    loadingUpload.value = false;
  }
};

const abrirGerenciarCampanhas = async () => {
  gerenciarModalAberto.value = true;
  await carregarCampanhas();
};

const fecharGerenciarCampanhas = () => {
  gerenciarModalAberto.value = false;
};

const editarCampanha = async (id) => {
  try {
    const { data } = await window.axios.get(withBase(`/api/atendente/campanhas/${encodeURIComponent(id)}`));
    if (!data?.success || !data?.campanha) {
      window.alert('Campanha nao encontrada.');
      return;
    }

    const novoTexto = window.prompt('Editar mensagem da campanha:', String(data.campanha.mensagem || ''));
    if (novoTexto === null) return;

    const texto = novoTexto.trim();
    if (!texto) {
      window.alert('A mensagem nao pode ficar vazia.');
      return;
    }

    const update = await window.axios.put(withBase(`/api/atendente/campanhas/${encodeURIComponent(id)}`), { mensagem: texto });
    if (update?.data?.success) {
      window.alert('Campanha atualizada com sucesso!');
      await carregarCampanhas();
      return;
    }

    window.alert(update?.data?.erro || 'Falha ao atualizar campanha.');
  } catch {
    window.alert('Falha ao atualizar campanha.');
  }
};

const excluirCampanha = async (id) => {
  if (!window.confirm('Tem certeza que deseja excluir esta campanha?')) return;
  try {
    const { data } = await window.axios.delete(withBase(`/api/atendente/campanhas/${encodeURIComponent(id)}`));
    if (data?.success) {
      await carregarCampanhas();
      return;
    }
    window.alert(data?.erro || 'Falha ao excluir campanha.');
  } catch {
    window.alert('Falha ao excluir campanha.');
  }
};

const excluirTodasCampanhasAutomaticas = async () => {
  const total = campanhasAutomaticas.value.length;
  if (total === 0) {
    window.alert('Não há campanhas automáticas para excluir.');
    return;
  }
  
  const mensagem = `Tem certeza que deseja excluir TODAS as ${total} campanhas automáticas?\n\nEsta ação não pode ser desfeita!`;
  if (!window.confirm(mensagem)) return;
  
  excluindoCampanhasAutomaticas.value = true;
  try {
    const { data } = await window.axios.delete(withBase('/api/atendente/campanhas-automaticas'));
    if (data?.success) {
      await carregarCampanhas();
      window.alert(`${total} campanhas automáticas foram excluídas com sucesso!`);
      return;
    }
    window.alert(data?.erro || 'Falha ao excluir campanhas.');
  } catch {
    window.alert('Falha ao excluir campanhas.');
  } finally {
    excluindoCampanhasAutomaticas.value = false;
  }
};

const handleResize = () => {
  if (window.innerWidth > 768) {
    sidebarMobileHidden.value = false;
  }
};

onMounted(async () => {
  document.title = tituloBase;
  darkMode.value = localStorage.getItem('chat-theme') === 'dark';
  document.body.classList.toggle('dark', darkMode.value);

  await carregarChamados();
  await carregarMensagens();
  await carregarCampanhas();

  timerChamados = window.setInterval(() => {
    carregarChamados();
  }, 5000);

  timerMensagens = window.setInterval(() => {
    carregarMensagens();
  }, 3000);

  window.addEventListener('resize', handleResize);
});

onUnmounted(() => {
  notificarDigitando(false);
  if (timerChamados) clearInterval(timerChamados);
  if (timerMensagens) clearInterval(timerMensagens);
  if (toastTimer) clearTimeout(toastTimer);
  if (typingStopTimer) clearTimeout(typingStopTimer);
  if (arquivoChatPreviewUrl.value) {
    URL.revokeObjectURL(arquivoChatPreviewUrl.value);
    arquivoChatPreviewUrl.value = '';
  }
  window.removeEventListener('resize', handleResize);
  document.body.classList.remove('dark');
  document.title = tituloBase;
});
</script>

<template>
  <Head title="Painel de Atendimento - VOLFIBRA" />

  <div class="atendente-container">
    <aside class="sidebar" :class="{ 'mobile-hidden': sidebarMobileHidden }">
      <div class="sidebar-header">
        <h1>Central de Atendimento</h1>
        <p class="sidebar-subtitle">Gerenciamento de Chamados</p>

        <div class="atendente-box">
          <div class="atendente-top">
            <span class="atendente-name"><i class="fas fa-user-circle" /> {{ atendenteAtual }}</span>
            <button class="theme-toggle" type="button" @click="toggleTheme">
              <i class="fas" :class="darkMode ? 'fa-sun' : 'fa-moon'" />
              <span>{{ darkMode ? 'Light' : 'Dark' }}</span>
            </button>
          </div>
          <div class="atendente-links">
            <a :href="withBase('/configuracoes.php')"><i class="fas fa-cog" /> Configuracoes</a>
            <a v-if="isAdmin" :href="withBase('/vencimentos-dashboard.php')"><i class="fas fa-calendar-check" /> Vencimentos</a>
            <Link :href="withBase('/logout-atendente.php')" method="post" as="button" class="link-logout">
              <i class="fas fa-sign-out-alt" /> Sair
            </Link>
          </div>
        </div>

        <button class="campanha-btn" type="button" @click="abrirModalCampanha">
          <i class="fas fa-bullhorn" />
          Enviar Campanha
        </button>

        <button class="gerenciar-btn" type="button" @click="abrirGerenciarCampanhas">
          <i class="fas fa-list-ul" />
          Gerenciar Campanhas
        </button>

        <a :href="withBase('/historico-atendimentos.php')" class="gerenciar-btn historico-btn">
          <i class="fas fa-history" />
          Historico de Atendimentos
        </a>
      </div>

      <div class="busca-cliente-container">
        <div class="busca-cliente-wrapper">
          <i class="fas fa-search busca-cliente-icon" />
          <input
            v-model="busca"
            type="text"
            class="busca-cliente-input"
            placeholder="Buscar conversas por nome, ID ou descricao..."
            autocomplete="off"
          >
          <button v-if="busca" class="busca-cliente-clear" type="button" @click="busca = ''">
            <i class="fas fa-times" />
          </button>
        </div>
      </div>

      <div class="sidebar-chamados">
        <div v-if="chamadosOrdenados.length === 0" class="empty-chamados">
          <i class="fas fa-inbox" />
          <p>Nenhum chamado aberto</p>
        </div>

        <button
          v-for="ch in chamadosOrdenados"
          :key="ch.id"
          type="button"
          class="chamado-item"
          :class="{ active: String(ch.id) === String(chamadoAtualId), 'chamado-item-unread': ch._unread > 0 }"
          @click="selecionarChamado(ch.id)"
        >
          <div class="chamado-item-header">
            <span class="chamado-item-id">#{{ ch.id }}</span>
            <div class="chamado-item-tags">
              <span v-if="ch._unread > 0" class="chamado-item-unread-badge">{{ ch._unread }}</span>
              <span class="chamado-item-tipo">{{ String(ch.tipo || '').toUpperCase() }}</span>
            </div>
          </div>
          <div class="chamado-item-cliente">{{ ch.cliente_nome }}</div>
          <div class="chamado-item-preview">{{ ch._preview || 'Sem mensagens' }}</div>
          <div class="chamado-item-time-row">
            <div class="chamado-item-time"><i class="fas fa-clock" /> {{ dataBr(ch._ultimaData || ch.data_criacao) }}</div>
            <span v-if="digitandoPorChamado[String(ch.id)]" class="chamado-item-typing">
              <i class="fas fa-ellipsis-h" />
              Digitando...
            </span>
          </div>
        </button>
      </div>
    </aside>

    <section class="chat-area">
      <div v-if="!chamadoAtual" class="chat-area-empty">
        <i class="fas fa-comments" />
        <h3>Selecione um chamado</h3>
        <p>Escolha um chamado da lista para iniciar o atendimento</p>
      </div>

      <template v-else>
        <div class="chat-header">
          <button class="mobile-back-btn" type="button" @click="voltarParaLista">
            <i class="fas fa-arrow-left" /> Voltar aos chamados
          </button>

          <div class="chat-header-top">
            <div class="chat-header-cliente">{{ chamadoAtual.cliente_nome }}</div>

            <div class="chat-header-meta">
              <div class="chat-header-row">
                <span class="chat-header-value"><strong>Tipo:</strong> {{ chamadoAtual.tipo }}</span>
                <template v-if="loginSgp">
                  <span class="chat-header-value"><strong>Login:</strong> <span class="chat-login-highlight">{{ loginSgp }}</span></span>
                </template>
              </div>

              <div class="chat-header-row">
                <span class="chat-header-label"><strong>Status:</strong></span>
                <template v-if="pppoeStatus?.status === 'conectado'">
                  <span class="pppoe-status-badge pppoe-conectado"><i class="fas fa-wifi" /> Conectado</span>
                </template>
                <template v-else-if="pppoeStatus?.status === 'desconectado'">
                  <span class="pppoe-status-badge pppoe-desconectado"><i class="fas fa-times-circle" /> Desconectado</span>
                </template>
                <template v-else-if="pppoeStatus?.status === 'sem_servidores'">
                  <span class="pppoe-status-badge pppoe-buscando"><i class="fas fa-exclamation-triangle" /> Sem servidores</span>
                </template>
                <template v-else-if="pppoeStatus?.status === 'verificando'">
                  <span class="pppoe-status-badge pppoe-verificando"><i class="fas fa-circle-notch fa-spin" /> Verificando...</span>
                </template>
                <template v-else>
                  <span class="chat-header-chip">-</span>
                </template>
              </div>

              <div class="chat-header-row">
                <span class="chat-header-label"><strong>Uptime:</strong></span>
                <span class="chat-header-chip">{{ pppoeStatus?.status === 'conectado' ? (pppoeStatus?.uptime_formatado || '-') : '-' }}</span>
              </div>

              <div class="chat-header-row">
                <span class="chat-header-label"><strong>IP:</strong></span>
                <span class="chat-header-chip">
                  <template v-if="pppoeStatus?.status === 'conectado' && pppoeStatus?.ip">
                    {{ pppoeStatus.ip }}
                    <span v-if="pppoeStatus.ip.startsWith('10.24.')" style="color: #ef4444; font-weight: bold;"> (Bloqueado)</span>
                  </template>
                  <template v-else>-</template>
                </span>
              </div>

              <div class="chat-header-row">
                <span class="chat-header-label"><strong>Servidor:</strong></span>
                <span class="chat-header-chip">{{ pppoeStatus?.servidor || '-' }}</span>
              </div>
            </div>
          </div>

          <div class="chat-header-row chat-header-row-dados">
            <span class="chat-header-label"><strong>Dados:</strong></span>
            <div class="chat-header-contact chat-header-contact-plain">
              <span><strong>Telefone:</strong> {{ chamadoAtual.cliente_telefone || 'Nao informado' }}</span>
              <span><strong>Endereco:</strong> {{ chamadoAtual.cliente_endereco || 'Nao informado' }}</span>
            </div>
          </div>
          <button class="mobile-toggle-atalhos" type="button" @click="shortcutsAberto = !shortcutsAberto">
            <i class="fas" :class="shortcutsAberto ? 'fa-chevron-up' : 'fa-ellipsis-h'" /> {{ shortcutsAberto ? 'Ocultar' : 'Acoes' }}
          </button>

          <div class="chat-atalhos" :class="{ 'mobile-expanded': shortcutsAberto }">
            <button class="btn-atalho btn-atalho-boleto" type="button" @click="enviarComando('boleto')">
              <i class="fas fa-barcode" /> Enviar Boleto
            </button>
            <button class="btn-atalho btn-atalho-pix" type="button" @click="enviarComando('pix')">
              <i class="fas fa-qrcode" /> Enviar PIX
            </button>
            <button class="btn-atalho btn-atalho-liberar" type="button" @click="enviarComando('liberar')">
              <i class="fas fa-wifi" /> Liberar Sinal
            </button>
            <button class="btn-atalho btn-atalho-historico" type="button" @click="abrirHistoricoCliente">
              <i class="fas fa-history" /> Ver Historico
            </button>
            <button class="btn-atalho btn-atalho-encerrar" type="button" @click="encerrarChamado">
              <i class="fas fa-check-circle" /> Encerrar Chamado
            </button>
            <span v-if="digitandoChamadoAtual" class="chat-typing-toolbar">
              <i class="fas fa-ellipsis-h" />
              {{ digitandoChamadoAtual.nome || 'Cliente' }} digitando...
            </span>
          </div>
        </div>

        <div ref="chatMessagesEl" class="chat-messages">
          <div
            v-for="msg in mensagensAtuais"
            :key="msg.id"
            class="chat-message"
            :class="msg.remetente === 'cliente' ? 'cliente' : 'atendente'"
          >
            <div class="msg-row-wrapper" :class="msg.remetente === 'cliente' ? '' : 'right'">
              <button
                v-if="msg.remetente !== 'cliente'"
                type="button"
                class="msg-delete-btn"
                title="Excluir mensagem"
                @click="excluirMensagem(msg)"
              >
                <i class="fas fa-trash-alt" />
              </button>

              <div class="chat-message-bubble">
                <div class="chat-message-sender">{{ msg.remetente === 'cliente' ? chamadoAtual.cliente_nome : (msg.remetente_nome || atendenteAtual) }}</div>

                <div v-if="msg.apagada" class="chat-message-text apagada">
                  <i class="fas fa-ban" /> Mensagem apagada
                </div>

                <template v-else>
                  <div v-if="msg.tipo !== 'arquivo' && msg.tipo !== 'botao'" class="chat-message-text">{{ msg.mensagem }}</div>

                  <template v-if="msg.tipo === 'arquivo'">
                    <div class="chat-file-name">
                      <i class="fas" :class="String(msg?.arquivo_tipo || '').toLowerCase() === 'pdf' ? 'fa-file-pdf' : 'fa-paperclip'" />
                      <span>{{ msg.arquivo_nome || 'Arquivo enviado' }}</span>
                    </div>
                    <img
                      v-if="ehImagem(msg)"
                      :src="arquivoHref(msg.arquivo_url)"
                      class="chat-message-image"
                      alt="Imagem"
                      @load="onChatImagemCarregada"
                      @click="abrirImagemModal(arquivoHref(msg.arquivo_url))"
                    >
                    <a v-else :href="arquivoHref(msg.arquivo_url)" target="_blank" class="chat-file-link">Abrir arquivo</a>
                  </template>

                  <template v-if="msg.tipo === 'botao'">
                    <div class="chat-message-text">{{ msg.mensagem }}</div>
                    <button :class="classeBotaoMensagem(msg)" type="button" @click="acaoMensagemBotao(msg)">
                      <i class="fas" :class="msg.comando_tipo === 'pix' ? 'fa-qrcode' : (msg.comando_tipo === 'liberar' ? 'fa-wifi' : 'fa-barcode')" />
                      {{ labelMensagemBotao(msg) }}
                    </button>
                  </template>
                </template>

                <div class="chat-message-time">{{ horaBr(msg.data_envio) }}</div>
              </div>
            </div>
          </div>
        </div>

        <div class="chat-input-container">
          <div v-if="shortcutsAberto && atalhosFiltrados.length > 0" class="shortcuts-popup active">
            <div class="shortcuts-popup-header"><i class="fas fa-bolt" /> Atalhos rapidos</div>
            <button
              v-for="(a, idx) in atalhosFiltrados"
              :key="a.cmd"
              type="button"
              class="shortcut-item"
              :class="{ selected: idx === shortcutSelecionado }"
              @click="usarAtalho(a.texto)"
              @mouseenter="shortcutSelecionado = idx"
            >
              <span class="shortcut-cmd">{{ a.cmd }}</span>
              <span class="shortcut-text">{{ a.texto }}</span>
            </button>
          </div>

          <div v-if="arquivoChat" class="chat-file-pending-wrap">
            <div class="chat-file-pending-chip">
              <i class="fas" :class="String(arquivoChat?.type || '').toLowerCase().includes('pdf') ? 'fa-file-pdf' : 'fa-file-image'" />
              <span>{{ arquivoChat.name }}</span>
              <button type="button" class="chat-file-pending-remove" @click="removerArquivoChat">
                <i class="fas fa-times" />
              </button>
            </div>
            <div v-if="arquivoChatPreviewUrl" class="chat-file-pending-preview">
              <img :src="arquivoChatPreviewUrl" alt="Preview do anexo">
            </div>
          </div>

          <input id="chatFile" ref="inputArquivoChat" type="file" accept="image/*,.pdf" class="hidden" @change="onSelecionarArquivoChat">
          <label for="chatFile" class="chat-attach-btn">
            <i class="fas fa-paperclip" />
          </label>

          <div class="chat-input-wrapper">
            <textarea
              v-model="chatInput"
              class="chat-input"
              placeholder="Digite sua resposta..."
              rows="1"
              @input="onDigitacaoLocal"
              @keydown="onInputTeclado"
              @blur="setTimeout(() => { shortcutsAberto = false; }, 150)"
            />
          </div>

          <button class="chat-input-btn" type="button" :disabled="enviando" @click="enviarMensagem">
            <i class="fas fa-paper-plane" />
          </button>
        </div>
      </template>
    </section>
  </div>

  <div v-if="erro" class="chat-error">{{ erro }}</div>
  <div v-if="mostrarToastNotificacao" class="chat-notificacao-nova">
    <i class="fas fa-bell" />
    {{ toastNotificacao }}
  </div>

  <div class="image-modal" :class="{ active: imageModalAberto }" @click.self="fecharImagemModal">
    <button class="image-modal-close" type="button" @click="fecharImagemModal">
      <i class="fas fa-times" />
    </button>
    <img :src="imageModalUrl" class="image-modal-content" alt="Imagem ampliada">
  </div>

  <div class="modal-campanha" :class="{ active: campanhaModalAberto }" @click.self="fecharModalCampanha">
    <div class="modal-campanha-content">
      <div class="modal-campanha-header">
        <h2><i class="fas fa-bullhorn" /> Enviar Campanha</h2>
        <button class="modal-campanha-close" type="button" @click="fecharModalCampanha"><i class="fas fa-times" /></button>
      </div>

      <div class="modal-campanha-body">
        <div class="modal-campanha-info">
          <i class="fas fa-info-circle" />
          <strong>Atencao:</strong> esta mensagem sera enviada para todos os chamados em aberto.
        </div>

        <div class="form-group">
          <label class="form-label"><i class="fas fa-comment-dots" /> Mensagem da campanha *</label>
          <textarea v-model="campanhaTexto" class="form-textarea" placeholder="Digite a mensagem da campanha..." />
        </div>

        <div class="form-group">
          <label class="form-label"><i class="fas fa-paperclip" /> Anexo (opcional)</label>
          <label class="form-file-wrapper">
            <input class="form-file-input" type="file" accept="image/*,.pdf" @change="onSelecionarArquivoCampanha">
            <div class="form-file-label">
              <i class="fas fa-cloud-upload-alt form-file-icon" />
              <div class="form-file-text"><strong>Clique aqui</strong> para anexar arquivo</div>
            </div>
            <div v-if="campanhaArquivo" class="form-file-name">{{ campanhaArquivo.name }}</div>
          </label>
        </div>

        <div class="modal-campanha-actions">
          <button class="btn-cancelar" type="button" @click="fecharModalCampanha">Cancelar</button>
          <button class="btn-enviar-campanha" type="button" :disabled="campanhaEnviando" @click="enviarCampanha">
            <i class="fas" :class="campanhaEnviando ? 'fa-spinner fa-spin' : 'fa-paper-plane'" />
            {{ campanhaEnviando ? 'Enviando...' : 'Enviar para Todos' }}
          </button>
        </div>
      </div>
    </div>
  </div>

  <div class="modal-gerenciar" :class="{ active: gerenciarModalAberto }" @click.self="fecharGerenciarCampanhas">
    <div class="modal-gerenciar-content">
      <div class="modal-gerenciar-header">
        <h2><i class="fas fa-list-ul" /> Gerenciar Campanhas</h2>
        <button class="modal-campanha-close" type="button" @click="fecharGerenciarCampanhas"><i class="fas fa-times" /></button>
      </div>

      <div class="campanhas-tabs">
        <button 
          class="campanhas-tab"
          :class="{ active: abaAtivaCampanhas === 'manuais' }"
          type="button"
          @click="abaAtivaCampanhas = 'manuais'"
        >
          <i class="fas fa-user-tie" /> Campanhas Manuais ({{ campanhasManuais.length }})
        </button>
        <button 
          class="campanhas-tab"
          :class="{ active: abaAtivaCampanhas === 'automaticas' }"
          type="button"
          @click="abaAtivaCampanhas = 'automaticas'"
        >
          <i class="fas fa-robot" /> Mensagens Automáticas ({{ campanhasAutomaticas.length }})
        </button>
      </div>

      <div v-if="abaAtivaCampanhas === 'automaticas' && campanhasAutomaticas.length > 0 && isAdmin" class="campanhas-actions-top">
        <label class="campanhas-filtro-select">
          <span>Destinatarios</span>
          <select v-model="filtroDestinatariosAutomaticas">
            <option value="todos">Todos</option>
            <option value="visualizados">Somente visualizados</option>
          </select>
        </label>
        <button 
          class="btn-excluir-todas" 
          type="button" 
          :disabled="excluindoCampanhasAutomaticas"
          @click="excluirTodasCampanhasAutomaticas"
        >
          <i class="fas" :class="excluindoCampanhasAutomaticas ? 'fa-spinner fa-spin' : 'fa-trash-alt'" />
          {{ excluindoCampanhasAutomaticas ? 'Excluindo...' : 'Excluir Todas as Automáticas' }}
        </button>
      </div>

      <div class="modal-gerenciar-body">
        <div v-if="campanhasFiltradas.length === 0" class="empty-chamados">
          <i class="fas fa-inbox" />
          <p v-if="abaAtivaCampanhas === 'manuais'">Nenhuma campanha manual enviada ainda</p>
          <p v-else>Nenhuma mensagem automática enviada ainda</p>
        </div>

        <div v-for="camp in campanhasFiltradas" :key="camp.id" class="campanha-lista-item">
          <div class="campanha-lista-item-header">
            <div>
              <h4>
                <i v-if="camp.remetente === 'sistema'" class="fas fa-robot" style="color: #3b82f6;" />
                <i v-else class="fas fa-user-tie" style="color: #6366f1;" />
                {{ camp.titulo || 'Campanha' }}
              </h4>
              <p>
                <i class="fas fa-clock" /> {{ dataBr(camp.data_envio) }}
                <span v-if="camp.remetente_nome" style="margin-left: 8px;">
                  • {{ camp.remetente_nome }}
                </span>
              </p>
            </div>
            <div v-if="abaAtivaCampanhas === 'manuais' && isAdmin" class="campanha-lista-actions">
              <button class="btn-editar-campanha" type="button" @click="editarCampanha(camp.id)">
                <i class="fas fa-edit" /> Editar
              </button>
              <button class="btn-excluir-campanha" type="button" @click="excluirCampanha(camp.id)">
                <i class="fas fa-trash" /> Excluir
              </button>
            </div>
          </div>

          <p class="campanha-msg">{{ camp.mensagem }}</p>
          
          <div v-if="camp.arquivo_url" class="campanha-anexo-box">
            <div v-if="ehImagemUrl(camp.arquivo_url)" class="campanha-imagem-preview" @click="abrirImagemModal(camp.arquivo_url)">
              <img :src="arquivoHref(camp.arquivo_url)" :alt="camp.titulo || 'Imagem da campanha'" onerror="console.error('Erro ao carregar imagem:', this.src)" />
              <div class="campanha-imagem-overlay">
                <i class="fas fa-search-plus" />
                <span>Clique para ampliar</span>
              </div>
            </div>
            <a v-else-if="ehPdfUrl(camp.arquivo_url)" :href="arquivoHref(camp.arquivo_url)" target="_blank" class="campanha-pdf-link">
              <i class="fas fa-file-pdf" />
              <span>Visualizar PDF anexado</span>
              <i class="fas fa-external-link-alt" />
            </a>
            <a v-else :href="arquivoHref(camp.arquivo_url)" target="_blank" class="campanha-arquivo-link">
              <i class="fas fa-paperclip" />
              <span>Arquivo anexado</span>
              <i class="fas fa-download" />
            </a>
          </div>

          <div class="campanha-stats">
            <span><i class="fas fa-users" /> {{ camp.total || 0 }} destinatarios</span>
            <span :class="(camp.visualizadas || 0) > 0 ? 'campanha-stat-visualizadas-ativo' : 'campanha-stat-visualizadas-inativo'">
              <i class="fas fa-envelope-open" />
              {{ camp.visualizadas || 0 }} {{ (camp.visualizadas || 0) > 0 ? 'Visualizada' : 'visualizadas' }}
            </span>
          </div>

          <div v-if="camp.destinatarios?.length" class="campanha-destinatarios">
            <div class="campanha-destinatarios-header">
              <p class="campanha-destinatarios-title">
                <i class="fas fa-address-card" />
                {{ destinatariosExibidos(camp).length === 1 ? 'Destinatario' : 'Destinatarios' }}
              </p>
            </div>
            <div class="campanha-destinatarios-lista">
              <span
                v-for="dest in destinatariosExibidos(camp)"
                :key="`${camp.id}-${dest.cpf}`"
                class="campanha-destinatario-chip"
                :class="{ visualizado: !!dest.lida }"
              >
                {{ dest.nome || 'Cliente' }} • {{ formatarCPF(dest.cpf) }}
              </span>
            </div>
            <p
              v-if="abaAtivaCampanhas === 'automaticas' && filtroDestinatariosAutomaticas === 'visualizados' && destinatariosExibidos(camp).length === 0"
              class="campanha-destinatarios-vazio"
            >
              Nenhum cliente visualizou esta notificacao ainda.
            </p>
          </div>
        </div>
      </div>
    </div>
  </div>

  <div class="upload-loading" :class="{ active: loadingUpload }">
    <i class="fas fa-spinner" />
    <span>Enviando arquivo...</span>
  </div>
</template>

<style>
:root {
  --primary-blue: #3b82f6;
  --primary-purple: #6366f1;
  --bg-light: #f5f7fa;
  --text-dark: #1e293b;
  --text-gray: #64748b;
  --border-light: #e2e8f0;
  --bg-sidebar: #ffffff;
  --bg-chat: #ffffff;
  --bg-messages: #f8fafc;
  --bg-input: #f5f7fa;
  --bg-bubble-cliente: #ffffff;
  --bg-bubble-atendente: #6366f1;
  --text-bubble-cliente: #1e293b;
  --shadow-bubble: rgba(0, 0, 0, 0.1);
  --bg-hover: #eff6ff;
}

body.dark {
  --bg-light: #0f172a;
  --text-dark: #e2e8f0;
  --text-gray: #94a3b8;
  --border-light: #1e293b;
  --bg-sidebar: #1e293b;
  --bg-chat: #0f172a;
  --bg-messages: #0f172a;
  --bg-input: #1e293b;
  --bg-bubble-cliente: #1e293b;
  --bg-bubble-atendente: #4f46e5;
  --text-bubble-cliente: #e2e8f0;
  --shadow-bubble: rgba(0, 0, 0, 0.3);
  --bg-hover: #1e3a5f;
}

body {
  background: var(--bg-light);
}

.atendente-container {
  display: flex;
  height: 100dvh;
  background: var(--bg-light);
}

.sidebar {
  width: 350px;
  background: var(--bg-sidebar);
  border-right: 1px solid var(--border-light);
  display: flex;
  flex-direction: column;
}

.sidebar-header {
  background: linear-gradient(135deg, var(--primary-blue), var(--primary-purple));
  color: #fff;
  padding: 20px;
}

.sidebar-header h1 {
  font-size: 20px;
  margin: 0 0 8px;
}

.sidebar-subtitle {
  font-size: 13px;
  opacity: 0.9;
}

.atendente-box {
  margin-top: 10px;
  padding: 8px 12px;
  border-radius: 8px;
  background: rgba(255, 255, 255, 0.15);
  font-size: 13px;
}

.atendente-top {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
}

.atendente-name {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  font-weight: 700;
}

.theme-toggle {
  border: none;
  background: rgba(255, 255, 255, 0.15);
  color: rgba(255, 255, 255, 0.9);
  border-radius: 6px;
  font-size: 12px;
  font-weight: 600;
  padding: 6px 10px;
  cursor: pointer;
  display: inline-flex;
  align-items: center;
  gap: 6px;
}

.atendente-links {
  margin-top: 6px;
  display: flex;
  align-items: center;
  gap: 8px;
}

.atendente-links a,
.atendente-links .link-logout {
  color: rgba(255, 255, 255, 0.85);
  font-size: 11px;
  text-decoration: none;
  background: none;
  border: none;
  padding: 0;
  cursor: pointer;
}

.link-logout {
  color: rgba(255, 200, 200, 0.95) !important;
}

.campanha-btn,
.gerenciar-btn {
  width: 100%;
  border: none;
  border-radius: 8px;
  color: #fff;
  cursor: pointer;
  transition: all 0.25s ease;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  text-decoration: none;
}

.campanha-btn {
  margin-top: 12px;
  padding: 12px;
  font-size: 14px;
  font-weight: 700;
  background: linear-gradient(135deg, #f59e0b, #d97706);
}

.gerenciar-btn {
  margin-top: 8px;
  padding: 10px;
  font-size: 13px;
  font-weight: 600;
  background: linear-gradient(135deg, #6366f1, #4f46e5);
}

.historico-btn {
  background: linear-gradient(135deg, #10b981, #059669);
}

.busca-cliente-container {
  padding: 15px 20px;
  border-bottom: 1px solid #294565;
  background: #1b2f4c;
}

.busca-cliente-wrapper {
  position: relative;
}

.busca-cliente-input {
  width: 100%;
  border: 1px solid #2f4566;
  border-radius: 8px;
  padding: 12px 40px;
  font-size: 14px;
  background: #1a2a41;
  color: #e2ecff;
}

.busca-cliente-input:focus {
  outline: none;
  border-color: #4f7fd7;
}

.busca-cliente-icon {
  position: absolute;
  left: 12px;
  top: 50%;
  transform: translateY(-50%);
  color: #8fa8cf;
}

.busca-cliente-clear {
  position: absolute;
  right: 10px;
  top: 50%;
  transform: translateY(-50%);
  border: none;
  border-radius: 50%;
  width: 24px;
  height: 24px;
  cursor: pointer;
  background: transparent;
  color: #8fa8cf;
}

.sidebar-chamados {
  flex: 1;
  overflow-y: auto;
  background: #1c3a60;
}

.chamado-item {
  width: 100%;
  text-align: left;
  border: none;
  border-bottom: 1px solid #2f4f77;
  background: #21436c;
  color: #ffffff;
  padding: 16px;
  cursor: pointer;
}

.chamado-item:hover {
  background: #2a507e;
}

.chamado-item.active {
  background: #2d5584;
  border-left: 4px solid #5ea3ff;
}

body.dark .chamado-item.active,
body.dark .chamado-item-unread {
  background: #1e3a5f !important;
  border-left-color: #60a5fa !important;
}

.chamado-item-unread {
  background: #244a75 !important;
  border-left: 4px solid #60a5fa !important;
}

.chamado-item-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-bottom: 8px;
}

.chamado-item-tags {
  display: inline-flex;
  align-items: center;
  gap: 6px;
}

.chamado-item-id {
  font-size: 14px;
  font-weight: 700;
}

.chamado-item-tipo {
  font-size: 11px;
  font-weight: 700;
  color: #0284c7;
  background: #e6f4ff;
  border-radius: 12px;
  padding: 4px 8px;
  text-transform: uppercase;
}

.chamado-item-unread-badge {
  min-width: 20px;
  height: 20px;
  border-radius: 999px;
  padding: 0 6px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  background: #ef4444;
  color: #fff;
  font-size: 11px;
  font-weight: 800;
  box-shadow: 0 0 0 2px rgba(239, 68, 68, 0.25);
}

.chamado-item-cliente {
  font-size: 14px;
  margin-bottom: 4px;
}

.chamado-item-preview {
  font-size: 13px;
  color: #a9c1e7;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.chamado-item-time {
  margin-top: 4px;
  font-size: 11px;
  color: #9bb3d8;
}

.chamado-item-time-row {
  margin-top: 4px;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
}

.chamado-item-typing {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  border-radius: 999px;
  background: #f59e0b;
  color: #1f2937;
  padding: 3px 10px;
  font-size: 11px;
  font-weight: 800;
  box-shadow: 0 0 0 2px rgba(245, 158, 11, 0.28);
}

.chat-area {
  flex: 1;
  display: flex;
  flex-direction: column;
  background: var(--bg-chat);
  position: relative;
}

.chat-area-empty {
  height: 100%;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  color: var(--text-gray);
}

.chat-area-empty i {
  font-size: 64px;
  margin-bottom: 16px;
  color: var(--border-light);
}

.chat-header {
  border-bottom: 1px solid var(--border-light);
  background: var(--bg-sidebar);
  padding: 20px;
}

.chat-header-top {
  display: flex;
  flex-direction: column;
  gap: 8px;
}

.chat-header-cliente {
  font-size: 18px;
  font-weight: 700;
  color: var(--text-dark);
  letter-spacing: 0.2px;
}

.chat-header-meta {
  display: flex;
  flex-direction: column;
  gap: 4px;
}

.chat-header-row {
  font-size: 13px;
  color: var(--text-gray);
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  align-items: center;
}

.chat-header-value {
  color: var(--text-gray);
  font-size: 13px;
  font-weight: 600;
}

.chat-header-label {
  min-width: 56px;
  color: #f59e0b;
  font-weight: 700;
}

.chat-header-chip {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  border-radius: 999px;
  background: #e2e8f0;
  color: #334155;
  padding: 4px 10px;
  font-size: 12px;
  font-weight: 600;
}

.chat-header-contact {
  padding: 9px 12px;
  border-radius: 10px;
  background: rgba(148, 163, 184, 0.12);
  border: 1px solid rgba(148, 163, 184, 0.22);
  display: flex;
  flex-wrap: wrap;
  gap: 10px 18px;
  font-size: 13px;
  color: var(--text-gray);
}

.chat-header-contact-plain {
  padding: 0;
  border-radius: 0;
  background: transparent;
  border: none;
  gap: 10px 18px;
  font-size: 13px;
}

.chat-login-highlight {
  display: inline-flex;
  align-items: center;
  border-radius: 6px;
  padding: 2px 8px;
  background: rgba(245, 158, 11, 0.18);
  color: #fbbf24;
  font-weight: 700;
}

.chat-header-row-dados {
  margin-top: 8px;
  align-items: flex-start;
}

.chat-header-row-dados .chat-header-contact {
  flex: 1;
}

.chat-typing-indicator {
  margin-top: 8px;
  display: inline-flex;
  align-items: center;
  gap: 6px;
  border-radius: 999px;
  background: #e0e7ff;
  color: #3730a3;
  padding: 4px 10px;
  font-size: 12px;
  font-weight: 700;
}

body.dark .chat-typing-indicator {
  background: #312e81;
  color: #c7d2fe;
}

.login-sgp-badge {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  border-radius: 4px;
  background: #dbeafe;
  color: #1e40af;
  padding: 2px 8px;
  font-size: 12px;
  font-weight: 600;
}

.pppoe-status-badge {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  border-radius: 4px;
  padding: 2px 8px;
  font-size: 12px;
  font-weight: 600;
}

.pppoe-conectado {
  background: #dcfce7;
  color: #166534;
}

.pppoe-desconectado {
  background: #fee2e2;
  color: #991b1b;
}

.pppoe-buscando {
  background: #fef9c3;
  color: #854d0e;
}

.pppoe-verificando {
  background: #3a2200;
  color: #facc15;
}

body.dark .login-sgp-badge {
  background: #1e3a5f;
  color: #93c5fd;
}

body.dark .pppoe-conectado {
  background: #14532d;
  color: #86efac;
}

body.dark .pppoe-desconectado {
  background: #450a0a;
  color: #fca5a5;
}

body.dark .pppoe-buscando {
  background: #422006;
  color: #fde047;
}

body.dark .pppoe-verificando {
  background: #3a2200;
  color: #facc15;
}

body.dark .chat-header-chip {
  background: #1e293b;
  color: #cbd5e1;
}

body.dark .chat-header-label {
  color: #fbbf24;
}

body.dark .chat-header-contact {
  background: rgba(30, 41, 59, 0.5);
  border-color: rgba(100, 116, 139, 0.35);
}

body.dark .chat-header-contact-plain {
  background: transparent;
  border: none;
}

body.dark .chat-login-highlight {
  background: rgba(245, 158, 11, 0.24);
  color: #fde68a;
}

.chat-atalhos {
  display: flex;
  gap: 10px;
  flex-wrap: wrap;
  margin-top: 12px;
}

.btn-atalho {
  border: none;
  border-radius: 6px;
  font-size: 13px;
  font-weight: 600;
  cursor: pointer;
  padding: 8px 14px;
  display: inline-flex;
  align-items: center;
  gap: 6px;
}

.btn-atalho-boleto {
  background: #dbeafe;
  color: #1e40af;
}

.btn-atalho-pix {
  background: #d1fae5;
  color: #065f46;
}

.btn-atalho-liberar {
  background: #fef3c7;
  color: #92400e;
}

.btn-atalho-historico {
  background: #e9d5ff;
  color: #6b21a8;
}

.btn-atalho-encerrar {
  background: #fee2e2;
  color: #991b1b;
}

.chat-messages {
  flex: 1;
  overflow-y: auto;
  padding: 20px;
  background: var(--bg-messages);
}

.chat-typing-toolbar {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  border-radius: 999px;
  background: #f59e0b;
  color: #111827;
  padding: 7px 14px;
  font-size: 13px;
  font-weight: 800;
  box-shadow: 0 0 0 2px rgba(245, 158, 11, 0.28);
}

body.dark .chat-typing-toolbar {
  background: #facc15;
  color: #111827;
}

.chat-message {
  display: flex;
  margin-bottom: 16px;
}

.chat-message.cliente {
  justify-content: flex-start;
}

.chat-message.atendente {
  justify-content: flex-end;
}

.msg-row-wrapper {
  display: flex;
  align-items: center;
  gap: 8px;
  max-width: 65%;
}

.msg-row-wrapper.right {
  margin-left: auto;
}

.chat-message-bubble {
  border-radius: 16px;
  padding: 12px 16px;
  max-width: 100%;
}

.chat-message.cliente .chat-message-bubble {
  background: var(--bg-bubble-cliente);
  color: var(--text-bubble-cliente);
  border-bottom-left-radius: 4px;
  box-shadow: 0 1px 2px var(--shadow-bubble);
}

.chat-message.atendente .chat-message-bubble {
  background: var(--bg-bubble-atendente);
  color: #fff;
  border-bottom-right-radius: 4px;
}

.chat-message-sender {
  font-size: 11px;
  font-weight: 600;
  margin-bottom: 4px;
  color: #a5b4fc;
}

.chat-message.cliente .chat-message-sender {
  color: var(--primary-purple);
}

.chat-message-text {
  font-size: 14px;
  line-height: 1.4;
  white-space: pre-wrap;
}

.chat-message-text.apagada {
  font-style: italic;
  opacity: 0.7;
}

.chat-message-time {
  margin-top: 4px;
  text-align: right;
  font-size: 10px;
  opacity: 0.75;
}

.chat-message-image {
  margin-top: 8px;
  max-width: 200px;
  max-height: 200px;
  border-radius: 8px;
  object-fit: cover;
  cursor: pointer;
}

.chat-file-link {
  display: inline-block;
  margin-top: 8px;
  color: #bfdbfe;
  text-decoration: underline;
}

.chat-file-name {
  margin-top: 8px;
  display: inline-flex;
  align-items: center;
  gap: 8px;
  max-width: 100%;
  border-radius: 10px;
  background: rgba(255, 255, 255, 0.15);
  padding: 6px 10px;
  font-size: 12px;
  font-weight: 600;
}

.chat-file-name span {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.chat-message.cliente .chat-file-link {
  color: #1d4ed8;
}

.chat-message.cliente .chat-file-name {
  background: rgba(30, 64, 175, 0.08);
  color: #1e3a8a;
}

.msg-delete-btn {
  width: 26px;
  height: 26px;
  border-radius: 50%;
  border: none;
  background: rgba(239, 68, 68, 0.15);
  color: #ef4444;
  cursor: pointer;
  opacity: 0;
}

.msg-row-wrapper:hover .msg-delete-btn {
  opacity: 1;
}

.chat-botao-acao {
  margin-top: 8px;
  border: none;
  border-radius: 8px;
  color: #fff;
  cursor: pointer;
  padding: 12px 20px;
  font-size: 14px;
  font-weight: 700;
  display: inline-flex;
  align-items: center;
  gap: 10px;
}

.chat-botao-boleto {
  background: #2563eb;
}

.chat-botao-pix {
  background: #059669;
}

.chat-botao-liberar {
  background: #7c3aed;
}

.chat-input-container {
  position: relative;
  border-top: 1px solid var(--border-light);
  background: var(--bg-sidebar);
  padding: 10px 16px;
  display: flex;
  align-items: center;
  gap: 10px;
}

.chat-file-pending-wrap {
  position: absolute;
  left: 56px;
  right: 72px;
  bottom: calc(100% + 8px);
  display: flex;
  flex-direction: column;
  gap: 8px;
}

.chat-file-pending-chip {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  width: fit-content;
  max-width: 100%;
  border: 1px solid #93c5fd;
  background: #dbeafe;
  color: #1e3a8a;
  border-radius: 10px;
  padding: 6px 10px;
  font-size: 13px;
  font-weight: 600;
}

.chat-file-pending-chip span {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
  max-width: 340px;
}

.chat-file-pending-remove {
  border: none;
  background: transparent;
  color: #2563eb;
  cursor: pointer;
}

.chat-file-pending-preview img {
  max-height: 88px;
  border-radius: 10px;
  border: 1px solid rgba(148, 163, 184, 0.5);
}

.chat-input-wrapper {
  flex: 1;
  display: flex;
  align-items: center;
  background: var(--bg-input);
  border-radius: 24px;
  padding: 8px 16px;
}

.chat-input {
  width: 100%;
  border: none;
  background: transparent;
  color: var(--text-dark);
  resize: none;
  font-size: 14px;
  font-family: inherit;
  max-height: 100px;
}

.chat-input:focus {
  outline: none;
}

.chat-input-btn {
  width: 48px;
  height: 48px;
  border-radius: 50%;
  border: none;
  background: var(--primary-blue);
  color: #fff;
  cursor: pointer;
}

.chat-input-btn:disabled {
  opacity: 0.6;
  cursor: not-allowed;
}

.chat-attach-btn {
  border: none;
  background: transparent;
  color: var(--text-gray);
  font-size: 20px;
  cursor: pointer;
}

.shortcuts-popup {
  position: absolute;
  left: 16px;
  right: 16px;
  bottom: 100%;
  margin-bottom: 8px;
  border: 1px solid var(--border-light);
  border-radius: 12px;
  background: var(--bg-sidebar);
  box-shadow: 0 -4px 20px rgba(0, 0, 0, 0.15);
  z-index: 20;
  max-height: 260px;
  overflow-y: auto;
  padding: 6px;
}

.shortcuts-popup-header {
  font-size: 10px;
  font-weight: 700;
  text-transform: uppercase;
  color: var(--text-gray);
  padding: 8px 10px 4px;
  display: flex;
  align-items: center;
  gap: 6px;
}

.shortcut-item {
  width: 100%;
  border: none;
  border-radius: 8px;
  background: transparent;
  text-align: left;
  cursor: pointer;
  padding: 10px 12px;
  display: flex;
  align-items: center;
  gap: 12px;
}

.shortcut-item:hover,
.shortcut-item.selected {
  background: var(--bg-hover);
}

.shortcut-cmd {
  font-family: 'Courier New', monospace;
  font-size: 13px;
  font-weight: 700;
  color: var(--primary-blue);
  background: rgba(59, 130, 246, 0.1);
  border-radius: 4px;
  min-width: 50px;
  text-align: center;
  padding: 2px 8px;
}

.shortcut-text {
  font-size: 13px;
  color: var(--text-dark);
}

.empty-chamados {
  text-align: center;
  color: var(--text-gray);
  padding: 40px 20px;
}

.empty-chamados i {
  font-size: 48px;
  margin-bottom: 12px;
  color: var(--border-light);
}

.chat-error {
  position: fixed;
  right: 16px;
  bottom: 16px;
  z-index: 80;
  max-width: 360px;
  border: 1px solid #fecaca;
  background: #fff1f2;
  color: #b91c1c;
  border-radius: 10px;
  padding: 10px 12px;
  font-size: 13px;
}

.chat-notificacao-nova {
  position: fixed;
  right: 16px;
  bottom: 78px;
  z-index: 81;
  border: 1px solid #facc15;
  background: #3a2200;
  color: #facc15;
  border-radius: 10px;
  padding: 10px 12px;
  font-size: 13px;
  font-weight: 700;
  display: inline-flex;
  align-items: center;
  gap: 8px;
  max-width: 360px;
}

.image-modal,
.modal-campanha,
.modal-gerenciar {
  display: none;
  position: fixed;
  inset: 0;
  background: rgba(0, 0, 0, 0.6);
  z-index: 1000;
  align-items: center;
  justify-content: center;
}

.image-modal.active,
.modal-campanha.active,
.modal-gerenciar.active {
  display: flex;
}

.image-modal {
  background: rgba(0, 0, 0, 0.9);
}

.image-modal-content {
  max-width: 90%;
  max-height: 90%;
  border-radius: 8px;
}

.image-modal-close,
.modal-campanha-close {
  border: none;
  background: rgba(255, 255, 255, 0.2);
  color: #fff;
  width: 36px;
  height: 36px;
  border-radius: 50%;
  cursor: pointer;
  display: inline-flex;
  align-items: center;
  justify-content: center;
}

.image-modal-close {
  position: absolute;
  top: 20px;
  right: 20px;
}

.modal-campanha-content,
.modal-gerenciar-content {
  width: 90%;
  max-height: 90vh;
  border-radius: 16px;
  background: #fff;
  overflow: hidden;
  box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
}

.modal-campanha-content {
  max-width: 600px;
}

.modal-gerenciar-content {
  max-width: 800px;
  display: flex;
  flex-direction: column;
}

.modal-campanha-header,
.modal-gerenciar-header {
  color: #fff;
  padding: 24px;
  display: flex;
  align-items: center;
  justify-content: space-between;
}

.modal-campanha-header {
  background: linear-gradient(135deg, #f59e0b, #d97706);
}

.modal-gerenciar-header {
  background: linear-gradient(135deg, #6366f1, #4f46e5);
}

.campanhas-tabs {
  display: flex;
  background: #fff;
  border-bottom: 2px solid #e2e8f0;
  padding: 0;
}

.campanhas-tab {
  flex: 1;
  padding: 16px 20px;
  border: none;
  background: transparent;
  color: #64748b;
  font-size: 14px;
  font-weight: 600;
  cursor: pointer;
  transition: all 0.2s;
  border-bottom: 3px solid transparent;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
}

.campanhas-tab:hover {
  background: #f8fafc;
  color: #475569;
}

.campanhas-tab.active {
  color: #6366f1;
  border-bottom-color: #6366f1;
  background: #f8fafc;
}

.campanhas-actions-top {
  padding: 16px 24px;
  background: #fef2f2;
  border-bottom: 1px solid #fecaca;
  display: flex;
  justify-content: flex-end;
}

.btn-excluir-todas {
  border: none;
  background: linear-gradient(135deg, #ef4444, #dc2626);
  color: #fff;
  padding: 10px 20px;
  border-radius: 8px;
  font-size: 14px;
  font-weight: 600;
  cursor: pointer;
  transition: all 0.2s;
  display: inline-flex;
  align-items: center;
  gap: 8px;
}

.btn-excluir-todas:hover:not(:disabled) {
  background: linear-gradient(135deg, #dc2626, #b91c1c);
  transform: translateY(-2px);
  box-shadow: 0 4px 12px rgba(220, 38, 38, 0.3);
}

.btn-excluir-todas:disabled {
  opacity: 0.6;
  cursor: not-allowed;
}

.modal-campanha-header h2,
.modal-gerenciar-header h2 {
  margin: 0;
  font-size: 22px;
  font-weight: 700;
  display: inline-flex;
  align-items: center;
  gap: 10px;
}

.modal-campanha-body,
.modal-gerenciar-body {
  padding: 24px;
  overflow-y: auto;
}

.modal-gerenciar-body {
  flex: 1;
}

.modal-campanha-info {
  background: #fef3c7;
  border-left: 4px solid #f59e0b;
  color: #92400e;
  border-radius: 8px;
  padding: 16px;
  margin-bottom: 24px;
  font-size: 14px;
}

.form-group {
  margin-bottom: 20px;
}

.form-label {
  display: block;
  font-size: 14px;
  font-weight: 600;
  margin-bottom: 8px;
  color: #1e293b;
}

.form-textarea {
  width: 100%;
  min-height: 150px;
  border: 2px solid #e2e8f0;
  border-radius: 8px;
  padding: 12px;
  font-size: 14px;
  resize: vertical;
}

.form-file-wrapper {
  display: block;
  border: 2px dashed #e2e8f0;
  border-radius: 8px;
  padding: 24px;
  text-align: center;
  cursor: pointer;
  position: relative;
}

.form-file-input {
  position: absolute;
  inset: 0;
  opacity: 0;
  cursor: pointer;
}

.form-file-label {
  display: inline-flex;
  flex-direction: column;
  align-items: center;
  gap: 8px;
  pointer-events: none;
}

.form-file-icon {
  font-size: 36px;
  color: #f59e0b;
}

.form-file-text {
  color: #64748b;
  font-size: 14px;
}

.form-file-name {
  margin-top: 12px;
  display: inline-block;
  background: #eff6ff;
  color: #1e293b;
  border-radius: 6px;
  padding: 8px 16px;
  font-size: 13px;
  font-weight: 600;
}

.modal-campanha-actions {
  display: flex;
  gap: 12px;
  margin-top: 24px;
}

.btn-cancelar,
.btn-enviar-campanha {
  border: none;
  border-radius: 8px;
  padding: 14px;
  cursor: pointer;
  font-size: 14px;
}

.btn-cancelar {
  flex: 1;
  background: #e2e8f0;
  color: #0f172a;
  font-weight: 600;
}

.btn-enviar-campanha {
  flex: 2;
  background: linear-gradient(135deg, #22c55e, #16a34a);
  color: #fff;
  font-weight: 700;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
}

.btn-enviar-campanha:disabled {
  opacity: 0.6;
  cursor: not-allowed;
}

.campanha-lista-item {
  background: #f8fafc;
  border: 2px solid #e2e8f0;
  border-radius: 12px;
  padding: 16px;
  margin-bottom: 12px;
}

.campanha-lista-item-header {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 8px;
  margin-bottom: 10px;
}

.campanha-lista-item-header h4 {
  margin: 0 0 4px;
  font-size: 14px;
  font-weight: 700;
  color: #1e293b;
}

.campanha-lista-item-header p {
  margin: 0;
  font-size: 12px;
  color: #64748b;
}

.campanha-lista-actions {
  display: flex;
  gap: 8px;
}

.btn-editar-campanha,
.btn-excluir-campanha {
  border: none;
  border-radius: 6px;
  cursor: pointer;
  font-size: 12px;
  font-weight: 600;
  padding: 6px 12px;
  color: #fff;
  display: inline-flex;
  align-items: center;
  gap: 4px;
}

.btn-editar-campanha {
  background: #3b82f6;
}

.btn-excluir-campanha {
  background: #ef4444;
}

.campanha-msg {
  margin: 0 0 10px;
  font-size: 13px;
  color: #475569;
  white-space: pre-wrap;
}

.campanha-anexo {
  margin: 0;
  font-size: 12px;
  color: #3b82f6;
}

.campanha-anexo-box {
  margin: 12px 0;
}

.campanha-imagem-preview {
  position: relative;
  max-width: 300px;
  border-radius: 8px;
  overflow: hidden;
  cursor: pointer;
  border: 2px solid #e2e8f0;
  transition: all 0.2s;
}

.campanha-imagem-preview:hover {
  border-color: #6366f1;
  transform: translateY(-2px);
  box-shadow: 0 4px 12px rgba(99, 102, 241, 0.2);
}

.campanha-imagem-preview img {
  width: 100%;
  height: auto;
  display: block;
}

.campanha-imagem-overlay {
  position: absolute;
  inset: 0;
  background: rgba(0, 0, 0, 0);
  color: #fff;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 8px;
  opacity: 0;
  transition: all 0.2s;
  font-size: 13px;
}

.campanha-imagem-preview:hover .campanha-imagem-overlay {
  background: rgba(0, 0, 0, 0.6);
  opacity: 1;
}

.campanha-imagem-overlay i {
  font-size: 24px;
}

.campanha-pdf-link,
.campanha-arquivo-link {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  padding: 10px 16px;
  border-radius: 8px;
  text-decoration: none;
  font-size: 13px;
  font-weight: 600;
  transition: all 0.2s;
}

.campanha-pdf-link {
  background: #fef2f2;
  color: #dc2626;
  border: 2px solid #fecaca;
}

.campanha-pdf-link:hover {
  background: #fee2e2;
  border-color: #fca5a5;
  transform: translateY(-2px);
  box-shadow: 0 4px 12px rgba(220, 38, 38, 0.2);
}

.campanha-arquivo-link {
  background: #eff6ff;
  color: #2563eb;
  border: 2px solid #dbeafe;
}

.campanha-arquivo-link:hover {
  background: #dbeafe;
  border-color: #93c5fd;
  transform: translateY(-2px);
  box-shadow: 0 4px 12px rgba(37, 99, 235, 0.2);
}

.campanha-stats {
  margin-top: 12px;
  border-top: 1px solid #e2e8f0;
  padding-top: 12px;
  display: flex;
  gap: 16px;
  font-size: 12px;
  color: #64748b;
}

.campanha-stat-visualizadas-ativo {
  color: #15803d;
  font-weight: 800;
}

.campanha-stat-visualizadas-inativo {
  color: #2563eb;
  font-weight: 700;
}

.campanha-destinatarios {
  margin-top: 12px;
}

.campanha-destinatarios-header {
  display: flex;
  align-items: center;
  gap: 8px;
  margin-bottom: 8px;
}

.campanha-destinatarios-title {
  margin: 0;
  font-size: 12px;
  font-weight: 700;
  color: #475569;
  display: flex;
  align-items: center;
  gap: 6px;
}

.campanha-destinatarios-lista {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

.campanha-destinatario-chip {
  display: inline-flex;
  align-items: center;
  padding: 6px 10px;
  border-radius: 999px;
  background: #eef2ff;
  border: 1px solid #c7d2fe;
  color: #3730a3;
  font-size: 12px;
  font-weight: 600;
}

.campanha-destinatario-chip.visualizado {
  background: #dcfce7;
  border-color: #86efac;
  color: #166534;
}

.campanha-destinatarios-vazio {
  margin: 10px 0 0;
  font-size: 12px;
  color: #64748b;
}

.campanhas-filtro-select {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  background: #f8fafc;
  border: 1px solid #e2e8f0;
  border-radius: 12px;
  padding: 8px 12px;
  font-size: 12px;
  font-weight: 700;
  color: #475569;
}

.campanhas-filtro-select select {
  border: none;
  background: transparent;
  color: #1e293b;
  font-size: 12px;
  font-weight: 700;
  outline: none;
  cursor: pointer;
}

.upload-loading {
  display: none;
  position: fixed;
  top: 50%;
  left: 50%;
  transform: translate(-50%, -50%);
  z-index: 1100;
  color: #fff;
  background: rgba(0, 0, 0, 0.75);
  border-radius: 12px;
  padding: 20px 30px;
  gap: 12px;
  align-items: center;
}

.upload-loading.active {
  display: inline-flex;
}

.mobile-back-btn,
.mobile-toggle-atalhos {
  display: none;
}

@media (max-width: 768px) {
  .atendente-container {
    position: relative;
    overflow: hidden;
  }

  .sidebar {
    width: 100%;
    height: 100%;
    position: absolute;
    top: 0;
    left: 0;
    z-index: 50;
    transition: transform 0.3s ease;
  }

  .sidebar.mobile-hidden {
    transform: translateX(-100%);
  }

  .chat-area {
    width: 100%;
    height: 100%;
    position: absolute;
    top: 0;
    left: 0;
    z-index: 40;
  }

  .chat-header {
    padding: 10px 12px;
    max-height: 42vh;
    overflow-y: auto;
  }

  .chat-header-cliente {
    font-size: 15px;
  }

  .chat-header-row {
    font-size: 11px;
    line-height: 1.6;
  }

  .chat-header-value {
    font-size: 11px;
  }

  .chat-header-label {
    min-width: 46px;
  }

  .chat-header-contact {
    font-size: 11px;
    padding: 8px 10px;
    gap: 6px 10px;
  }

  .chat-header-contact-plain {
    padding: 0;
  }

  .pppoe-status-badge {
    display: block;
    margin-top: 4px;
    width: fit-content;
  }

  .chat-messages {
    padding: 12px;
  }

  .chat-message-bubble,
  .msg-row-wrapper {
    max-width: 85%;
  }

  .msg-delete-btn {
    opacity: 1;
    width: 22px;
    height: 22px;
  }

  .chat-input-container {
    padding: 8px 10px;
    gap: 8px;
  }

  .chat-file-pending-wrap {
    left: 12px;
    right: 12px;
  }

  .chat-file-pending-chip span {
    max-width: 180px;
  }

  .chat-input {
    font-size: 16px;
  }

  .chat-input-btn {
    width: 42px;
    height: 42px;
  }

  .chat-attach-btn {
    font-size: 18px;
  }

  .chat-atalhos {
    display: none;
    gap: 6px;
  }

  .chat-atalhos.mobile-expanded {
    display: flex;
  }

  .btn-atalho {
    font-size: 11px;
    padding: 6px 10px;
  }

  .mobile-back-btn {
    display: inline-flex;
    border: none;
    background: none;
    color: var(--primary-blue);
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
    align-items: center;
    gap: 6px;
    margin-bottom: 6px;
    padding: 4px 0;
  }

  .mobile-toggle-atalhos {
    margin-top: 6px;
    display: inline-flex;
    align-items: center;
    gap: 4px;
    border: 1px solid var(--border-light);
    border-radius: 6px;
    background: none;
    color: var(--text-gray);
    font-size: 11px;
    padding: 4px 10px;
    cursor: pointer;
  }

  .sidebar-header {
    padding: 14px 16px;
  }

  .sidebar-header h1 {
    font-size: 17px;
  }

  .campanha-btn,
  .gerenciar-btn {
    font-size: 12px;
    padding: 10px 12px;
  }

  .shortcuts-popup {
    max-height: 200px;
  }

  .modal-campanha-header,
  .modal-gerenciar-header,
  .modal-campanha-body,
  .modal-gerenciar-body {
    padding: 16px;
  }

  .modal-campanha-header h2,
  .modal-gerenciar-header h2 {
    font-size: 18px;
  }
}
</style>
