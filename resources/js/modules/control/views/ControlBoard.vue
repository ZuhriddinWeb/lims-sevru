<script setup>
/**
 * [Paket 51] «Smena navbati»: reja bo'yicha shu smenada kutilayotgan namunalar soat × nuqta ko'rinishida.
 * Kelganlarini belgilab seriya bilan qabul qilinadi (haqiqiy probalar + smena ishchi varag'i), kelmaganini sabab bilan o'tkazish.
 */
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { CheckCheck, FileSpreadsheet, RefreshCw, RotateCcw, SkipForward, Tag } from 'lucide-vue-next'
import api from '@/lib/api'
import { localized } from '@/i18n'
import PageHeader from '@/components/ui/PageHeader.vue'
import BaseModal from '@/components/ui/BaseModal.vue'
import { useUiStore } from '@/stores/ui'
import '../i18n'
import { openLabels } from '@/modules/ciphers/i18n' // [P53] yorliqlar

const { t } = useI18n()
const ui = useUiStore()

const ctx = ref(null)
const planId = ref('')
const date = ref('')
const shiftId = ref('')
const board = ref(null)
const loading = ref(false)
const busy = ref(false)
const selected = ref([])
const errMsg = (e) => {
  const errs = e?.response?.data?.errors
  return (errs && Object.values(errs)[0]?.[0]) || e?.response?.data?.message || t('cboard.error')
}
const nm = (x) => (x ? localized(x, 'name') || x.code : '')

const query = () => `?date=${date.value}${shiftId.value ? `&shift_id=${shiftId.value}` : ''}`

async function load(quiet = false) {
  if (!planId.value || !date.value) { board.value = null; return }
  if (!quiet) loading.value = true
  try {
    board.value = (await api.get(`/control-board/${planId.value}${query()}`)).data
  } catch (e) { if (!quiet) ui.error(errMsg(e)) } finally { loading.value = false }
}

function toNow() {
  date.value = ctx.value?.current?.date ?? new Date().toISOString().slice(0, 10)
  shiftId.value = ctx.value?.current?.shift_id ?? ''
}

let timer = null
onMounted(async () => {
  try {
    ctx.value = (await api.get('/control-board/context')).data
    planId.value = ctx.value.plans[0]?.id ?? ''
    toNow()
  } catch (e) { ui.error(errMsg(e)) }
  timer = setInterval(() => { if (!busy.value) load(true) }, 60000)
})
onBeforeUnmount(() => clearInterval(timer))
watch([planId, date, shiftId], () => { selected.value = []; load() })

const items = computed(() => (board.value?.slots ?? []).flatMap((s) => s.items))
const itemById = (id) => items.value.find((x) => x.id === id)
const selItems = computed(() => selected.value.map(itemById).filter(Boolean))
const canReceive = computed(() => !!ctx.value?.can_receive)
const selExpected = computed(() => selItems.value.filter((x) => x.status === 'expected').map((x) => x.id))
const selRestorable = computed(() => selItems.value.filter((x) => x.status === 'skipped' || x.status === 'missed').map((x) => x.id))
const selSkippable = computed(() => selItems.value.filter((x) => x.status === 'expected' || x.status === 'missed').map((x) => x.id))

/* [P54] shifr skaneri: yorliqdagi shifr bo'yicha kutilayotgan namunani tanlash */
const hasCiphers = computed(() => items.value.some((x) => x.cipher))
const scanCode = ref('')
function scan() {
  const code = scanCode.value.trim().toUpperCase()
  scanCode.value = ''
  if (!code) return
  const it = items.value.find((x) => (x.cipher ?? '').toUpperCase() === code)
  if (!it) { ui.error(t('cmode.scanNotFound')); return }
  if (it.status === 'expected' && !selected.value.includes(it.id)) selected.value.push(it.id)
}

function toggleItem(it) {
  if (!canReceive.value) return
  const i = selected.value.indexOf(it.id)
  if (i >= 0) selected.value.splice(i, 1)
  else selected.value.push(it.id)
}
function selectSlot(s) {
  const ids = s.items.filter((x) => x.status === 'expected').map((x) => x.id)
  const all = ids.every((id) => selected.value.includes(id))
  selected.value = all ? selected.value.filter((id) => !ids.includes(id)) : [...new Set([...selected.value, ...ids])]
}

const chipClass = (it) => [
  it.status === 'received' ? 'border-ok/40 bg-ok-light text-ok-dark'
    : it.status === 'missed' ? 'border-crit/40 bg-crit-light text-crit-dark'
      : it.status === 'skipped' ? 'border-line bg-surface-sunken text-ink-faint line-through'
        : it.late ? 'border-warn/50 bg-warn-light text-warn-dark' : 'border-line bg-surface text-ink',
  selected.value.includes(it.id) ? 'ring-2 ring-assay-500 ring-offset-1' : '',
  canReceive.value ? 'cursor-pointer hover:border-assay-400' : '',
]

