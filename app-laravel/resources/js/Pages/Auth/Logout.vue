<script setup>
import { Head } from '@inertiajs/vue3';
import { onMounted } from 'vue';
import { usePortalPath } from '../../composables/usePortalPath';

const { withBase } = usePortalPath();

onMounted(() => {
  setTimeout(() => {
    window.location.href = withBase('/login');
  }, 2000);
});
</script>

<template>
  <Head title="Saindo..." />
  <div class="bg-slate-50 min-h-dvh flex items-center justify-center p-4">
    <div class="max-w-sm w-full text-center">
      <div class="bg-white p-10 rounded-[2.5rem] shadow-xl shadow-slate-200 border border-slate-100">
        <div class="w-20 h-20 bg-blue-50 rounded-full flex items-center justify-center text-blue-600 mx-auto mb-6">
          <i class="fas fa-sign-out-alt text-3xl" />
        </div>
        <h2 class="text-2xl font-black text-slate-900">Ate logo!</h2>
        <p class="text-slate-500 mt-2">Sua sessao foi encerrada com seguranca.</p>

        <div class="mt-8">
          <div class="w-full bg-slate-100 h-1.5 rounded-full overflow-hidden">
            <div class="bg-blue-600 h-full animate-[loading_2s_ease-in-out_infinite]" />
          </div>
          <p class="text-[10px] font-black text-slate-400 uppercase tracking-widest mt-4">Redirecionando para o login...</p>
        </div>
      </div>
    </div>
  </div>
</template>
