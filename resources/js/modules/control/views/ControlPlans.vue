<script setup>
/**
 * [Paket 51] «Nazorat rejalari»: reja = nuqtalar + qoidalar (soatlar × kunlar × nuqtalar × elementlar).
 * Hammasi sozlama: zavod o'z rejasini shu yerda yoki JSON fayl bilan kiritadi (FNG — namuna).
 */
import { computed, onMounted, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { CalendarRange, Copy, Pencil, Plus, Trash2, X } from 'lucide-vue-next'
import api from '@/lib/api'
import { localized } from '@/i18n'
import PageHeader from '@/components/ui/PageHeader.vue'
import BaseModal from '@/components/ui/BaseModal.vue'
import { useUiStore } from '@/stores/ui'
import { WEEKDAYS } from '../i18n'
import '@/modules/ciphers/i18n' // [P53]

const { t, locale } = useI18n()
const ui = useUiStore()

const plans = ref([])
const opts = ref(null)
const loading = ref(true)
const busy = ref(false)
const errMsg = (e) => {
  const errs = e?.response?.data?.errors
  return (errs && Object.values(errs)[0]?.[0]) || e?.response?.data?.message || t('cplan.error')
}
const nm = (x) => (x ? localized(x, 'name') || x.code || x.name : '')
const days = computed(() => WEEKDAYS[locale.value] ?? WEEKDAYS.uz)

async function load() {
  loading.value = true
  try {
    const [a, b] = await Promise.all([api.get('/control-plans'), opts.value ? null : api.get('/control-plans/options')])
    plans.value = a.data
    if (b) opts.value = b.data
  } catch (e) { ui.error(errMsg(e)) } finally { loading.value = false }
}
onMounted(load)

/* ---------------- Forma ---------------- */
const open = ref(false)
const editingId = ref(null)
const form = reactive({})
const pointsText = ref('')

const blankRule = () => ({ title: '', timesText: '', weekdays: [], point_codes: [], element_ids: [], note: '', is_active: true, q: '' })

function fill(p, copy = false) {
  Object.assign(form, {
    code: copy ? `${p.code}-2` : (p?.code ?? ''),
    name_uz: p?.name_uz ?? '', name_ru: p?.name_ru ?? '', name_en: p?.name_en ?? '',
    laboratory_id: p?.laboratory_id ?? '', laboratory_group_id: p?.laboratory_group_id ?? '',
    customer_department_id: p?.customer_department_id ?? '', sample_type_id: p?.sample_type_id ?? '',
    sample_state_id: p?.sample_state_id ?? '', state_of_matter: p?.state_of_matter ?? 'liquid',
    worksheet_template_id: p?.worksheet_template_id ?? '', late_minutes: p?.late_minutes ?? 30,
    notes: p?.notes ?? '', is_active: p?.is_active ?? true, sort_order: p?.sort_order ?? 0, is_confidential: !!p?.is_confidential,
    rules: (p?.rules_view ?? []).map((r) => ({
      ...blankRule(), title: r.title, timesText: (r.times ?? []).join(', '), weekdays: r.weekdays ?? [],
      point_codes: r.point_codes ?? [], element_ids: r.element_ids ?? [], note: r.note ?? '', is_active: r.is_active,
    })),
  })
  pointsText.value = (p?.points ?? []).filter((x) => x.is_active).map((x) => (x.name ? `${x.code} | ${x.name}` : x.code)).join('\n')
}

async function openPlan(p = null, copy = false) {
  editingId.value = null
  if (p) {
    try {
      const full = (await api.get(`/control-plans/${p.id}`)).data
      fill(full, copy)
      if (!copy) editingId.value = p.id
    } catch (e) { ui.error(errMsg(e)); return }
  } else {
    fill(null)
    form.rules = [blankRule()]
  }
  open.value = true
}

const pointList = computed(() => {
  const seen = new Set()
  return pointsText.value.split('\n').map((l) => l.trim()).filter(Boolean).map((l) => {
    const [code, ...rest] = l.split('|')
    return { code: code.trim(), name: rest.join('|').trim() || null }
  }).filter((p) => p.code && !seen.has(p.code) && seen.add(p.code))
})
const groups = computed(() => (opts.value?.groups ?? []).filter((g) => !form.laboratory_id || Number(g.laboratory_id) === Number(form.laboratory_id)))

const parseTimes = (s) => (s || '').split(/[\s,;]+/).map((x) => x.trim()).filter(Boolean).map((x) => {
  const m = x.match(/^(\d{1,2})(?::?(\d{2}))?$/)
  return m && Number(m[1]) < 24 && Number(m[2] ?? 0) < 60 ? `${String(Number(m[1])).padStart(2, '0')}:${m[2] ?? '00'}` : null
})
const badTimes = (r) => parseTimes(r.timesText).some((x) => x === null)
function everyN(r, h) {
  const start = Number(parseTimes(r.timesText).find(Boolean)?.slice(0, 2) ?? 8)
  r.timesText = Array.from({ length: 24 / h }, (_, i) => `${String((start + i * h) % 24).padStart(2, '0')}:00`).join(', ')
}
const toggle = (arr, v) => { const i = arr.indexOf(v); if (i >= 0) arr.splice(i, 1); else arr.push(v) }
const elementOf = (id) => (opts.value?.elements ?? []).find((e) => Number(e.id) === Number(id))
const elementLabel = (e) => (e ? `${e.symbol} — ${localized(e, 'name')}` : '')
const elementMatches = (r) => {
  const q = r.q.trim().toLowerCase()
  if (!q) return []
  return (opts.value?.elements ?? []).filter((e) => !r.element_ids.map(Number).includes(Number(e.id))
    && [e.symbol, e.name_uz, e.name_ru, e.name_en].some((s) => (s || '').toLowerCase().includes(q))).slice(0, 8)
}

const canSave = computed(() => form.code && form.name_uz && form.rules?.length
  && form.rules.every((r) => r.title && parseTimes(r.timesText).length && !badTimes(r) && r.element_ids.length))

async function save() {
  busy.value = true
  const nul = (v) => (v === '' ? null : v)
  const codes = pointList.value.map((p) => p.code)
  const payload = {
    ...Object.fromEntries(Object.entries(form).filter(([k]) => k !== 'rules').map(([k, v]) => [k, nul(v)])),
    points: pointList.value,
    rules: form.rules.map((r) => ({
      title: r.title, times: parseTimes(r.timesText), weekdays: r.weekdays.length && r.weekdays.length < 7 ? r.weekdays : null,
      point_codes: r.point_codes.filter((c) => codes.includes(c)), element_ids: r.element_ids, note: r.note || null, is_active: r.is_active,
    })),
  }
  try {
    if (editingId.value) await api.put(`/control-plans/${editingId.value}`, payload)
    else await api.post('/control-plans', payload)
    ui.success(t('cplan.saved'))
    open.value = false
    await load()
  } catch (e) { ui.error(errMsg(e)) } finally { busy.value = false }
}

async function remove(p) {
  if (!window.confirm(t('cplan.confirmDelete', { code: p.code }))) return
  try { await api.delete(`/control-plans/${p.id}`); ui.success(t('cplan.deleted')); await load() } catch (e) { ui.error(errMsg(e)) }
}
</script>

<template>
  <div>
    <PageHeader :title="t('cplan.title')" :subtitle="t('cplan.subtitle')">
      <template #actions>
        <button class="btn-primary" data-add-plan @click="openPlan()"><Plus :size="16" /> {{ t('cplan.add') }}</button>
      </template>
    </PageHeader>

    <div v-if="loading" class="h-40 rounded-panel bg-surface-sunken animate-pulse" />
    <p v-else-if="!plans.length" class="panel p-5 text-[13.5px] text-ink-faint">{{ t('cplan.empty') }}</p>
    <div v-else class="panel overflow-x-auto">
      <table class="w-full text-[13.5px]">
        <thead class="bg-surface-sunken/60 text-left text-[12px] uppercase tracking-wide text-ink-muted">
          <tr>
            <th class="px-4 py-2 font-medium">{{ t('cplan.code') }}</th>
            <th class="px-4 py-2 font-medium">{{ t('cplan.name') }}</th>
            <th class="px-4 py-2 font-medium">{{ t('cplan.group') }}</th>
            <th class="px-4 py-2 font-medium">{{ t('cplan.department') }}</th>
            <th class="px-4 py-2 font-medium">{{ t('cplan.points') }}</th>
            <th class="px-4 py-2" />
          </tr>
        </thead>
        <tbody class="divide-y divide-line">
          <tr v-for="p in plans" :key="p.id" :class="{ 'opacity-50': !p.is_active }" :data-plan-row="p.id">
            <td class="px-4 py-2 font-mono text-ink">{{ p.code }}</td>
            <td class="px-4 py-2 text-ink"><CalendarRange :size="14" class="inline text-assay-500" /> {{ nm(p) }}</td>
            <td class="px-4 py-2 text-ink-muted">{{ nm(p.group) || '—' }}</td>
            <td class="px-4 py-2 text-ink-muted">{{ p.department?.name || '—' }}</td>
            <td class="px-4 py-2 text-ink-muted whitespace-nowrap">{{ t('cplan.nPoints', { n: p.points_count }) }} · {{ t('cplan.nRules', { n: p.rules_count }) }}</td>
            <td class="px-4 py-2 text-right whitespace-nowrap">
              <button class="btn-ghost btn-sm btn-icon" :title="t('cplan.edit')" @click="openPlan(p)"><Pencil :size="15" /></button>
              <button class="btn-ghost btn-sm btn-icon" :title="t('cplan.copy')" @click="openPlan(p, true)"><Copy :size="15" /></button>
              <button class="btn-ghost btn-sm btn-icon hover:text-crit" :title="t('common.delete')" @click="remove(p)"><Trash2 :size="15" /></button>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <BaseModal v-model="open" size="xl" :title="editingId ? t('cplan.edit') : t('cplan.add')">
      <div class="grid gap-4 sm:grid-cols-4">
        <div><label class="field-label">{{ t('cplan.code') }} <span class="text-crit">*</span></label><input v-model="form.code" class="field-input font-mono" maxlength="50" data-plan-code></div>
        <div class="sm:col-span-3"><label class="field-label">{{ t('cplan.name') }} <span class="text-crit">*</span></label><input v-model="form.name_uz" class="field-input" maxlength="191" data-plan-name></div>
        <div class="sm:col-span-2"><label class="field-label">{{ t('cplan.nameRu') }}</label><input v-model="form.name_ru" class="field-input" maxlength="191"></div>
        <div class="sm:col-span-2"><label class="field-label">{{ t('cplan.nameEn') }}</label><input v-model="form.name_en" class="field-input" maxlength="191"></div>
        <div>
          <label class="field-label">{{ t('cplan.lab') }}</label>
          <select v-model="form.laboratory_id" class="field-input"><option value="">—</option><option v-for="l in opts?.laboratories ?? []" :key="l.id" :value="l.id">{{ nm(l) }}</option></select>
        </div>
        <div>
          <label class="field-label">{{ t('cplan.group') }}</label>
          <select v-model="form.laboratory_group_id" class="field-input"><option value="">—</option><option v-for="g in groups" :key="g.id" :value="g.id">{{ nm(g) }}</option></select>
        </div>
        <div class="sm:col-span-2">
          <label class="field-label">{{ t('cplan.department') }}</label>
          <select v-model="form.customer_department_id" class="field-input"><option value="">—</option><option v-for="d in opts?.departments ?? []" :key="d.id" :value="d.id">{{ d.name }}</option></select>
        </div>
        <div v-if="opts?.sample_types?.length">
          <label class="field-label">{{ t('cplan.sampleType') }}</label>
          <select v-model="form.sample_type_id" class="field-input"><option value="">—</option><option v-for="ty in opts.sample_types" :key="ty.id" :value="ty.id">{{ nm(ty) }}</option></select>
        </div>
        <div v-if="opts?.sample_states?.length">
          <label class="field-label">{{ t('cplan.sampleState') }}</label>
          <select v-model="form.sample_state_id" class="field-input"><option value="">—</option><option v-for="s in opts.sample_states" :key="s.id" :value="s.id">{{ nm(s) }}</option></select>
        </div>
        <div>
          <label class="field-label">{{ t('cplan.matter') }}</label>
          <select v-model="form.state_of_matter" class="field-input"><option value="liquid">{{ t('cplan.liquid') }}</option><option value="solid">{{ t('cplan.solid') }}</option></select>
        </div>
        <div><label class="field-label">{{ t('cplan.late') }}</label><input v-model.number="form.late_minutes" type="number" min="0" max="720" class="field-input"></div>
        <div class="sm:col-span-3">
          <label class="field-label">{{ t('cplan.template') }}</label>
          <select v-model="form.worksheet_template_id" class="field-input"><option value="">{{ t('cplan.noTemplate') }}</option><option v-for="w in opts?.templates ?? []" :key="w.id" :value="w.id">{{ w.code }} — {{ w.name_uz }}</option></select>
          <p class="mt-1 text-[12px] text-ink-faint">{{ t('cplan.templateHint') }}</p>
        </div>
<div class="mt-6 space-y-1">
          <label class="flex items-center gap-2 text-[14px]"><input v-model="form.is_active" type="checkbox" class="h-4 w-4 accent-assay-500"> {{ t('cplan.active') }}</label>
          <label class="flex items-center gap-2 text-[14px]" :title="t('cipher.confidentialPlanHint')"><input v-model="form.is_confidential" type="checkbox" class="h-4 w-4 accent-assay-500" data-plan-confidential> {{ t('cipher.confidentialPlan') }}</label>
        </div>

        <div class="sm:col-span-1">
          <label class="field-label">{{ t('cplan.points') }} ({{ pointList.length }})</label>
          <textarea v-model="pointsText" rows="12" class="field-input font-mono text-[13px]" data-plan-points />
          <p class="mt-1 text-[12px] text-ink-faint">{{ t('cplan.pointsHint') }}</p>
        </div>

        <div class="sm:col-span-3">
          <div class="flex items-center gap-2">
            <label class="field-label flex-1">{{ t('cplan.rules') }}</label>
            <button class="btn-outline btn-sm" data-add-rule @click="form.rules.push(blankRule())"><Plus :size="14" /> {{ t('cplan.addRule') }}</button>
          </div>
          <p class="mb-2 text-[12px] text-ink-faint">{{ t('cplan.rulesHint') }}</p>
          <div class="space-y-3">
            <div v-for="(r, i) in form.rules" :key="i" class="rounded-lg border border-line p-3" :class="{ 'opacity-60': !r.is_active }" :data-rule="i">
              <div class="flex flex-wrap items-center gap-2">
                <input v-model="r.title" class="field-input flex-1 min-w-[200px]" :placeholder="t('cplan.ruleTitle')" maxlength="191">
                <label class="flex items-center gap-1.5 text-[13px]"><input v-model="r.is_active" type="checkbox" class="h-4 w-4 accent-assay-500"> {{ t('cplan.active') }}</label>
                <button class="btn-ghost btn-sm btn-icon hover:text-crit" :title="t('common.delete')" @click="form.rules.splice(i, 1)"><Trash2 :size="15" /></button>
              </div>

              <div class="mt-2 flex flex-wrap items-center gap-2">
                <span class="w-20 text-[12px] text-ink-muted">{{ t('cplan.times') }}</span>
                <input v-model="r.timesText" class="field-input flex-1 min-w-[220px] font-mono text-[13px]" :class="{ '!border-crit': badTimes(r) }" :placeholder="t('cplan.timesPh')">
                <button v-for="h in [1, 2, 4, 6, 8, 12]" :key="h" class="btn-ghost btn-sm text-[12px]" @click="everyN(r, h)">{{ t('cplan.every', { h }) }}</button>
              </div>

              <div class="mt-2 flex flex-wrap items-center gap-1.5">
                <span class="w-20 text-[12px] text-ink-muted">{{ t('cplan.weekdays') }}</span>
                <button v-for="(d, k) in days" :key="k" class="rounded-md border px-2 py-0.5 text-[12.5px]"
                  :class="r.weekdays.includes(k + 1) ? 'border-assay-500 bg-assay-50 text-assay-700' : 'border-line text-ink-muted'"
                  @click="toggle(r.weekdays, k + 1)">{{ d }}</button>
                <span v-if="!r.weekdays.length" class="text-[12px] text-ink-faint">{{ t('cplan.everyDay') }}</span>
              </div>

              <div class="mt-2 flex flex-wrap items-center gap-1.5">
                <span class="w-20 text-[12px] text-ink-muted">{{ t('cplan.rulePoints') }}</span>
                <button v-for="p in pointList" :key="p.code" class="rounded-md border px-2 py-0.5 font-mono text-[12px]"
                  :class="r.point_codes.includes(p.code) ? 'border-assay-500 bg-assay-50 text-assay-700' : 'border-line text-ink-muted'"
                  @click="toggle(r.point_codes, p.code)">{{ p.code }}</button>
                <span v-if="!r.point_codes.length" class="text-[12px] text-ink-faint">{{ t('cplan.allPoints') }}</span>
              </div>

              <div class="mt-2 flex flex-wrap items-start gap-1.5">
                <span class="w-20 pt-1 text-[12px] text-ink-muted">{{ t('cplan.elements') }}</span>
                <span v-for="id in r.element_ids" :key="id" class="inline-flex items-center gap-1 rounded-md bg-assay-50 px-2 py-0.5 text-[12.5px] text-assay-700">
                  {{ elementOf(id)?.symbol ?? id }}
                  <button class="hover:text-crit" @click="toggle(r.element_ids, id)"><X :size="12" /></button>
                </span>
                <div class="relative">
                  <input v-model="r.q" class="field-input h-7 w-48 py-0 text-[12.5px]" :placeholder="t('cplan.elementSearch')">
                  <div v-if="elementMatches(r).length" class="absolute z-10 mt-1 w-72 rounded-lg border border-line bg-surface shadow-lg">
                    <button v-for="e in elementMatches(r)" :key="e.id" class="block w-full px-3 py-1.5 text-left text-[13px] hover:bg-surface-sunken"
                      @click="r.element_ids.push(Number(e.id)); r.q = ''">{{ elementLabel(e) }}</button>
                  </div>
                </div>
              </div>

              <input v-model="r.note" class="field-input mt-2 text-[13px]" :placeholder="t('cplan.note')" maxlength="191">
            </div>
          </div>
        </div>

        <div class="sm:col-span-4"><label class="field-label">{{ t('cplan.notes') }}</label><textarea v-model="form.notes" rows="2" class="field-input" /></div>
      </div>
      <template #footer>
        <button class="btn-ghost" @click="open = false">{{ t('common.cancel') }}</button>
        <button class="btn-primary" :disabled="busy || !canSave" data-save-plan @click="save">{{ t('common.save') }}</button>
      </template>
    </BaseModal>
  </div>
</template>
