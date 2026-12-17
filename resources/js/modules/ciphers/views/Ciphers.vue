<script setup>
/**
 * [Paket 53] «Shifrlar»: smena shifr varag'ini yaratish va chop etish, shifr bo'yicha qidirish (skaner), yorliq sozlamalari.
 */
import { computed, onMounted, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { CalendarClock, Printer, QrCode, Search, Settings, Wand2 } from 'lucide-vue-next'
import api from '@/lib/api'
import PageHeader from '@/components/ui/PageHeader.vue'
import BaseModal from '@/components/ui/BaseModal.vue'
import { useUiStore } from '@/stores/ui'
import { openLabels } from '../i18n'
import { MODES } from '../modes.i18n'

const { t } = useI18n()
const ui = useUiStore()

const ctx = ref(null)
const batches = ref([])
const busy = ref(false)
const today = () => new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 10)
const form = reactive({ customer_department_id: '', department_route_id: '', shift_date: today(), lab_shift_id: '', quantity: 20, notes: '' })
const errMsg = (e) => {
  const errs = e?.response?.data?.errors
  return (errs && Object.values(errs)[0]?.[0]) || e?.response?.data?.message || t('cipher.error')
}

async function load() {
  try {
    const [c, b] = await Promise.all([ctx.value ? null : api.get('/ciphers/context'), api.get('/ciphers/batches')])
    if (c) ctx.value = c.data
    batches.value = b.data
  } catch (e) { ui.error(errMsg(e)) }
}
onMounted(load)

const routes = computed(() => (ctx.value?.routes ?? []).filter((r) => Number(r.department_id) === Number(form.customer_department_id)))
const example = computed(() => `${ctx.value?.settings?.prefix ?? 'S'}${form.shift_date.slice(2).replaceAll('-', '')}-001`)

async function create() {
  busy.value = true
  const nul = (v) => (v === '' ? null : v)
  try {
    const { data } = await api.post('/ciphers/batches', {
      ...form, customer_department_id: Number(form.customer_department_id), department_route_id: nul(form.department_route_id),
      lab_shift_id: nul(form.lab_shift_id), quantity: Number(form.quantity),
    })
    openLabels({ batch: data.id })
    await load()
  } catch (e) { ui.error(errMsg(e)) } finally { busy.value = false }
}

/* ---- qidirish (skaner Enter yuboradi) ---- */
const code = ref('')
const found = ref(null)
const notFound = ref(false)
async function lookup() {
  if (!code.value.trim()) return
  found.value = null
  notFound.value = false
  try {
    found.value = (await api.get('/ciphers/lookup', { params: { code: code.value.trim() } })).data
  } catch (e) {
    if (e?.response?.status === 404) notFound.value = true
    else ui.error(errMsg(e))
  }
}
async function voidCode() {
  try {
    await api.post('/ciphers/void', { codes: [found.value.cipher.code] })
    await lookup()
    await load()
  } catch (e) { ui.error(errMsg(e)) }
}

/* ---- sozlamalar ---- */
const setOpen = ref(false)
const st = reactive({})
function openSettings() { Object.assign(st, ctx.value.settings); setOpen.value = true }
async function saveSettings() {
  busy.value = true
  try {
    ctx.value.settings = (await api.put('/ciphers/settings', st)).data
    ui.success(t('cipher.saved'))
    setOpen.value = false
  } catch (e) { ui.error(errMsg(e)) } finally { busy.value = false }
}
/* ---- [P54] shifr berish rejimi ---- */
const modeOpen = ref(false)
const md = ref(null)
async function openModes() {
  try {
    md.value = (await api.get('/ciphers/modes')).data
    md.value.map = Object.fromEntries(md.value.departments.map((d) => [d.id, d.mode ?? '']))
    modeOpen.value = true
  } catch (e) { ui.error(errMsg(e)) }
}
async function saveModes() {
  busy.value = true
  try {
    const departments = Object.fromEntries(Object.entries(md.value.map).map(([id, m]) => [id, m || null]))
    await api.put('/ciphers/modes', { mode: md.value.mode, days_ahead: Number(md.value.days_ahead), departments })
    ctx.value.settings.mode = md.value.mode
    ui.success(t('cipher.saved'))
    modeOpen.value = false
  } catch (e) { ui.error(errMsg(e)) } finally { busy.value = false }
}
async function prepareNow() {
  busy.value = true
  try {
    const { data } = await api.post('/ciphers/prepare')
    ui.success(t('cmode.prepared', { n: data.issued, v: data.voided }))
    await load()
  } catch (e) { ui.error(errMsg(e)) } finally { busy.value = false }
}
const statusText = (s) => ({ free: t('cipher.statusFree'), used: t('cipher.statusUsed'), void: t('cipher.statusVoid') }[s] ?? s)
</script>

