<script setup>
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { onMounted, ref } from 'vue';
import { usePortalPath } from '../../composables/usePortalPath';

const form = useForm({ cpf: '', senha: '' });
const { withBase } = usePortalPath();
const page = usePage();
const submit = () => form.post(withBase('/login'));
const mostrarSenha = ref(false);
const mostrarSplash = ref(true);
const lockoutSeconds = ref(Number(page.props.flash?.login_lockout_seconds ?? 0));

const mascaraCpfCnpj = () => {
  let value = form.cpf.replace(/\D/g, '').slice(0, 14);
  if (value.length <= 11) {
    value = value.replace(/(\d{3})(\d)/, '$1.$2');
    value = value.replace(/(\d{3})(\d)/, '$1.$2');
    value = value.replace(/(\d{3})(\d{1,2})$/, '$1-$2');
  } else {
    value = value.replace(/^(\d{2})(\d)/, '$1.$2');
    value = value.replace(/^(\d{2})\.(\d{3})(\d)/, '$1.$2.$3');
    value = value.replace(/\.(\d{3})(\d)/, '.$1/$2');
    value = value.replace(/(\d{4})(\d)/, '$1-$2');
  }
  form.cpf = value;
};

const fecharSplash = () => {
  mostrarSplash.value = false;
};

onMounted(() => {
  setTimeout(() => {
    mostrarSplash.value = false;
  }, 6000);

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
  <Head title="Login" />
  <div v-if="mostrarSplash" class="fixed inset-0 z-[9999] bg-black flex items-center justify-center">
    <video autoplay muted playsinline class="w-full h-full object-cover" @ended="fecharSplash">
      <source :src="withBase('/videovol.mp4')" type="video/mp4" />
    </video>
    <button type="button" class="absolute right-4 top-4 border border-white/40 bg-black/40 text-white rounded-full px-3 py-2 text-sm font-semibold" @click="fecharSplash">
      Pular
    </button>
  </div>
  <div class="min-h-screen flex items-center justify-center p-4 sm:p-6 bg-gradient-to-br from-blue-600 to-indigo-800">
    <form @submit.prevent="submit" class="w-full max-w-md glass-card p-8 space-y-5">
      <div class="text-center space-y-2">
        <img :src="withBase('/assets/img/logo.png')" alt="Volfibra VOL" class="h-14 mx-auto object-contain" />
        <h2 class="text-2xl font-black text-slate-900">Bem-vindo de volta!</h2>
        <p class="text-sm text-slate-500">Acesse sua área do cliente com CPF e senha da Central</p>
      </div>

      <div v-if="$page.props.flash?.error" class="bg-red-50 border-l-4 border-red-500 p-3 rounded-md text-sm text-red-700">
        {{ $page.props.flash.error }}
      </div>
      <div v-if="lockoutSeconds > 0" class="bg-amber-50 border-l-4 border-amber-500 p-3 rounded-md text-sm text-amber-700">
        Login bloqueado temporariamente. Aguarde {{ lockoutSeconds }}s para tentar novamente.
      </div>

      <div class="space-y-4">
        <div>
          <label class="block text-sm font-semibold text-slate-700 mb-1">CPF ou CNPJ</label>
          <div class="relative">
            <i class="fas fa-id-card absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" />
            <input
              v-model="form.cpf"
              class="w-full rounded-xl border border-slate-300 pl-10 pr-3 py-3"
              placeholder="000.000.000-00"
              inputmode="numeric"
              autocomplete="username"
              @input="mascaraCpfCnpj"
            />
          </div>
        </div>

        <div>
          <label class="block text-sm font-semibold text-slate-700 mb-1">Senha da Central</label>
          <div class="relative">
            <i class="fas fa-lock absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" />
            <input v-model="form.senha" :type="mostrarSenha ? 'text' : 'password'" class="w-full rounded-xl border border-slate-300 pl-10 pr-10 py-3" placeholder="Sua senha da Central do Assinante" />
            <button type="button" class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400" @click="mostrarSenha = !mostrarSenha">
              <i :class="mostrarSenha ? 'fas fa-eye-slash' : 'fas fa-eye'" />
            </button>
          </div>
        </div>
      </div>

      <button class="w-full btn-primary py-3" :disabled="form.processing">
        <i class="fas fa-sign-in-alt" />
        ACESSAR MINHA AREA
      </button>

      <p class="text-center text-xs text-slate-500">
        <i class="fas fa-lock text-blue-400 mr-1" />
        Acesso seguro e criptografado
      </p>
    </form>
  </div>
</template>
