<script setup>
import { Head } from '@inertiajs/vue3';
import { ref } from 'vue';
import ClientPageLayout from '../../Layouts/ClientPageLayout.vue';

defineProps({ cliente: Object });

const modalSenhaAberto = ref(false);
const senhaAtual = ref('');
const novaSenha = ref('');
const confirmarSenha = ref('');

const mostrarSenhaAtual = ref(false);
const mostrarNovaSenha = ref(false);
const mostrarConfirmarSenha = ref(false);

const carregandoSenha = ref(false);
const msgSenha = ref('');
const msgTipo = ref('sucesso');

const abrirModalSenha = () => {
  modalSenhaAberto.value = true;
  senhaAtual.value = '';
  novaSenha.value = '';
  confirmarSenha.value = '';
  mostrarSenhaAtual.value = false;
  mostrarNovaSenha.value = false;
  mostrarConfirmarSenha.value = false;
  msgSenha.value = '';
};

const fecharModalSenha = () => {
  modalSenhaAberto.value = false;
};

const alterarSenha = async () => {
  msgSenha.value = '';

  if (!senhaAtual.value || !novaSenha.value || !confirmarSenha.value) {
    msgTipo.value = 'erro';
    msgSenha.value = 'Preencha todos os campos.';
    return;
  }

  if (novaSenha.value !== confirmarSenha.value) {
    msgTipo.value = 'erro';
    msgSenha.value = 'A nova senha e a confirmacao nao coincidem.';
    return;
  }

  if (novaSenha.value.length < 6) {
    msgTipo.value = 'erro';
    msgSenha.value = 'A nova senha deve ter pelo menos 6 caracteres.';
    return;
  }

  carregandoSenha.value = true;
  try {
    const { data } = await window.axios.post('/portal-cliente/api/cliente/alterar-senha-central', {
      senha_atual: senhaAtual.value,
      nova_senha: novaSenha.value,
      confirmar_senha: confirmarSenha.value,
    });

    if (data?.success) {
      msgTipo.value = 'sucesso';
      msgSenha.value = data.mensagem || 'Senha alterada com sucesso!';
      senhaAtual.value = '';
      novaSenha.value = '';
      confirmarSenha.value = '';
      window.setTimeout(() => {
        fecharModalSenha();
      }, 1800);
      return;
    }

    msgTipo.value = 'erro';
    msgSenha.value = data?.mensagem || 'Nao foi possivel alterar a senha.';
  } catch (error) {
    msgTipo.value = 'erro';
    msgSenha.value = error?.response?.data?.mensagem || 'Erro de conexao. Tente novamente.';
  } finally {
    carregandoSenha.value = false;
  }
};
</script>

