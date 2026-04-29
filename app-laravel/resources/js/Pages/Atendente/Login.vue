<script setup>
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { onMounted, ref } from 'vue';
import { usePortalPath } from '../../composables/usePortalPath';

const form = useForm({ login: '', senha: '' });
const { withBase } = usePortalPath();
const page = usePage();
const submit = () => form.post(withBase('/login-atendente.php'));
const lockoutSeconds = ref(Number(page.props.flash?.login_lockout_seconds ?? 0));

onMounted(() => {
  if (lockoutSeconds.value > 0) {
    const timer = setInterval(() => {
      if (lockoutSeconds.value <= 0) {
        clearInterval(timer);
        return;
      }
      lockoutSeconds.value -= 1;
    }, 1000);
  }
});
</script>

<template>
  <Head title="Login Atendente" />
  <div class="min-h-screen flex items-center justify-center p-4 bg-gradient-to-br from-indigo-600 to-purple-800">
    <form @submit.prevent="submit" class="w-full max-w-md glass-card p-8 space-y-5">
      <div class="text-center">
        <div class="w-16 h-16 bg-indigo-100 rounded-full flex items-center justify-center mx-auto mb-4">
          <i class="fas fa-headset text-3xl text-indigo-600" />
        </div>
        <h1 class="text-2xl font-black">Painel de Atendimento</h1>
      </div>
      <div v-if="$page.props.flash?.error" class="bg-red-50 border-l-4 border-red-500 p-3 rounded-md text-sm text-red-700">
        {{ $page.props.flash.error }}
      </div>
      <div v-if="lockoutSeconds > 0" class="bg-amber-50 border-l-4 border-amber-500 p-3 rounded-md text-sm text-amber-700">
        Login bloqueado temporariamente. Aguarde {{ lockoutSeconds }}s para tentar novamente.
      </div>
      <input
        v-model="form.login"
        class="w-full rounded-xl border border-slate-300 px-4 py-3"
        placeholder="Login"
        type="text"
        autocomplete="username"
      />
      <input v-model="form.senha" class="w-full rounded-xl border border-slate-300 px-4 py-3" placeholder="Senha" type="password" />
      <button class="w-full bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl py-3 font-bold transition-colors" :disabled="form.processing">ENTRAR</button>
    </form>
  </div>
</template>