<template>
  <div>
    <PageHeader :title="t('cipher.title')" :subtitle="t('cipher.subtitle')">
      <template #actions>
        <router-link :to="{ name: 'portal-ciphers' }" class="btn-outline" data-dept-ciphers><CalendarClock :size="16" /> {{ t('cmode.deptPage') }}</router-link>
        <button v-if="ctx?.can?.manage" class="btn-outline" data-modes @click="openModes"><Wand2 :size="16" /> {{ t('cmode.modes') }}</button>
        <button v-if="ctx?.can?.manage" class="btn-outline" data-label-settings @click="openSettings"><Settings :size="16" /> {{ t('cipher.settings') }}</button>
      </template>
    </PageHeader>

    <div v-if="ctx" class="grid gap-4 lg:grid-cols-2">
      <!-- Yangi varaq -->
      <div class="panel p-4">
        <h2 class="mb-3 flex items-center gap-2 text-[15px] font-semibold text-ink"><QrCode :size="17" class="text-assay-500" /> {{ t('cipher.newBatch') }}</h2>
        <div class="grid gap-3 sm:grid-cols-2">
          <div class="sm:col-span-2">
            <label class="field-label">{{ t('cipher.department') }} <span class="text-crit">*</span></label>
            <select v-model="form.customer_department_id" class="field-input" data-dep @change="form.department_route_id = ''">
              <option value="">—</option>
              <option v-for="d in ctx.departments" :key="d.id" :value="d.id">{{ d.name }}{{ d.code ? ` (${d.code})` : '' }}</option>
            </select>
          </div>
          <div v-if="routes.length" class="sm:col-span-2">
            <label class="field-label">{{ t('cipher.route') }}</label>
            <select v-model="form.department_route_id" class="field-input">
              <option value="">—</option>
              <option v-for="r in routes" :key="r.id" :value="r.id">{{ r.title }}</option>
            </select>
          </div>
          <div><label class="field-label">{{ t('cipher.date') }}</label><input v-model="form.shift_date" type="date" class="field-input"></div>
          <div>
            <label class="field-label">{{ t('cipher.shift') }}</label>
            <select v-model="form.lab_shift_id" class="field-input">
              <option value="">{{ t('cipher.wholeDay') }}</option>
              <option v-for="s in ctx.shifts" :key="s.id" :value="s.id">{{ s.name }}</option>
            </select>
          </div>
          <div>
            <label class="field-label">{{ t('cipher.quantity') }}</label>
            <input v-model.number="form.quantity" type="number" min="1" :max="ctx.settings.max_batch" class="field-input tnum" data-qty>
            <p class="mt-1 text-[12px] text-ink-faint">{{ example }} …</p>
          </div>
          <div><label class="field-label">{{ t('cipher.notes') }}</label><input v-model="form.notes" maxlength="191" class="field-input"></div>
        </div>
        <button class="btn-primary mt-4" :disabled="busy || !form.customer_department_id || !form.quantity" data-create-batch @click="create">
          <Printer :size="16" /> {{ t('cipher.create') }}
        </button>
      </div>

      <!-- Qidirish -->
      <div class="panel p-4">
        <h2 class="mb-3 flex items-center gap-2 text-[15px] font-semibold text-ink"><Search :size="17" class="text-assay-500" /> {{ t('cipher.lookup') }}</h2>
        <form class="flex gap-2" @submit.prevent="lookup">
          <input v-model="code" class="field-input h-11 flex-1 font-mono text-[16px]" :placeholder="t('cipher.lookupPh')" autofocus data-lookup>
          <button class="btn-primary h-11" type="submit">{{ t('cipher.find') }}</button>
        </form>
        <p v-if="notFound" class="mt-3 text-[13.5px] text-crit">{{ t('cipher.notFound') }}</p>
        <div v-if="found" class="mt-3 rounded-lg border border-line p-3 text-[13.5px]" data-found>
          <p v-if="found.cipher"><span class="font-mono font-semibold">{{ found.cipher.code }}</span> — {{ statusText(found.cipher.status) }}</p>
          <p v-if="found.sample" class="mt-1">
            <router-link :to="{ name: 'sample-detail', params: { id: found.sample.id } }" class="font-mono text-assay-600 underline">{{ found.sample.code }}</router-link>
            · {{ t('cipher.openSample') }}
          </p>
          <button v-if="found.cipher?.status === 'free'" class="btn-ghost btn-sm mt-2 hover:text-crit" @click="voidCode">{{ t('cipher.voidCode') }}</button>
        </div>
      </div>
    </div>

    <!-- Varaqlar -->
    <div class="panel mt-4 overflow-x-auto">
      <div class="px-4 py-3 border-b border-line text-[14px] font-semibold">{{ t('cipher.batches') }}</div>
      <p v-if="!batches.length" class="p-4 text-[13.5px] text-ink-faint">{{ t('cipher.noBatches') }}</p>
      <table v-else class="w-full text-[13.5px]">
        <tbody class="divide-y divide-line">
          <tr v-for="b in batches" :key="b.id" :data-batch="b.id">
            <td class="px-4 py-2 whitespace-nowrap tnum">{{ b.shift_date?.split('-').reverse().join('.') }}<span v-if="b.shift" class="text-ink-muted"> · {{ b.shift }}</span></td>
            <td class="px-4 py-2">{{ b.department }}<span v-if="b.route" class="text-ink-muted"> · {{ b.route }}</span></td>
            <td class="px-4 py-2 tnum whitespace-nowrap">{{ b.quantity }} · <span class="text-ok-dark">{{ b.used }} {{ t('cipher.used') }}</span><span v-if="b.void" class="text-ink-faint"> · {{ b.void }} {{ t('cipher.voided') }}</span></td>
            <td class="px-4 py-2 text-ink-muted whitespace-nowrap">{{ b.created_by }} · {{ t('cipher.printed', { n: b.print_count }) }}</td>
            <td class="px-4 py-2 text-right"><button class="btn-ghost btn-sm whitespace-nowrap" @click="openLabels({ batch: b.id })"><Printer :size="15" /> {{ t('cipher.reprint') }}</button></td>
          </tr>
        </tbody>
      </table>
    </div>

    <!-- [P54] Shifr berish rejimi -->
    <BaseModal v-model="modeOpen" size="lg" :title="t('cmode.modes')">
      <div v-if="md" class="space-y-4" data-modes-form>
        <div class="grid gap-3 sm:grid-cols-2">
          <div>
            <label class="field-label">{{ t('cmode.global') }}</label>
            <select v-model="md.mode" class="field-input" data-global-mode>
              <option v-for="m in MODES" :key="m" :value="m">{{ t(`cmode.${m}`) }}</option>
            </select>
            <p class="mt-1 text-[12px] text-ink-faint">{{ t('cmode.globalHint') }}</p>
          </div>
          <div>
            <label class="field-label">{{ t('cmode.daysAhead') }}</label>
            <input v-model.number="md.days_ahead" type="number" min="0" max="7" class="field-input tnum w-24">
            <p class="mt-1 text-[12px] text-ink-faint">{{ t('cmode.daysAheadHint') }}</p>
          </div>
        </div>
        <table class="w-full text-[13.5px]">
          <thead><tr class="text-left text-[12px] text-ink-faint"><th class="py-1.5 font-medium">{{ t('cmode.department') }}</th><th class="py-1.5 font-medium">{{ t('cmode.plans') }}</th><th class="py-1.5 font-medium w-64" /></tr></thead>
          <tbody class="divide-y divide-line">
            <tr v-for="d in md.departments" :key="d.id" :data-mode-dep="d.id">
              <td class="py-1.5 pr-3">{{ d.name }}<span v-if="d.code" class="text-ink-faint"> ({{ d.code }})</span></td>
              <td class="py-1.5 pr-3 text-[12.5px]" :class="d.plans.length ? 'font-mono' : 'text-ink-faint'">{{ d.plans.length ? d.plans.join(', ') : t('cmode.noPlan') }}</td>
              <td class="py-1.5">
                <select v-model="md.map[d.id]" class="field-input h-9">
                  <option value="">{{ t('cmode.inherit', { m: t(`cmode.${md.mode}Short`) }) }}</option>
                  <option v-for="m in MODES" :key="m" :value="m">{{ t(`cmode.${m}Short`) }}</option>
                </select>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      <template #footer>
        <button class="btn-outline mr-auto" :disabled="busy" data-prepare @click="prepareNow"><CalendarClock :size="16" /> {{ t('cmode.prepare') }}</button>
        <button class="btn-ghost" @click="modeOpen = false">{{ t('common.cancel') }}</button>
        <button class="btn-primary" :disabled="busy" @click="saveModes">{{ t('common.save') }}</button>
      </template>
    </BaseModal>

    <BaseModal v-model="setOpen" size="md" :title="t('cipher.settings')">
      <div class="grid gap-3 sm:grid-cols-2">
        <div class="sm:col-span-2">
          <label class="field-label">{{ t('cipher.page') }}</label>
          <select v-model="st.page" class="field-input"><option value="A4">{{ t('cipher.pageA4') }}</option><option value="label">{{ t('cipher.pageLabel') }}</option></select>
        </div>
        <template v-if="st.page === 'A4'">
          <div><label class="field-label">{{ t('cipher.cols') }}</label><input v-model.number="st.cols" type="number" min="1" max="8" class="field-input tnum"></div>
          <div><label class="field-label">{{ t('cipher.rows') }}</label><input v-model.number="st.rows" type="number" min="1" max="30" class="field-input tnum"></div>
        </template>
        <div><label class="field-label">{{ t('cipher.labelW') }}</label><input v-model.number="st.label_w" type="number" step="0.5" class="field-input tnum"></div>
        <div><label class="field-label">{{ t('cipher.labelH') }}</label><input v-model.number="st.label_h" type="number" step="0.5" class="field-input tnum"></div>
        <template v-if="st.page === 'A4'">
          <div><label class="field-label">{{ t('cipher.margin') }}</label><input v-model.number="st.margin" type="number" step="0.5" class="field-input tnum"></div>
          <div><label class="field-label">{{ t('cipher.gap') }}</label><input v-model.number="st.gap" type="number" step="0.5" class="field-input tnum"></div>
        </template>
        <div>
          <label class="field-label">{{ t('cipher.prefix') }}</label>
          <input v-model="st.prefix" maxlength="4" class="field-input font-mono uppercase">
          <p class="mt-1 text-[12px] text-ink-faint">{{ t('cipher.prefixHint', { ex: `${st.prefix || 'S'}261214-001` }) }}</p>
        </div>
        <label class="flex items-center gap-2 pt-6 text-[14px]"><input v-model="st.show_qr" type="checkbox" class="h-4 w-4 accent-assay-500"> {{ t('cipher.showQr') }}</label>
      </div>
      <template #footer>
        <button class="btn-ghost" @click="setOpen = false">{{ t('common.cancel') }}</button>
        <button class="btn-primary" :disabled="busy" @click="saveSettings">{{ t('common.save') }}</button>
      </template>
    </BaseModal>
  </div>
</template>
