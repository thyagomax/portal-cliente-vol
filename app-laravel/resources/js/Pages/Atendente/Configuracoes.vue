<script setup>
import { Head } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { usePortalPath } from '../../composables/usePortalPath';

const props = defineProps({
  atendente: { type: Object, default: () => ({}) },
  isAdmin: { type: Boolean, default: false },
  usuarios: { type: Array, default: () => [] },
  servers: { type: Array, default: () => [] },
  securityWhatsappPhone: { type: String, default: '' },
});

const { withBase } = usePortalPath();

const tab = ref('conta');
const contaSubTab = ref('senha');
const erro = ref('');
const sucesso = ref('');

const senhaForm = ref({ senha_atual: '', nova_senha: '', confirmar_senha: '' });
const alterandoSenha = ref(false);
const securityForm = ref({ security_whatsapp_phone: props.securityWhatsappPhone || '' });
const salvandoSeguranca = ref(false);
const testandoSeguranca = ref(false);

const servidores = ref((props.servers || []).map((s) => ({ ...s })));
const serverForm = ref({ nome: '', ip: '', port: 22, usuario: '', senha: '' });
const salvandoServer = ref(false);
const editServer = ref(null);

const usuarios = ref((props.usuarios || []).map((u) => ({ ...u })));
const userForm = ref({ nome: '', login: '', senha: '', role: 'atendente' });
const salvandoUser = ref(false);
const editUser = ref(null);

const isAdmin = computed(() => Boolean(props.isAdmin));

const limparAlertas = () => {
  erro.value = '';
  sucesso.value = '';
};

const mostrarErro = (msg) => {
  sucesso.value = '';
  erro.value = msg || 'Ocorreu um erro.';
};

const mostrarSucesso = (msg) => {
  erro.value = '';
  sucesso.value = msg || 'Operacao realizada com sucesso!';
};

const carregarServidores = async () => {
  try {
    const { data } = await window.axios.get(withBase('/api/atendente/mikrotik/servidores'));
    if (data?.success) {
      servidores.value = data.servers || [];
    }
  } catch {
    // noop
  }
};

const carregarUsuarios = async () => {
  if (!isAdmin.value) return;
  try {
    const { data } = await window.axios.get(withBase('/api/atendente/usuarios'));
    if (data?.success) {
      usuarios.value = data.usuarios || [];
    }
  } catch {
    // noop
  }
};

const alterarSenha = async () => {
  limparAlertas();
  if (alterandoSenha.value) return;

  const f = senhaForm.value;
  if (!f.senha_atual || !f.nova_senha || !f.confirmar_senha) {
    mostrarErro('Preencha todos os campos de senha.');
    return;
  }

  alterandoSenha.value = true;
  try {
    const { data } = await window.axios.post(withBase('/api/atendente/alterar-senha'), f);
    if (!data?.success) {
      mostrarErro(data?.erro || 'Nao foi possivel alterar senha.');
      return;
    }
    senhaForm.value = { senha_atual: '', nova_senha: '', confirmar_senha: '' };
    mostrarSucesso('Senha alterada com sucesso!');
  } catch (e) {
    mostrarErro(e?.response?.data?.erro || 'Erro ao alterar senha.');
  } finally {
    alterandoSenha.value = false;
  }
};

const carregarConfiguracoesSeguranca = async () => {
  if (!isAdmin.value) return;
  try {
    const { data } = await window.axios.get(withBase('/api/atendente/security-settings'));
    if (data?.success) {
      securityForm.value.security_whatsapp_phone = data.security_whatsapp_phone || '';
    }
  } catch {
    // noop
  }
};

