<script setup>
import { router, Link, usePage } from '@inertiajs/vue3';
import { ref } from 'vue';
import { usePortalPath } from '../composables/usePortalPath';

defineProps({
  title: { type: String, required: true },
  backTo: { type: String, default: '/painel-modern.php' },
  showLogout: { type: Boolean, default: false },
});

const { withBase } = usePortalPath();
const page = usePage();
const saindo = ref(false);
const ativo = (segmento) => page.url.includes(segmento);

const sairCliente = async () => {
  if (saindo.value) return;
  saindo.value = true;

  try {
    if (typeof window !== 'undefined' && 'serviceWorker' in navigator) {
      const registration = await navigator.serviceWorker.ready;
      const subscription = await registration.pushManager.getSubscription();
      const endpoint = subscription?.endpoint || '';

      if (endpoint) {
        await window.axios.delete(withBase('/api/cliente/push-subscriptions'), {
          data: { endpoint },
        });
      }
    }
  } catch {
    // Mantem o logout mesmo se a limpeza da subscription falhar.
  } finally {
    router.post(withBase('/logout'));
  }
};
</script>

<template>
  <div class="min-h-dvh pb-24 bg-slate-100">
    <header class="bg-white border-b border-slate-200 sticky top-0 z-30">
      <div class="max-w-lg mx-auto px-4 h-16 flex items-center justify-between">
        <div class="flex items-center gap-3">
          <Link :href="withBase(backTo)" class="w-8 h-8 flex items-center justify-center text-slate-400 hover:text-blue-600 transition-colors">
            <i class="fas fa-arrow-left text-lg" />
          </Link>
          <h1 class="text-lg font-black text-slate-900">{{ title }}</h1>
        </div>
        <button v-if="showLogout" type="button" class="text-red-500 text-xs font-black tracking-wide uppercase disabled:opacity-60" :disabled="saindo" @click="sairCliente">
          {{ saindo ? 'Saindo...' : 'Sair' }}
        </button>
      </div>
    </header>

    <main class="max-w-lg mx-auto px-4 py-6 pb-28 space-y-4 min-h-[calc(100dvh-64px)]">
      <slot />
    </main>

    <nav class="fixed bottom-0 left-0 right-0 bg-white/90 backdrop-blur border-t border-slate-200 px-6 py-3 z-40">
      <div class="max-w-lg mx-auto flex justify-between items-center">
        <Link :href="withBase('/painel-modern.php')" class="flex flex-col items-center gap-1 transition-colors" :class="ativo('painel-modern.php') ? 'text-blue-600' : 'text-slate-400 hover:text-blue-600'">
          <i class="fas fa-home text-xl" />
          <span class="text-[10px] font-bold uppercase">Inicio</span>
        </Link>
        <Link :href="withBase('/minhas-faturas.php')" class="flex flex-col items-center gap-1 transition-colors" :class="ativo('minhas-faturas.php') ? 'text-blue-600' : 'text-slate-400 hover:text-blue-600'">
          <i class="fas fa-file-invoice-dollar text-xl" />
          <span class="text-[10px] font-bold uppercase">Faturas</span>
        </Link>
        <Link :href="withBase('/abrir-chamado.php')" class="flex flex-col items-center gap-1 transition-colors" :class="ativo('abrir-chamado.php') || ativo('chat-cliente.php') ? 'text-blue-600' : 'text-slate-400 hover:text-blue-600'">
          <i class="fas fa-comment-dots text-xl" />
          <span class="text-[10px] font-bold uppercase">Suporte</span>
        </Link>
        <Link :href="withBase('/meus-dados.php')" class="flex flex-col items-center gap-1 transition-colors" :class="ativo('meus-dados.php') ? 'text-blue-600' : 'text-slate-400 hover:text-blue-600'">
          <i class="fas fa-user-circle text-xl" />
          <span class="text-[10px] font-bold uppercase">Dados</span>
        </Link>
      </div>
    </nav>
  </div>
</template>
