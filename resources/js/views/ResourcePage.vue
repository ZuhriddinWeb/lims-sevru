<script setup>
import { computed, ref } from 'vue'
import { useRoute } from 'vue-router'
import CrudPage from '@/components/crud/CrudPage.vue'
import { getResource } from '@/resources'

// Universal sahifa: marshrut meta'sidagi resurs ta'rifini oladi va CRUD ni quradi
const route = useRoute()
const resource = computed(() => getResource(route.meta.resource))
// [P48] Resurs o'z tugmalarini qo'shishi mumkin (masalan, «Turlarni belgilash»); o'zgarsa — jadval yangilanadi
const page = ref(null)
</script>

<template>
  <CrudPage v-if="resource" ref="page" :key="resource.key" :resource="resource">
    <template v-if="resource.headerActions" #header-actions>
      <component :is="resource.headerActions" @changed="page?.refresh()" />
    </template>
    <!-- [P49] qator tugmasi (masalan, foydalanuvchi fotosi) -->
    <template v-if="resource.rowActions" #extra-actions="{ row }">
      <component :is="resource.rowActions" :row="row" @changed="page?.refresh()" />
    </template>
  </CrudPage>
</template>
