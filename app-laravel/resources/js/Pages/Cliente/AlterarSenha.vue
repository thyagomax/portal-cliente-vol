<script setup>
import { Head } from '@inertiajs/vue3';
import { ref } from 'vue';
import ClientLayout from '../../Layouts/ClientLayout.vue';
import { usePortalPath } from '../../composables/usePortalPath';

const { withBase } = usePortalPath();
const senhaAtual = ref('');
const novaSenha = ref('');
const confirmarSenha = ref('');
const carregando = ref(false);
const sucesso = ref('');
const erro = ref('');

const limparMensagens = () => {
  sucesso.value = '';
  erro.value = '';
};

const enviar = async () => {
  limparMensagens();

  if (!senhaAtual.value || !novaSenha.value || !confirmarSenha.value) {
    erro.value = 'Preencha todos os campos.';
    return;
  }

  if (novaSenha.value !== confirmarSenha.value) {
    erro.value = 'A nova senha e a confirmacao nao coincidem.';
    return;
  }

  carregando.value = true;
  try {
    const { data } = await window.axios.post(withBase('/api/cliente/alterar-senha-central'), {
      senha_atual: senhaAtual.value,
      nova_senha: novaSenha.value,
      confirmar_senha: confirmarSenha.value,
    });

    if (data?.success) {
      sucesso.value = data.mensagem || 'Senha alterada com sucesso!';
      senhaAtual.value = '';
      novaSenha.value = '';
      confirmarSenha.value = '';
      return;
    }

    erro.value = data?.mensagem || 'Nao foi possivel alterar a senha.';
  } catch (e) {
    erro.value = e?.response?.data?.mensagem || 'Erro ao alterar senha.';
  } finally {
    carregando.value = false;
  }
};
</script>

<template>
  <Head title="Alterar Senha" />
  <ClientLayout>
    <section class="panel-card p-5 space-y-4">
      <h2 class="text-xl font-black">Alterar Senha da Central</h2>
      <p class="text-sm text-slate-500">Depois da troca, a auto-liberacao passa a usar a nova senha automaticamente.</p>

      <div v-if="sucesso" class="bg-emerald-50 text-emerald-700 border border-emerald-100 rounded-xl px-4 py-3 text-sm">
        {{ sucesso }}
      </div>
      <div v-if="erro" class="bg-red-50 text-red-700 border border-red-100 rounded-xl px-4 py-3 text-sm">
        {{ erro }}
      </div>

      <div class="space-y-3">
        <input v-model="senhaAtual" class="w-full border border-slate-300 rounded-xl p-3 bg-slate-50" placeholder="Senha atual" type="password" @input="limparMensagens">
        <input v-model="novaSenha" class="w-full border border-slate-300 rounded-xl p-3 bg-slate-50" placeholder="Nova senha" type="password" @input="limparMensagens">
        <input v-model="confirmarSenha" class="w-full border border-slate-300 rounded-xl p-3 bg-slate-50" placeholder="Confirmar nova senha" type="password" @input="limparMensagens">
      </div>

      <button class="w-full bg-blue-600 text-white rounded-xl py-3 font-bold hover:bg-blue-700 disabled:opacity-60" :disabled="carregando" @click="enviar">
        {{ carregando ? 'Alterando...' : 'ALTERAR SENHA' }}
      </button>
    </section>
  </ClientLayout>
</template>