const salvarConfiguracoesSeguranca = async () => {
  if (!isAdmin.value) return;
  limparAlertas();
  if (salvandoSeguranca.value) return;
  salvandoSeguranca.value = true;

  try {
    const { data } = await window.axios.post(withBase('/api/atendente/security-settings'), securityForm.value);
    if (!data?.success) {
      mostrarErro(data?.erro || 'Nao foi possivel salvar as configuracoes de seguranca.');
      return;
    }
    securityForm.value.security_whatsapp_phone = data.security_whatsapp_phone || '';
    mostrarSucesso('Configuracoes de seguranca salvas com sucesso!');
  } catch (e) {
    mostrarErro(e?.response?.data?.erro || 'Erro ao salvar configuracoes de seguranca.');
  } finally {
    salvandoSeguranca.value = false;
  }
};

const testarAlertaSeguranca = async () => {
  if (!isAdmin.value) return;
  limparAlertas();
  if (testandoSeguranca.value) return;
  testandoSeguranca.value = true;
  try {
    const { data } = await window.axios.post(withBase('/api/atendente/security-settings/test-alert'));
    if (!data?.success) {
      mostrarErro(data?.erro || 'Falha ao enviar o teste de alerta via WhatsApp.');
      return;
    }
    mostrarSucesso('Teste de alerta enviado com sucesso no WhatsApp configurado.');
  } catch (e) {
    mostrarErro(e?.response?.data?.erro || 'Erro ao enviar teste de alerta.');
  } finally {
    testandoSeguranca.value = false;
  }
};

const adicionarServidor = async () => {
  limparAlertas();
  if (salvandoServer.value) return;
  salvandoServer.value = true;

  try {
    const { data } = await window.axios.post(withBase('/api/atendente/mikrotik/servidores'), serverForm.value);
    if (!data?.success) {
      mostrarErro(data?.erro || 'Erro ao adicionar servidor.');
      return;
    }
    serverForm.value = { nome: '', ip: '', port: 22, usuario: '', senha: '' };
    await carregarServidores();
    mostrarSucesso('Servidor adicionado com sucesso!');
  } catch (e) {
    mostrarErro(e?.response?.data?.erro || 'Erro ao adicionar servidor.');
  } finally {
    salvandoServer.value = false;
  }
};

const abrirEdicaoServidor = (s) => {
  editServer.value = { ...s };
};

const salvarEdicaoServidor = async () => {
  if (!editServer.value) return;
  limparAlertas();

  try {
    const { data } = await window.axios.put(
      withBase(`/api/atendente/mikrotik/servidores/${encodeURIComponent(editServer.value.id)}`),
      editServer.value,
    );

    if (!data?.success) {
      mostrarErro(data?.erro || 'Erro ao atualizar servidor.');
      return;
    }

    editServer.value = null;
    await carregarServidores();
    mostrarSucesso('Servidor atualizado!');
  } catch (e) {
    mostrarErro(e?.response?.data?.erro || 'Erro ao atualizar servidor.');
  }
};

const toggleServidor = async (id) => {
  limparAlertas();
  try {
    const { data } = await window.axios.patch(withBase(`/api/atendente/mikrotik/servidores/${encodeURIComponent(id)}/toggle`));
    if (!data?.success) {
      mostrarErro(data?.erro || 'Erro ao alterar status do servidor.');
      return;
    }
    await carregarServidores();
  } catch (e) {
    mostrarErro(e?.response?.data?.erro || 'Erro ao alterar status do servidor.');
  }
};

const excluirServidor = async (id) => {
  if (!window.confirm('Tem certeza que deseja excluir este servidor?')) return;
  limparAlertas();
  try {
    const { data } = await window.axios.delete(withBase(`/api/atendente/mikrotik/servidores/${encodeURIComponent(id)}`));
    if (!data?.success) {
      mostrarErro(data?.erro || 'Erro ao excluir servidor.');
      return;
    }
    await carregarServidores();
    mostrarSucesso('Servidor excluido!');
  } catch (e) {
    mostrarErro(e?.response?.data?.erro || 'Erro ao excluir servidor.');
  }
};

