<script setup>
import { Head } from '@inertiajs/vue3';
import ClientLayout from '../../Layouts/ClientLayout.vue';
</script>

<template>
  <Head title="Senha Wi-Fi" />
  <ClientLayout>
    <section class="panel-card p-5 space-y-3">
      <h2 class="text-xl font-black">Alterar Senha Wi-Fi</h2>
      <p class="text-sm text-slate-500">Funcao em migracao. Use o atendimento para alterar sua senha Wi-Fi.</p>
      <input class="w-full border border-slate-300 rounded-xl p-3 bg-slate-50" placeholder="Senha atual" type="password" disabled />
      <input class="w-full border border-slate-300 rounded-xl p-3 bg-slate-50" placeholder="Nova senha Wi-Fi" type="password" disabled />
      <button class="w-full bg-slate-300 text-slate-600 rounded-xl py-3 font-bold" disabled>Indisponivel nesta etapa</button>
    </section>
  </ClientLayout>
</template>
