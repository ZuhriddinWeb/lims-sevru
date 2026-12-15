<script setup>
/**
 * [Paket 52] Sinov profili qatoridagi «Me'yorlar» tugmasi: har element uchun min / max / hujjat.
 * Natija chegaradan chiqsa — namunada «muvofiq emas» ko'rinadi.
 */
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { Gauge } from 'lucide-vue-next'
import api from '@/lib/api'
import { localized } from '@/i18n'
import BaseModal from '@/components/ui/BaseModal.vue'
import { useAuthStore } from '@/stores/auth'
import { useUiStore } from '@/stores/ui'
import './i18n'

const props = defineProps({ row: { type: Object, required: true } })
const emit = defineEmits(['changed'])
const { t } = useI18n()
const auth = useAuthStore()
const ui = useUiStore()

const open = ref(false)
const busy = ref(false)
const items = ref([])
const canEdit = computed(() => auth.can('catalog.manage'))
const count = computed(() => (props.row.elements ?? []).filter((e) => e.pivot && (e.pivot.norm_min != null || e.pivot.norm_max != null)).length)
const errMsg = (e) => {
  const errs = e?.response?.data?.errors
  return (errs && Object.values(errs)[0]?.[0]) || e?.response?.data?.message || t('norm.error')
}

async function show() {
  open.value = true
  busy.value = true
  try {
    const { data } = await api.get(`/test-profiles/${props.row.id}/norms`)
    items.value = data.items.map((x) => ({ ...x, norm_min: x.norm_min ?? '', norm_max: x.norm_max ?? '', norm_note: x.norm_note ?? '' }))
  } catch (e) { ui.error(errMsg(e)); open.value = false } finally { busy.value = false }
}

const num = (v) => (v === '' || v === null || v === undefined ? null : Number(String(v).replace(',', '.')))
const bad = (x) => num(x.norm_min) != null && num(x.norm_max) != null && num(x.norm_min) > num(x.norm_max)

async function save() {
  busy.value = true
  try {
    await api.put(`/test-profiles/${props.row.id}/norms`, {
      items: items.value.map((x) => ({ element_id: x.element_id, norm_min: num(x.norm_min), norm_max: num(x.norm_max), norm_note: x.norm_note || null })),
    })
    ui.success(t('norm.saved'))
    open.value = false
    emit('changed')
  } catch (e) { ui.error(errMsg(e)) } finally { busy.value = false }
}
</script>

<template>
  <button class="btn-ghost btn-sm whitespace-nowrap" :title="t('norm.button')" data-norms @click.stop="show">
    <Gauge :size="15" /> <span class="hidden xl:inline">{{ t('norm.button') }}</span><span v-if="count" class="tnum text-assay-600"> {{ count }}</span>
  </button>

  <BaseModal v-model="open" size="lg" :title="t('norm.title', { name: localized(row, 'name') || row.code })">
    <p class="mb-3 text-[12.5px] text-ink-faint">{{ t('norm.hint') }}</p>
    <div v-if="busy && !items.length" class="h-24 rounded-lg bg-surface-sunken animate-pulse" />
    <p v-else-if="!items.length" class="text-[13.5px] text-ink-muted">{{ t('norm.noElements') }}</p>
    <table v-else class="w-full text-[13.5px]">
      <thead class="text-left text-[12px] text-ink-muted">
        <tr>
          <th class="py-1.5 pr-2 font-medium">{{ t('norm.element') }}</th>
          <th class="py-1.5 pr-2 font-medium w-28">{{ t('norm.min') }}</th>
          <th class="py-1.5 pr-2 font-medium w-28">{{ t('norm.max') }}</th>
          <th class="py-1.5 pr-2 font-medium w-16">{{ t('norm.unit') }}</th>
          <th class="py-1.5 font-medium">{{ t('norm.note') }}</th>
        </tr>
      </thead>
      <tbody class="divide-y divide-line">
        <tr v-for="x in items" :key="x.element_id" class="align-top" :data-norm-row="x.element_id">
          <td class="py-1.5 pr-2"><span class="font-mono text-assay-600">{{ x.symbol }}</span> <span class="text-ink-muted">{{ localized(x, 'name') }}</span></td>
          <td class="py-1.5 pr-2"><input v-model="x.norm_min" inputmode="decimal" class="field-input h-8 tnum" :disabled="!canEdit"></td>
          <td class="py-1.5 pr-2"><input v-model="x.norm_max" inputmode="decimal" class="field-input h-8 tnum" :class="{ '!border-crit': bad(x) }" :disabled="!canEdit"></td>
          <td class="py-1.5 pr-2 pt-3 text-ink-muted">{{ x.unit || '—' }}</td>
          <td class="py-1.5"><input v-model="x.norm_note" maxlength="100" class="field-input h-8" :placeholder="t('norm.notePh')" :disabled="!canEdit"></td>
        </tr>
      </tbody>
    </table>
    <template #footer>
      <button class="btn-ghost" @click="open = false">{{ t('common.cancel') }}</button>
      <button v-if="canEdit" class="btn-primary" :disabled="busy || items.some(bad)" data-save-norms @click="save">{{ t('common.save') }}</button>
    </template>
  </BaseModal>
</template>