const adicionarUsuario = async () => {
  if (!isAdmin.value) return;
  limparAlertas();
  if (salvandoUser.value) return;
  salvandoUser.value = true;

  try {
    const { data } = await window.axios.post(withBase('/api/atendente/usuarios'), userForm.value);
    if (!data?.success) {
      mostrarErro(data?.erro || 'Erro ao adicionar usuario.');
      return;
    }
    userForm.value = { nome: '', login: '', senha: '', role: 'atendente' };
    await carregarUsuarios();
    mostrarSucesso('Usuario adicionado com sucesso!');
  } catch (e) {
    mostrarErro(e?.response?.data?.erro || 'Erro ao adicionar usuario.');
  } finally {
    salvandoUser.value = false;
  }
};

const abrirEdicaoUsuario = (u) => {
  editUser.value = { ...u, senha: '' };
};

const salvarEdicaoUsuario = async () => {
  if (!editUser.value || !isAdmin.value) return;
  limparAlertas();
  try {
    const { data } = await window.axios.put(
      withBase(`/api/atendente/usuarios/${encodeURIComponent(editUser.value.id)}`),
      editUser.value,
    );
    if (!data?.success) {
      mostrarErro(data?.erro || 'Erro ao atualizar usuario.');
      return;
    }
    editUser.value = null;
    await carregarUsuarios();
    mostrarSucesso('Usuario atualizado!');
  } catch (e) {
    mostrarErro(e?.response?.data?.erro || 'Erro ao atualizar usuario.');
  }
};

const toggleUsuario = async (id) => {
  if (!isAdmin.value) return;
  limparAlertas();
  try {
    const { data } = await window.axios.patch(withBase(`/api/atendente/usuarios/${encodeURIComponent(id)}/toggle`));
    if (!data?.success) {
      mostrarErro(data?.erro || 'Erro ao alterar status do usuario.');
      return;
    }
    await carregarUsuarios();
  } catch (e) {
    mostrarErro(e?.response?.data?.erro || 'Erro ao alterar status do usuario.');
  }
};

const excluirUsuario = async (id) => {
  if (!isAdmin.value) return;
  if (!window.confirm('Tem certeza que deseja excluir este usuario?')) return;
  limparAlertas();

  try {
    const { data } = await window.axios.delete(withBase(`/api/atendente/usuarios/${encodeURIComponent(id)}`));
    if (!data?.success) {
      mostrarErro(data?.erro || 'Erro ao excluir usuario.');
      return;
    }
    await carregarUsuarios();
    mostrarSucesso('Usuario excluido!');
  } catch (e) {
    mostrarErro(e?.response?.data?.erro || 'Erro ao excluir usuario.');
  }
};
</script>