async function act(kind, ids, extra = {}) {
  busy.value = true
  try {
    const { data } = await api.post(`/control-board/${planId.value}/${kind}${query()}`, { ids, ...extra })
    board.value = data.board
    selected.value = []
    if (kind === 'receive') { ui.success(t('cboard.receivedOk', { n: data.received })); lastIds.value = data.sample_ids ?? [] }
    if (kind === 'skip') ui.success(t('cboard.skippedOk', { n: data.skipped }))
    return true
  } catch (e) { ui.error(errMsg(e)); return false } finally { busy.value = false }
}

const lastIds = ref([]) // [P53] oxirgi qabul qilingan seriya — yorliq chop etish uchun
const selReceivedSamples = computed(() => selItems.value.filter((x) => x.status === 'received' && x.sample_id).map((x) => x.sample_id))
const skipOpen = ref(false)
const reason = ref('')
async function doSkip() {
  if (await act('skip', selSkippable.value, { reason: reason.value })) { skipOpen.value = false; reason.value = '' }
}

const COUNT_KEYS = ['expected', 'late', 'received', 'missed', 'skipped']
const countClass = { expected: 'text-ink', late: 'text-warn-dark', received: 'text-ok-dark', missed: 'text-crit-dark', skipped: 'text-ink-faint' }
</script>

