<script setup>
/**
 * [Paket 48] «Turlarni belgilash» — namuna turi hali belgilanmagan sinov profillari.
 * Tizim profil nomidan tur va holatni taklif qiladi («Bo'tana Au» → Bo'tana); admin tekshirib, «Saqlash»ni bosadi.
 * Tur hali yo'q bo'lsa — profillarda takrorlanadigan birinchi so'zdan yangi tur yaratish taklif qilinadi.
 */
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { Plus, Tags } from 'lucide-vue-next'
import api from '@/lib/api'
import { localized } from '@/i18n'
import BaseModal from '@/components/ui/BaseModal.vue'
import { useAuthStore } from '@/stores/auth'
import { useUiStore } from '@/stores/ui'
import { useCatalogStore } from '@/stores/catalogs'

const emit = defineEmits(['changed'])
const { t } = useI18n()
const auth = useAuthStore()
const ui = useUiStore()
const catalogs = useCatalogStore()

const canManage = computed(() => auth.can('catalog.manage'))
const open = ref(false)
const loading = ref(false)
const saving = ref(false)
const rows = ref([])
const candidates = ref([])
const types = ref([])

const errMsg = (e, fb) => e?.response?.data?.message || fb

async function load() {
  loading.value = true
  try {
    const [{ data }, list] = await Promise.all([
      api.get('/test-profiles/type-suggestions'),
      catalogs.load('sampleTypes', true),
    ])
    types.value = list
    rows.value = (data.items ?? []).map((r) => ({
      ...r,
      sample_type_id: r.suggested_type_id ?? null,
      sample_state_id: r.suggested_state_id ?? null,
      checked: !!r.suggested_type_id,
    }))
    candidates.value = data.candidates ?? []
  } catch (e) {
    ui.error(errMsg(e, t('sampleType.loadError')))
  } finally {
    loading.value = false
  }
}

function show() {
  open.value = true
  load()
}

const statesOf = (typeId) => types.value.find((x) => Number(x.id) === Number(typeId))?.states ?? []

function onType(row) {
  const ids = statesOf(row.sample_type_id).map((s) => Number(s.id))
  if (ids.length === 1) row.sample_state_id = ids[0]
  else if (!ids.includes(Number(row.sample_state_id))) row.sample_state_id = null
  row.checked = !!row.sample_type_id
}

const ready = computed(() => rows.value.filter((r) => r.checked && r.sample_type_id))

async function createType(c) {
  try {
    await api.post('/sample-types', { name_uz: c.name_uz, name_ru: c.name_ru, name_en: c.name_en })
    ui.success(t('sampleType.created', { name: c.name_uz }))
    await load()
  } catch (e) {
    ui.error(errMsg(e, t('sampleType.saveError')))
  }
}

async function save() {
  if (!ready.value.length) return
  saving.value = true
  try {
    const { data } = await api.post('/test-profiles/assign-types', {
      items: ready.value.map((r) => ({ id: r.id, sample_type_id: r.sample_type_id, sample_state_id: r.sample_state_id })),
    })
    ui.success(t('sampleType.assigned', { n: data.updated }))
    catalogs.invalidate('testProfiles')
    emit('changed')
    await load()
  } catch (e) {
    ui.error(errMsg(e, t('sampleType.saveError')))
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <button v-if="canManage" class="btn-outline" data-assign-types @click="show">
    <Tags :size="16" />
    <span class="hidden sm:inline">{{ t('sampleType.assignTitle') }}</span>
  </button>

  <BaseModal v-model="open" size="xl" :title="t('sampleType.assignTitle')" :subtitle="t('sampleType.assignSubtitle')">
    <p v-if="loading" class="text-[14px] text-ink-faint py-6 text-center">{{ t('common.loading') }}</p>

    <template v-else>
      <!-- Yangi tur nomzodlari -->
      <div v-if="candidates.length" class="mb-5 rounded-md border border-line p-3">
        <p class="text-[13px] font-semibold text-ink mb-2">{{ t('sampleType.candidates') }}</p>
        <p class="text-[12.5px] text-ink-faint mb-2">{{ t('sampleType.candidatesHint') }}</p>
        <div class="flex flex-wrap gap-2">
          <button v-for="c in candidates" :key="c.name_uz" type="button" class="btn-outline btn-sm" @click="createType(c)">
            <Plus :size="14" /> {{ c.name_uz }} <span class="text-ink-faint tnum">· {{ c.count }}</span>
          </button>
        </div>
      </div>

      <p v-if="!rows.length" class="text-[14px] text-ink-faint py-6 text-center">{{ t('sampleType.allTyped') }}</p>

      <div v-else class="overflow-x-auto rounded-md border border-line">
        <table class="w-full text-[13.5px]">
          <thead class="bg-surface-sunken text-ink-muted text-[12px] uppercase tracking-wide">
            <tr>
              <th class="w-10 px-3 py-2" />
              <th class="px-3 py-2 text-left">{{ t('profile.one') }}</th>
              <th class="px-3 py-2 text-left w-56">{{ t('sampleType.one') }}</th>
              <th class="px-3 py-2 text-left w-48">{{ t('sampleState.one') }}</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-line">
            <tr v-for="r in rows" :key="r.id" class="align-top">
              <td class="px-3 py-2 pt-3 text-center">
                <input v-model="r.checked" type="checkbox" :disabled="!r.sample_type_id" class="h-4 w-4 accent-assay-500" />
              </td>
              <td class="px-3 py-2">
                <div class="text-ink">{{ localized(r, 'name') }}</div>
                <div class="text-[12px] text-ink-faint font-mono">{{ r.code }}</div>
              </td>
              <td class="px-3 py-2">
                <select v-model="r.sample_type_id" class="field-input h-9" @change="onType(r)">
                  <option :value="null">—</option>
                  <option v-for="ty in types" :key="ty.id" :value="ty.id">{{ localized(ty, 'name') }}</option>
                </select>
                <p v-if="r.suggested_type_id && r.suggested_type_id === r.sample_type_id" class="mt-1 text-[11.5px] text-assay-600 dark:text-assay-300">{{ t('sampleType.suggested') }}</p>
              </td>
              <td class="px-3 py-2">
                <select v-model="r.sample_state_id" class="field-input h-9" :disabled="!statesOf(r.sample_type_id).length">
                  <option :value="null">—</option>
                  <option v-for="st in statesOf(r.sample_type_id)" :key="st.id" :value="st.id">{{ localized(st, 'name') }}</option>
                </select>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </template>

    <template #footer>
      <button class="btn-ghost" @click="open = false">{{ t('common.cancel') }}</button>
      <button class="btn-primary" :disabled="saving || !ready.length" @click="save">
        {{ saving ? t('common.loading') : t('sampleType.assignSave', { n: ready.length }) }}
      </button>
    </template>
  </BaseModal>
</template>