<template>
  <Head title="Configuracoes" />

  <div class="min-h-screen bg-gradient-to-br from-indigo-600 to-purple-800 p-4 sm:p-6 lg:p-8">
    <div class="max-w-4xl mx-auto mb-6">
      <div class="flex items-center justify-between">
        <div class="flex items-center gap-3">
          <a :href="withBase('/chat-atendente.php')" class="text-white/80 hover:text-white transition-colors">
            <i class="fas fa-arrow-left text-lg" />
          </a>
          <div>
            <h1 class="text-2xl font-bold text-white flex items-center gap-2">
              <i class="fas fa-cog" /> Configuracoes
            </h1>
            <p class="text-sm text-white/70">Logado como <strong>{{ atendente.nome || 'Atendente' }}</strong></p>
          </div>
        </div>
      </div>
    </div>

    <div v-if="erro" class="max-w-4xl mx-auto mb-4">
      <div class="bg-red-50 border-l-4 border-red-500 p-4 rounded-md text-sm text-red-700">{{ erro }}</div>
    </div>
    <div v-if="sucesso" class="max-w-4xl mx-auto mb-4">
      <div class="bg-green-50 border-l-4 border-green-500 p-4 rounded-md text-sm text-green-700">{{ sucesso }}</div>
    </div>

    <div class="max-w-4xl mx-auto mb-6">
      <div class="flex gap-2 bg-white/10 p-1 rounded-xl w-fit flex-wrap">
        <button @click="tab = 'conta'; contaSubTab = 'senha'; limparAlertas(); carregarConfiguracoesSeguranca()" :class="tab === 'conta' ? 'tab-active' : 'tab-inactive'" class="px-5 py-2.5 rounded-lg font-semibold text-sm transition-all">
          <i class="fas fa-user-cog mr-1" /> Conta
        </button>
        <button v-if="isAdmin" @click="tab = 'servidores'; limparAlertas(); carregarServidores()" :class="tab === 'servidores' ? 'tab-active' : 'tab-inactive'" class="px-5 py-2.5 rounded-lg font-semibold text-sm transition-all">
          <i class="fas fa-server mr-1" /> Servidores MikroTik
        </button>
        <button
          v-if="isAdmin"
          @click="tab = 'usuarios'; limparAlertas(); carregarUsuarios()"
          :class="tab === 'usuarios' ? 'tab-active' : 'tab-inactive'"
          class="px-5 py-2.5 rounded-lg font-semibold text-sm transition-all"
        >
          <i class="fas fa-users mr-1" /> Gerenciar Usuarios
        </button>
      </div>
    </div>

    <div v-show="tab === 'conta'" class="max-w-md mx-auto">
      <div class="max-w-md mx-auto mb-4">
        <div class="flex gap-2 bg-white/10 p-1 rounded-xl w-fit">
          <button
            @click="contaSubTab = 'senha'; limparAlertas()"
            :class="contaSubTab === 'senha' ? 'tab-active' : 'tab-inactive'"
            class="px-4 py-2 rounded-lg font-semibold text-sm transition-all"
          >
            <i class="fas fa-key mr-1" /> Alterar Senha
          </button>
          <button
            @click="contaSubTab = 'celular'; limparAlertas(); carregarConfiguracoesSeguranca()"
            :class="contaSubTab === 'celular' ? 'tab-active' : 'tab-inactive'"
            class="px-4 py-2 rounded-lg font-semibold text-sm transition-all"
          >
            <i class="fab fa-whatsapp mr-1" /> Celular
          </button>
        </div>
      </div>

      <div v-show="contaSubTab === 'senha'" class="glass p-8 rounded-3xl shadow-2xl space-y-6">
        <div class="text-center">
          <div class="w-16 h-16 bg-amber-100 rounded-full flex items-center justify-center mx-auto mb-4">
            <i class="fas fa-key text-3xl text-amber-600" />
          </div>
          <h2 class="text-2xl font-bold text-gray-900">Alterar Senha</h2>
        </div>

        <div class="space-y-4">
          <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Senha atual</label>
            <input v-model="senhaForm.senha_atual" type="password" class="w-full py-3 px-3 border border-gray-300 rounded-xl text-sm" placeholder="Sua senha atual">
          </div>
          <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Nova senha</label>
            <input v-model="senhaForm.nova_senha" type="password" class="w-full py-3 px-3 border border-gray-300 rounded-xl text-sm" placeholder="Minimo 6 caracteres">
          </div>
          <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Confirmar nova senha</label>
            <input v-model="senhaForm.confirmar_senha" type="password" class="w-full py-3 px-3 border border-gray-300 rounded-xl text-sm" placeholder="Repita a nova senha">
          </div>
          <button @click="alterarSenha" :disabled="alterandoSenha" class="w-full py-3 px-4 text-sm font-bold rounded-xl text-white bg-amber-600 hover:bg-amber-700 transition-all shadow-lg">
            <i class="fas fa-save mr-2" /> {{ alterandoSenha ? 'ALTERANDO...' : 'ALTERAR SENHA' }}
          </button>
        </div>
      </div>

      <div v-show="contaSubTab === 'celular' && isAdmin" class="glass p-6 rounded-3xl shadow-2xl space-y-4 mt-5">
        <h3 class="text-lg font-bold text-gray-900 flex items-center gap-2">
          <i class="fab fa-whatsapp text-green-600" /> Alertas de Seguranca
        </h3>
        <p class="text-sm text-gray-600">Receba alerta de pico de tentativas bloqueadas de login via WhatsApp (Wasender).</p>
        <div>
          <label class="block text-sm font-medium text-gray-700 mb-1">Telefone do administrador</label>
          <input
            v-model="securityForm.security_whatsapp_phone"
            type="text"
            class="w-full py-3 px-3 border border-gray-300 rounded-xl text-sm"
            placeholder="Ex.: 73999998888"
          >
          <p class="text-xs text-gray-500 mt-1">Formato aceito: DDD + numero (o sistema salva em 55XXXXXXXXXXX).</p>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <button @click="salvarConfiguracoesSeguranca" :disabled="salvandoSeguranca || testandoSeguranca" class="w-full py-3 px-4 text-sm font-bold rounded-xl text-white bg-green-600 hover:bg-green-700 transition-all shadow-lg">
            <i class="fas fa-save mr-2" /> {{ salvandoSeguranca ? 'SALVANDO...' : 'SALVAR ALERTAS DE SEGURANCA' }}
          </button>
          <button @click="testarAlertaSeguranca" :disabled="testandoSeguranca || salvandoSeguranca" class="w-full py-3 px-4 text-sm font-bold rounded-xl text-white bg-emerald-600 hover:bg-emerald-700 transition-all shadow-lg">
            <i class="fab fa-whatsapp mr-2" /> {{ testandoSeguranca ? 'ENVIANDO TESTE...' : 'TESTAR ALERTA WHATSAPP' }}
          </button>
        </div>
      </div>

      <div v-show="contaSubTab === 'celular' && !isAdmin" class="glass p-6 rounded-3xl shadow-2xl space-y-2 mt-5">
        <h3 class="text-lg font-bold text-gray-900 flex items-center gap-2">
          <i class="fab fa-whatsapp text-green-600" /> Configuracoes do Celular
        </h3>
        <p class="text-sm text-gray-600">Somente administradores podem editar o telefone de alerta de seguranca.</p>
      </div>
    </div>

    <div v-show="tab === 'servidores' && isAdmin" class="max-w-4xl mx-auto">
      <div class="glass p-6 rounded-3xl shadow-2xl mb-6">
        <h2 class="text-lg font-bold text-gray-900 mb-4 flex items-center gap-2">
          <i class="fas fa-plus-circle text-indigo-600" /> Adicionar Servidor
        </h2>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
          <div>
            <label class="block text-xs font-semibold text-gray-600 mb-1">Nome</label>
            <input v-model="serverForm.nome" class="w-full py-2.5 px-3 border border-gray-300 rounded-xl text-sm" placeholder="Ex: Servidor Principal">
          </div>
          <div>
            <label class="block text-xs font-semibold text-gray-600 mb-1">IP</label>
            <input v-model="serverForm.ip" class="w-full py-2.5 px-3 border border-gray-300 rounded-xl text-sm" placeholder="Ex: 192.168.0.1">
          </div>
          <div>
            <label class="block text-xs font-semibold text-gray-600 mb-1">Porta SSH</label>
            <input v-model.number="serverForm.port" type="number" min="1" max="65535" class="w-full py-2.5 px-3 border border-gray-300 rounded-xl text-sm">
          </div>
          <div>
            <label class="block text-xs font-semibold text-gray-600 mb-1">Usuario SSH</label>
            <input v-model="serverForm.usuario" class="w-full py-2.5 px-3 border border-gray-300 rounded-xl text-sm" placeholder="admin">
          </div>
          <div>
            <label class="block text-xs font-semibold text-gray-600 mb-1">Senha SSH</label>
            <input v-model="serverForm.senha" type="password" class="w-full py-2.5 px-3 border border-gray-300 rounded-xl text-sm" placeholder="******">
          </div>
          <div class="flex items-end">
            <button @click="adicionarServidor" :disabled="salvandoServer" class="w-full py-2.5 px-4 text-sm font-bold rounded-xl text-white bg-indigo-600 hover:bg-indigo-700 transition-all shadow-lg">
              <i class="fas fa-plus mr-1" /> {{ salvandoServer ? 'Salvando...' : 'Adicionar' }}
            </button>
          </div>
        </div>
      </div>

      <div class="glass p-6 rounded-3xl shadow-2xl">
        <h2 class="text-lg font-bold text-gray-900 mb-4 flex items-center gap-2">
          <i class="fas fa-server text-indigo-600" /> Servidores Cadastrados
          <span class="text-xs font-normal bg-indigo-100 text-indigo-700 px-2 py-0.5 rounded-full">{{ servidores.length }}</span>
        </h2>

        <div class="overflow-x-auto">
          <table class="w-full text-sm">
            <thead>
              <tr class="text-left text-xs font-semibold text-gray-500 uppercase border-b border-gray-200">
                <th class="py-3 px-3">Nome</th><th class="py-3 px-3">IP</th><th class="py-3 px-3">Porta</th><th class="py-3 px-3">Usuario</th><th class="py-3 px-3">Status</th><th class="py-3 px-3 text-right">Acoes</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="srv in servidores" :key="srv.id" class="border-b border-gray-100 hover:bg-indigo-50/50 transition-colors">
                <td class="py-3 px-3 font-semibold text-gray-900">{{ srv.nome }}</td>
                <td class="py-3 px-3 font-mono text-gray-600">{{ srv.ip }}</td>
                <td class="py-3 px-3 text-gray-600">{{ srv.port }}</td>
                <td class="py-3 px-3 text-gray-600">{{ srv.usuario }}</td>
                <td class="py-3 px-3">
                  <span class="inline-flex items-center gap-1 text-xs font-bold px-2 py-1 rounded-full" :class="srv.ativo ? 'text-green-700 bg-green-100' : 'text-gray-500 bg-gray-100'">
                    <span class="w-1.5 h-1.5 rounded-full" :class="srv.ativo ? 'bg-green-500' : 'bg-gray-400'" /> {{ srv.ativo ? 'Ativo' : 'Inativo' }}
                  </span>
                </td>
                <td class="py-3 px-3 text-right">
                  <div class="flex gap-1 justify-end">
                    <button @click="abrirEdicaoServidor(srv)" class="p-2 text-indigo-600 hover:bg-indigo-100 rounded-lg" title="Editar"><i class="fas fa-edit text-xs" /></button>
                    <button @click="toggleServidor(srv.id)" class="p-2 rounded-lg" :class="srv.ativo ? 'text-yellow-600 hover:bg-yellow-100' : 'text-green-600 hover:bg-green-100'" :title="srv.ativo ? 'Desativar' : 'Ativar'"><i class="fas" :class="srv.ativo ? 'fa-toggle-on' : 'fa-toggle-off'" /></button>
                    <button @click="excluirServidor(srv.id)" class="p-2 text-red-600 hover:bg-red-100 rounded-lg" title="Excluir"><i class="fas fa-trash text-xs" /></button>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <div v-if="editServer" class="fixed inset-0 bg-black/50 flex items-center justify-center z-50">
        <div class="glass p-6 rounded-3xl shadow-2xl w-full max-w-lg mx-4">
          <h3 class="text-lg font-bold text-gray-900 mb-4"><i class="fas fa-edit text-indigo-600" /> Editar Servidor</h3>
          <div class="grid grid-cols-2 gap-4">
            <div class="col-span-2"><label class="text-xs">Nome</label><input v-model="editServer.nome" class="w-full py-2.5 px-3 border border-gray-300 rounded-xl text-sm"></div>
            <div><label class="text-xs">IP</label><input v-model="editServer.ip" class="w-full py-2.5 px-3 border border-gray-300 rounded-xl text-sm"></div>
            <div><label class="text-xs">Porta</label><input v-model.number="editServer.port" type="number" class="w-full py-2.5 px-3 border border-gray-300 rounded-xl text-sm"></div>
            <div><label class="text-xs">Usuario</label><input v-model="editServer.usuario" class="w-full py-2.5 px-3 border border-gray-300 rounded-xl text-sm"></div>
            <div><label class="text-xs">Senha</label><input v-model="editServer.senha" type="password" class="w-full py-2.5 px-3 border border-gray-300 rounded-xl text-sm"></div>
          </div>
          <div class="flex gap-3 pt-4">
            <button @click="editServer = null" class="flex-1 py-2.5 px-4 text-sm font-semibold rounded-xl border border-gray-300 text-gray-700">Cancelar</button>
            <button @click="salvarEdicaoServidor" class="flex-1 py-2.5 px-4 text-sm font-bold rounded-xl text-white bg-indigo-600 hover:bg-indigo-700"><i class="fas fa-save mr-1" /> Salvar</button>
          </div>
        </div>
      </div>
    </div>

    <div v-show="tab === 'usuarios' && isAdmin" class="max-w-4xl mx-auto">
      <div class="glass p-6 rounded-3xl shadow-2xl mb-6">
        <h2 class="text-lg font-bold text-gray-900 mb-4"><i class="fas fa-user-plus text-green-600" /> Adicionar Novo Usuario</h2>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
          <div><label class="block text-xs mb-1">Nome</label><input v-model="userForm.nome" class="w-full py-2.5 px-3 border border-gray-300 rounded-xl text-sm"></div>
          <div><label class="block text-xs mb-1">Login</label><input v-model="userForm.login" class="w-full py-2.5 px-3 border border-gray-300 rounded-xl text-sm"></div>
          <div><label class="block text-xs mb-1">Senha</label><input v-model="userForm.senha" type="password" class="w-full py-2.5 px-3 border border-gray-300 rounded-xl text-sm"></div>
          <div>
            <label class="block text-xs mb-1">Perfil</label>
            <select v-model="userForm.role" class="w-full py-2.5 px-3 border border-gray-300 rounded-xl text-sm">
              <option value="atendente">Atendente</option>
              <option value="admin">Administrador</option>
            </select>
          </div>
          <div class="sm:col-span-2 lg:col-span-4">
            <button @click="adicionarUsuario" :disabled="salvandoUser" class="w-full sm:w-auto py-2.5 px-6 text-sm font-bold rounded-xl text-white bg-green-600 hover:bg-green-700 shadow-lg">
              <i class="fas fa-user-plus mr-2" /> {{ salvandoUser ? 'Salvando...' : 'Adicionar Usuario' }}
            </button>
          </div>
        </div>
      </div>

      <div class="glass p-6 rounded-3xl shadow-2xl">
        <h2 class="text-lg font-bold text-gray-900 mb-4"><i class="fas fa-users text-indigo-600" /> Usuarios Cadastrados <span class="text-xs font-normal bg-indigo-100 text-indigo-700 px-2 py-0.5 rounded-full">{{ usuarios.length }}</span></h2>
        <div class="overflow-x-auto">
          <table class="w-full text-sm">
            <thead>
              <tr class="text-left text-xs font-semibold text-gray-500 uppercase border-b border-gray-200">
                <th class="py-3 px-3">ID</th><th class="py-3 px-3">Nome</th><th class="py-3 px-3">Login</th><th class="py-3 px-3">Perfil</th><th class="py-3 px-3">Status</th><th class="py-3 px-3">Criado</th><th class="py-3 px-3 text-right">Acoes</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="u in usuarios" :key="u.id" class="border-b border-gray-100 hover:bg-indigo-50/50">
                <td class="py-3 px-3 font-mono text-gray-600">#{{ u.id }}</td>
                <td class="py-3 px-3 font-semibold text-gray-900">{{ u.nome }}</td>
                <td class="py-3 px-3 text-gray-600">{{ u.login }}</td>
                <td class="py-3 px-3">
                  <span class="inline-flex items-center gap-1 text-xs font-bold px-2 py-1 rounded-full" :class="u.role === 'admin' ? 'text-purple-700 bg-purple-100' : 'text-blue-700 bg-blue-100'">
                    <i class="fas" :class="u.role === 'admin' ? 'fa-crown' : 'fa-headset'" /> {{ u.role === 'admin' ? 'Admin' : 'Atendente' }}
                  </span>
                </td>
                <td class="py-3 px-3">
                  <span class="inline-flex items-center gap-1 text-xs font-bold px-2 py-1 rounded-full" :class="u.ativo ? 'text-green-700 bg-green-100' : 'text-gray-500 bg-gray-100'">{{ u.ativo ? 'Ativo' : 'Inativo' }}</span>
                </td>
                <td class="py-3 px-3 text-gray-600 text-xs">{{ (u.criado_em || '').replace('T', ' ').slice(0, 16) }}</td>
                <td class="py-3 px-3 text-right">
                  <div class="flex gap-1 justify-end">
                    <button @click="abrirEdicaoUsuario(u)" class="p-2 text-indigo-600 hover:bg-indigo-100 rounded-lg"><i class="fas fa-edit text-xs" /></button>
                    <button v-if="u.id !== atendente.id" @click="toggleUsuario(u.id)" class="p-2 rounded-lg" :class="u.ativo ? 'text-yellow-600 hover:bg-yellow-100' : 'text-green-600 hover:bg-green-100'"><i class="fas" :class="u.ativo ? 'fa-toggle-on' : 'fa-toggle-off'" /></button>
                    <button v-if="u.id !== atendente.id" @click="excluirUsuario(u.id)" class="p-2 text-red-600 hover:bg-red-100 rounded-lg"><i class="fas fa-trash text-xs" /></button>
                    <span v-else class="p-2 text-gray-400"><i class="fas fa-lock text-xs" /></span>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <div v-if="editUser" class="fixed inset-0 bg-black/50 flex items-center justify-center z-50">
        <div class="glass p-6 rounded-3xl shadow-2xl w-full max-w-lg mx-4">
          <h3 class="text-lg font-bold text-gray-900 mb-4"><i class="fas fa-user-edit text-indigo-600" /> Editar Usuario</h3>
          <div class="space-y-4">
            <div><label class="block text-xs mb-1">Nome</label><input v-model="editUser.nome" class="w-full py-2.5 px-3 border border-gray-300 rounded-xl text-sm"></div>
            <div><label class="block text-xs mb-1">Login</label><input v-model="editUser.login" class="w-full py-2.5 px-3 border border-gray-300 rounded-xl text-sm"></div>
            <div><label class="block text-xs mb-1">Nova senha (opcional)</label><input v-model="editUser.senha" type="password" class="w-full py-2.5 px-3 border border-gray-300 rounded-xl text-sm"></div>
            <div>
              <label class="block text-xs mb-1">Perfil</label>
              <select v-model="editUser.role" class="w-full py-2.5 px-3 border border-gray-300 rounded-xl text-sm">
                <option value="atendente">Atendente</option>
                <option value="admin">Administrador</option>
              </select>
            </div>
          </div>
          <div class="flex gap-3 pt-4">
            <button @click="editUser = null" class="flex-1 py-2.5 px-4 text-sm font-semibold rounded-xl border border-gray-300 text-gray-700">Cancelar</button>
            <button @click="salvarEdicaoUsuario" class="flex-1 py-2.5 px-4 text-sm font-bold rounded-xl text-white bg-indigo-600 hover:bg-indigo-700"><i class="fas fa-save mr-1" /> Salvar</button>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>

<style scoped>
.glass { background: rgba(255, 255, 255, 0.95); backdrop-filter: blur(10px); }
.tab-active { background: white; color: #4f46e5; box-shadow: 0 2px 8px rgba(0,0,0,0.08); }
.tab-inactive { background: transparent; color: rgba(255,255,255,0.7); }
.tab-inactive:hover { color: white; background: rgba(255,255,255,0.1); }
</style>