<template>
  <div>
    <PageHeader :title="t('cboard.title')" :subtitle="t('cboard.subtitle')" />

    <p v-if="ctx && !ctx.plans.length" class="panel p-5 text-[13.5px] text-ink-faint">{{ t('cboard.noPlans') }}</p>

    <template v-else-if="ctx">
      <div class="panel p-3 mb-4 flex flex-wrap items-end gap-3">
        <div>
          <label class="field-label">{{ t('cboard.plan') }}</label>
          <select v-model="planId" class="field-input w-auto min-w-[240px]" data-plan>
            <option v-for="p in ctx.plans" :key="p.id" :value="p.id">{{ p.code }} — {{ nm(p) }}</option>
          </select>
        </div>
        <div><label class="field-label">{{ t('cboard.date') }}</label><input v-model="date" type="date" class="field-input w-auto"></div>
        <div>
          <label class="field-label">{{ t('cboard.shift') }}</label>
          <select v-model="shiftId" class="field-input w-auto min-w-[180px]">
            <option value="">{{ t('cboard.wholeDay') }}</option>
            <option v-for="s in ctx.shifts" :key="s.id" :value="s.id">{{ s.name }} ({{ s.start_time.slice(0, 5) }}–{{ s.end_time.slice(0, 5) }})</option>
          </select>
        </div>
        <form v-if="canReceive && hasCiphers" class="flex items-end gap-2" @submit.prevent="scan" data-scan>
          <div>
            <label class="field-label">{{ t('cmode.scan') }}</label>
            <input v-model="scanCode" class="field-input w-44 font-mono" autocomplete="off">
          </div>
        </form>
        <button class="btn-outline" @click="toNow">{{ t('cboard.now') }}</button>
        <button class="btn-ghost btn-icon" :title="t('cboard.now')" @click="load()"><RefreshCw :size="16" /></button>
        <div v-if="board" class="ml-auto flex flex-wrap gap-4 text-[13px]">
          <span v-for="k in COUNT_KEYS" :key="k" :class="countClass[k]"><b class="tnum">{{ board.counts[k] ?? 0 }}</b> {{ t(`cboard.${k}`) }}</span>
        </div>
      </div>

      <div v-if="loading" class="h-60 rounded-panel bg-surface-sunken animate-pulse" />
      <template v-else-if="board">
        <!-- [P53] oxirgi seriya yorliqlari -->
        <div v-if="lastIds.length" class="panel mb-4 flex flex-wrap items-center gap-2 px-4 py-2.5 text-[13.5px]" data-last-series>
          <button class="btn-primary btn-sm" @click="openLabels({ samples: lastIds.join(',') })"><Tag :size="15" /> {{ t('cipher.lastSeries', { n: lastIds.length }) }}</button>
          <button class="btn-ghost btn-sm" @click="lastIds = []">{{ t('cboard.clear') }}</button>
        </div>
        <!-- Smena varaqlari -->
        <div class="panel mb-4 flex flex-wrap items-center gap-2 px-4 py-2.5 text-[13.5px]" data-sheets>
          <FileSpreadsheet :size="16" class="text-assay-500" />
          <span class="text-ink-muted">{{ t('cboard.sheets') }}:</span>
          <router-link v-for="w in board.sheets" :key="w.id" :to="{ name: 'worksheet-detail', params: { id: w.id } }"
            class="rounded-md border border-line px-2 py-0.5 font-mono text-[12.5px] text-ink hover:border-assay-400">{{ w.number }}</router-link>
          <span v-if="!board.sheets.length" class="text-ink-faint">{{ t('cboard.noSheets') }}</span>
        </div>

        <p v-if="!board.slots.length" class="panel p-5 text-[13.5px] text-ink-faint">{{ t('cboard.empty') }}</p>
        <div v-else class="panel divide-y divide-line" data-board>
          <div v-for="s in board.slots" :key="s.due_at" class="flex flex-wrap items-start gap-3 px-4 py-2.5" :data-slot="s.time">
            <button class="w-16 shrink-0 pt-1 text-left font-mono text-[15px] font-semibold text-ink tnum"
              :class="{ 'hover:text-assay-600': canReceive }" :title="t('cboard.selectSlot')" @click="canReceive && selectSlot(s)">{{ s.time }}</button>
            <div class="flex flex-1 flex-wrap gap-1.5">
              <div v-for="it in s.items" :key="it.id" class="rounded-lg border px-2 py-1 text-[12.5px] leading-tight" :class="chipClass(it)"
                :title="[it.point_name, it.elements.join(', '), it.skip_reason].filter(Boolean).join(' · ')" :data-item="it.id" @click="toggleItem(it)">
                <div class="font-mono font-semibold">{{ it.point }}</div>
                <div v-if="it.cipher && !it.sample_id" class="font-mono text-[11px] opacity-80">{{ it.cipher }}</div>
                <div class="text-[11px] opacity-80">{{ it.elements.join(' · ') }}</div>
                <router-link v-if="it.sample_id" :to="{ name: 'sample-detail', params: { id: it.sample_id } }" class="block font-mono text-[11px] underline" @click.stop>
                  {{ it.sample_code }} <span v-if="it.received_at">· {{ it.received_at }}</span>
                </router-link>
                <div v-else-if="it.skip_reason" class="text-[11px] no-underline">{{ it.skip_reason }}</div>
              </div>
            </div>
          </div>
        </div>
        <p v-if="canReceive" class="mt-2 text-[12px] text-ink-faint">{{ t('cboard.legend') }}</p>
      </template>

      <!-- Tanlov paneli -->
      <div v-if="selected.length" class="sticky bottom-3 z-20 mt-4 flex flex-wrap items-center gap-2 rounded-panel border border-line bg-surface-raised px-4 py-3 shadow-lg" data-actions>
        <span class="flex-1 text-[13.5px] text-ink">{{ t('cboard.selected', { n: selected.length }) }}</span>
        <button class="btn-ghost btn-sm" @click="selected = []">{{ t('cboard.clear') }}</button>
        <button v-if="selReceivedSamples.length" class="btn-outline btn-sm" @click="openLabels({ samples: selReceivedSamples.join(',') })"><Tag :size="14" /> {{ t('cipher.labels') }} ({{ selReceivedSamples.length }})</button>
        <button v-if="selRestorable.length" class="btn-outline btn-sm" :disabled="busy" @click="act('restore', selRestorable)"><RotateCcw :size="14" /> {{ t('cboard.restore') }}</button>
        <button v-if="selSkippable.length" class="btn-outline btn-sm" :disabled="busy" data-skip @click="skipOpen = true"><SkipForward :size="14" /> {{ t('cboard.skip') }}</button>
        <button class="btn-primary btn-sm" :disabled="busy || !selExpected.length" data-receive @click="act('receive', selExpected)">
          <CheckCheck :size="15" /> {{ t('cboard.receive', { n: selExpected.length }) }}
        </button>
      </div>
    </template>

    <BaseModal v-model="skipOpen" size="sm" :title="t('cboard.skip')">
      <label class="field-label">{{ t('cboard.reason') }} <span class="text-crit">*</span></label>
      <input v-model="reason" class="field-input" maxlength="191" :placeholder="t('cboard.reasonPh')" data-reason>
      <template #footer>
        <button class="btn-ghost" @click="skipOpen = false">{{ t('common.cancel') }}</button>
        <button class="btn-primary" :disabled="busy || reason.trim().length < 3" @click="doSkip">{{ t('cboard.skip') }} ({{ selSkippable.length }})</button>
      </template>
    </BaseModal>
  </div>
</template>
