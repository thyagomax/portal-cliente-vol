<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import { usePortalPath } from '../composables/usePortalPath';
const page = usePage();
const { withBase } = usePortalPath();
</script>

<template>
  <div class="min-h-screen bg-slate-100">
    <header class="bg-gradient-to-r from-blue-600 to-indigo-600 text-white">
      <div class="max-w-6xl mx-auto px-4 h-16 flex items-center justify-between">
        <h1 class="font-bold">Painel Atendente</h1>
        <div class="flex items-center gap-4 text-sm">
          <span>{{ page.props.atendente || 'Atendente' }}</span>
          <Link :href="withBase('/logout-atendente.php')" method="post" as="button" class="text-red-300 hover:text-red-200">Sair</Link>
        </div>
      </div>
    </header>
    <main class="max-w-6xl mx-auto p-4">
      <slot />
    </main>
  </div>
</template>