<template>
  <Head title="Meus Dados" />
  <ClientPageLayout title="Meus Dados" :show-logout="true">
    <section class="panel-card p-6 text-center space-y-4">
      <div class="w-20 h-20 rounded-3xl bg-blue-600 text-white mx-auto flex items-center justify-center text-4xl font-bold">
        {{ (cliente.nome || 'C').charAt(0).toUpperCase() }}
      </div>
      <h2 class="text-xl font-semibold text-slate-900 tracking-tight">{{ cliente.nome }}</h2>
      <div class="flex justify-center gap-2">
        <span class="px-3 py-1 bg-slate-100 rounded-full text-[11px] text-slate-500 font-semibold uppercase">Contrato #{{ cliente.contrato_id || '174' }}</span>
        <span class="px-3 py-1 bg-emerald-100 rounded-full text-[11px] text-emerald-700 font-semibold uppercase">{{ cliente.status || 'Ativo' }}</span>
      </div>
    </section>

    <section>
      <h3 class="text-xs uppercase tracking-widest text-slate-400 font-black mb-3">Informacoes Pessoais</h3>
      <div class="panel-card p-0 overflow-hidden">
        <div class="flex items-center justify-between p-4 border-b border-slate-200">
          <span class="text-xs font-semibold text-slate-400 uppercase">CPF/CNPJ</span>
          <span class="font-semibold text-slate-800">{{ cliente.cpf_mask || cliente.cpf || '---' }}</span>
        </div>
        <div class="flex items-center justify-between p-4">
          <span class="text-xs font-semibold text-slate-400 uppercase">Telefone</span>
          <span class="font-semibold text-slate-800">{{ cliente.telefone }}</span>
        </div>
      </div>
    </section>

    <section>
      <h3 class="text-xs uppercase tracking-widest text-slate-400 font-black mb-3">Endereco de Instalacao</h3>
      <div class="panel-card p-4 flex items-center gap-3">
        <div class="w-10 h-10 rounded-xl bg-slate-50 text-slate-400 flex items-center justify-center">
          <i class="fas fa-map-marker-alt" />
        </div>
        <div class="space-y-0.5">
          <p class="text-sm text-slate-700 leading-tight">Endereco: {{ cliente.endereco_linha || 'Nao informado' }}</p>
          <p class="text-sm text-slate-700 leading-tight">Bairro: {{ cliente.bairro || 'Nao informado' }}</p>
          <p class="text-sm text-slate-700 leading-tight">Cidade: {{ cliente.cidade || 'Nao informado' }}</p>
          <p class="text-sm text-slate-700 leading-tight">CEP: {{ cliente.cep || '45745-000' }}</p>
        </div>
      </div>
    </section>

    <section class="space-y-3">
      <h3 class="text-xs uppercase tracking-widest text-slate-400 font-black">Seguranca</h3>
      <div class="panel-card p-0 overflow-hidden">
        <button class="w-full p-4 flex items-center justify-between hover:bg-slate-50 transition-colors" @click="abrirModalSenha">
          <div class="flex items-center gap-3">
            <div class="w-10 h-10 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center">
              <i class="fas fa-key" />
            </div>
            <div class="text-left">
              <p class="font-semibold text-slate-900">Alterar Senha</p>
              <p class="text-xs text-slate-500">Senha da Central do Assinante</p>
            </div>
          </div>
          <i class="fas fa-chevron-right text-slate-300" />
        </button>
      </div>
    </section>

    <div v-if="modalSenhaAberto" class="fixed inset-0 z-50">
      <button class="absolute inset-0 w-full h-full bg-black/50 backdrop-blur-sm" @click="fecharModalSenha" />

      <div class="absolute bottom-0 left-0 right-0 bg-white rounded-t-[2rem] p-6 max-w-lg mx-auto animate-slide-up">
        <div class="w-12 h-1 bg-slate-300 rounded-full mx-auto mb-6" />
        <h3 class="text-lg font-black text-slate-900 mb-6">Alterar Senha da Central</h3>

        <div v-if="msgSenha" class="mb-4 p-4 rounded-2xl text-sm font-bold" :class="msgTipo === 'sucesso' ? 'bg-emerald-50 text-emerald-700' : 'bg-red-50 text-red-700'">
          {{ msgSenha }}
        </div>

        <form class="space-y-4" @submit.prevent="alterarSenha">
          <div>
            <label class="text-xs font-bold text-slate-400 uppercase tracking-wide mb-1 block">Senha Atual</label>
            <div class="relative">
              <input
                v-model="senhaAtual"
                :type="mostrarSenhaAtual ? 'text' : 'password'"
                required
                class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-2xl text-sm font-medium focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent pr-12"
                placeholder="Digite sua senha atual"
              >
              <button type="button" class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600" @click="mostrarSenhaAtual = !mostrarSenhaAtual">
                <i :class="mostrarSenhaAtual ? 'fas fa-eye-slash' : 'fas fa-eye'" />
              </button>
            </div>
          </div>

          <div>
            <label class="text-xs font-bold text-slate-400 uppercase tracking-wide mb-1 block">Nova Senha</label>
            <div class="relative">
              <input
                v-model="novaSenha"
                :type="mostrarNovaSenha ? 'text' : 'password'"
                required
                minlength="6"
                class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-2xl text-sm font-medium focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent pr-12"
                placeholder="Minimo 6 caracteres"
              >
              <button type="button" class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600" @click="mostrarNovaSenha = !mostrarNovaSenha">
                <i :class="mostrarNovaSenha ? 'fas fa-eye-slash' : 'fas fa-eye'" />
              </button>
            </div>
          </div>

          <div>
            <label class="text-xs font-bold text-slate-400 uppercase tracking-wide mb-1 block">Confirmar Nova Senha</label>
            <div class="relative">
              <input
                v-model="confirmarSenha"
                :type="mostrarConfirmarSenha ? 'text' : 'password'"
                required
                minlength="6"
                class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-2xl text-sm font-medium focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent pr-12"
                placeholder="Repita a nova senha"
              >
              <button type="button" class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600" @click="mostrarConfirmarSenha = !mostrarConfirmarSenha">
                <i :class="mostrarConfirmarSenha ? 'fas fa-eye-slash' : 'fas fa-eye'" />
              </button>
            </div>
          </div>

          <button type="submit" :disabled="carregandoSenha" class="w-full py-3.5 bg-blue-600 hover:bg-blue-700 text-white font-bold rounded-2xl transition-colors flex items-center justify-center gap-2 disabled:opacity-50 disabled:cursor-not-allowed">
            <i class="fas fa-key" />
            <span>{{ carregandoSenha ? 'Alterando...' : 'Alterar Senha' }}</span>
          </button>
        </form>

        <button class="w-full py-3 mt-3 text-slate-400 font-bold text-sm hover:text-slate-600 transition-colors" @click="fecharModalSenha">
          Cancelar
        </button>
      </div>
    </div>
  </ClientPageLayout>
</template>

<style scoped>
@keyframes slide-up {
  from { transform: translateY(100%); }
  to { transform: translateY(0); }
}

.animate-slide-up {
  animation: slide-up 0.3s ease-out;
}
</style>
