<script setup>
/**
 * [Paket 50] «Yo'nalishlar va agentlar»: bo'lim yo'nalishlari (kiosk tugmalari), agent cheklovlari va o'rinbosarlar.
 * Laboratoriya — barcha bo'limlar (spravochnik nuqtalari ko'rinmaydi); buyurtmachi mas'uli — o'z bo'limlari.
 */
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { Copy, KeyRound, MapPin, Pencil, Plus, Route, Trash2, UserCheck } from 'lucide-vue-next'
import api from '@/lib/api'
import { localized } from '@/i18n'
import PageHeader from '@/components/ui/PageHeader.vue'
import BaseModal from '@/components/ui/BaseModal.vue'
import { useUiStore } from '@/stores/ui'
import '../i18n'

const { t } = useI18n()
const ui = useUiStore()

const ctx = ref(null)
const deptId = ref('')
const data = ref(null)
const loading = ref(false)
const busy = ref(false)
const errMsg = (e) => {
  const errs = e?.response?.data?.errors
  return (errs && Object.values(errs)[0]?.[0]) || e?.response?.data?.message || t('agents.error')
}

onMounted(async () => {
  try {
    ctx.value = (await api.get('/portal/agent-routes/context')).data
    if (ctx.value.departments.length === 1) deptId.value = ctx.value.departments[0].id
  } catch (e) { ui.error(errMsg(e)) }
})

async function load() {
  if (!deptId.value) { data.value = null; return }
  loading.value = true
  try {
    data.value = (await api.get(`/portal/agent-routes/departments/${deptId.value}`)).data
  } catch (e) { ui.error(errMsg(e)) } finally { loading.value = false }
}
watch(deptId, load)

const byId = (list, id) => (list ?? []).find((x) => Number(x.id) === Number(id))
const nm = (x) => (x ? localized(x, 'name') || x.code : '')
const pointLine = (p) => (p ? [nm(p), [p.building, p.room].filter(Boolean).join(', ')].filter(Boolean).join(' — ') : '—')
const kioskUrl = computed(() => `${window.location.origin}/kiosk`)

/* ---------------- Yo'nalish formasi ---------------- */
const routeOpen = ref(false)
const editing = ref(null)
const form = reactive({})
function openRoute(r = null) {
  editing.value = r
  Object.assign(form, {
    title: r?.title ?? '', container_no: r?.container_no ?? '', default_code: r?.default_code ?? '',
    svodka_point_id: r?.svodka_point_id ?? '', test_profile_id: r?.test_profile_id ?? '',
    sample_type_id: r?.sample_type_id ?? '', sample_state_id: r?.sample_state_id ?? '',
    laboratory_group_id: r?.laboratory_group_id ?? '', receive_point_id: r?.receive_point_id ?? '',
    sort_order: r?.sort_order ?? 0, is_active: r?.is_active ?? true,
  })
  routeOpen.value = true
}
const typeStates = computed(() => {
  const ty = byId(ctx.value?.sample_types, form.sample_type_id)
  return (ctx.value?.sample_states ?? []).filter((s) => (ty?.state_ids ?? []).map(Number).includes(Number(s.id)))
})
// profil tanlansa — uning turi/holati (tur hali bo'sh bo'lsa)
watch(() => form.test_profile_id, (id) => {
  const p = byId(ctx.value?.profiles, id)
  if (p?.sample_type_id && !form.sample_type_id) {
    form.sample_type_id = p.sample_type_id
    form.sample_state_id = p.sample_state_id ?? ''
  }
})
watch(() => form.sample_type_id, () => {
  const ids = typeStates.value.map((s) => Number(s.id))
  if (ids.length === 1) form.sample_state_id = ids[0]
  else if (!ids.includes(Number(form.sample_state_id))) form.sample_state_id = ''
})

async function saveRoute() {
  busy.value = true
  const payload = Object.fromEntries(Object.entries(form).map(([k, v]) => [k, v === '' ? null : v]))
  try {
    if (editing.value) await api.put(`/portal/agent-routes/routes/${editing.value.id}`, payload)
    else await api.post('/portal/agent-routes/routes', { ...payload, customer_department_id: deptId.value })
    ui.success(t('agents.saved'))
    routeOpen.value = false
    await load()
  } catch (e) { ui.error(errMsg(e)) } finally { busy.value = false }
}
async function removeRoute(r) {
  if (!window.confirm(`${r.title} — ${t('common.delete')}?`)) return
  try { await api.delete(`/portal/agent-routes/routes/${r.id}`); ui.success(t('agents.deleted')); await load() } catch (e) { ui.error(errMsg(e)) }
}

/* ---------------- Nusxalash ---------------- */
const copyOpen = ref(false)
const copyTo = ref('')
async function copyRoutes() {
  busy.value = true
  try {
    const { data: r } = await api.post('/portal/agent-routes/copy-routes', { from_department_id: deptId.value, to_department_id: copyTo.value })
    ui.success(t('agents.copied', { n: r.copied }))
    copyOpen.value = false
  } catch (e) { ui.error(errMsg(e)) } finally { busy.value = false }
}

/* ---------------- Agent cheklovi ---------------- */
const limitAgent = ref(null)
const limitIds = ref([])
const copyFrom = ref('')
function openLimits(a) { limitAgent.value = a; limitIds.value = [...a.limits]; copyFrom.value = '' }
function toggleLimit(id) {
  limitIds.value = limitIds.value.includes(id) ? limitIds.value.filter((x) => x !== id) : [...limitIds.value, id]
}
async function saveLimits() {
  busy.value = true
  try {
    if (copyFrom.value) {
      await api.post(`/portal/agent-routes/agents/${limitAgent.value.id}/copy-limits`, { department_id: deptId.value, from_user_id: copyFrom.value })
    } else {
      await api.put(`/portal/agent-routes/agents/${limitAgent.value.id}/limits`, { department_id: deptId.value, route_ids: limitIds.value })
    }
    ui.success(t('agents.saved'))
    limitAgent.value = null
    await load()
  } catch (e) { ui.error(errMsg(e)) } finally { busy.value = false }
}
watch(copyFrom, (id) => { if (id) limitIds.value = [...(byId(data.value?.agents, id)?.limits ?? [])] })

/* ---------------- O'rinbosarlar ---------------- */
const today = new Date().toISOString().slice(0, 10)
const sub = reactive({ absent_user_id: '', substitute_user_id: '', date_from: today, date_to: today, note: '' })
async function addSub() {
  busy.value = true
  try {
    await api.post('/portal/agent-routes/substitutes', { ...sub, note: sub.note || null })
    ui.success(t('agents.saved'))
    Object.assign(sub, { absent_user_id: '', substitute_user_id: '', note: '' })
    await load()
  } catch (e) { ui.error(errMsg(e)) } finally { busy.value = false }
}
async function removeSub(s) {
  try { await api.delete(`/portal/agent-routes/substitutes/${s.id}`); ui.success(t('agents.deleted')); await load() } catch (e) { ui.error(errMsg(e)) }
}
</script>

<template>
  <div>
    <PageHeader :title="t('agents.title')" :subtitle="t('agents.subtitle')" />

    <div class="panel p-3 mb-4 flex flex-wrap items-center gap-3">
      <select v-model="deptId" class="field-input w-auto min-w-[260px]" data-dept>
        <option value="">{{ t('agents.chooseDept') }}</option>
        <option v-for="d in ctx?.departments ?? []" :key="d.id" :value="d.id">{{ d.name }}</option>
      </select>
      <span class="text-[12.5px] text-ink-faint">{{ t('agents.kioskLink', { url: kioskUrl }) }}</span>
    </div>

    <div v-if="loading" class="h-40 rounded-panel bg-surface-sunken animate-pulse" />

    <template v-else-if="data">
      <!-- Yo'nalishlar -->
      <section class="panel mb-4" data-routes>
        <div class="flex flex-wrap items-center gap-2 px-4 py-3 border-b border-line">
          <h2 class="flex items-center gap-2 text-[15px] font-semibold text-ink flex-1"><Route :size="17" /> {{ t('agents.routes') }}</h2>
          <button v-if="(ctx?.departments?.length ?? 0) > 1 && data.routes.length" class="btn-outline btn-sm" @click="copyTo = ''; copyOpen = true"><Copy :size="14" /> {{ t('agents.copyRoutes') }}</button>
          <button class="btn-primary btn-sm" data-add-route @click="openRoute()"><Plus :size="15" /> {{ t('agents.addRoute') }}</button>
        </div>
        <p v-if="!data.routes.length" class="p-4 text-[13.5px] text-ink-faint">{{ t('agents.noRoutes') }}</p>
        <div v-else class="overflow-x-auto">
          <table class="w-full text-[13.5px]">
            <thead class="bg-surface-sunken/60 text-left text-[12px] uppercase tracking-wide text-ink-muted">
              <tr>
                <th class="px-4 py-2 font-medium">{{ t('agents.routeTitle') }}</th>
                <th class="px-4 py-2 font-medium">{{ t('agents.profile') }}</th>
                <th class="px-4 py-2 font-medium">{{ t('agents.sampleType') }}</th>
                <th class="px-4 py-2 font-medium">{{ t('agents.point') }}</th>
                <th class="px-4 py-2" />
              </tr>
            </thead>
            <tbody class="divide-y divide-line">
              <tr v-for="r in data.routes" :key="r.id" :class="{ 'opacity-50': !r.is_active }" :data-route-row="r.id">
                <td class="px-4 py-2">
                  <div class="font-medium text-ink">{{ r.title }}</div>
                  <div class="text-[12px] text-ink-faint">
                    <span v-if="r.container_no">{{ t('agents.container') }}: {{ r.container_no }}</span>
                    <span v-if="r.default_code"> · {{ r.default_code }}</span>
                    <span v-if="r.svodka_point_id && data.svodka_points.length"> · {{ byId(data.svodka_points, r.svodka_point_id)?.name }}</span>
                  </div>
                </td>
                <td class="px-4 py-2 text-ink-muted">{{ nm(r.profile) }}</td>
                <td class="px-4 py-2 text-ink-muted">{{ [nm(r.sample_type), nm(r.sample_state)].filter(Boolean).join(' · ') || '—' }}</td>
                <td class="px-4 py-2 text-ink-muted"><MapPin :size="13" class="inline text-assay-500" /> {{ pointLine(r.effective_point) }}</td>
                <td class="px-4 py-2 text-right whitespace-nowrap">
                  <button class="btn-ghost btn-sm btn-icon" :title="t('agents.editRoute')" @click="openRoute(r)"><Pencil :size="15" /></button>
                  <button class="btn-ghost btn-sm btn-icon hover:text-crit" :title="t('common.delete')" @click="removeRoute(r)"><Trash2 :size="15" /></button>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>

      <!-- Agentlar -->
      <section class="panel mb-4" data-agents>
        <div class="px-4 py-3 border-b border-line">
          <h2 class="flex items-center gap-2 text-[15px] font-semibold text-ink"><UserCheck :size="17" /> {{ t('agents.agents') }}</h2>
          <p class="mt-1 text-[12.5px] text-ink-faint">{{ t('agents.agentsHint') }}</p>
        </div>
        <p v-if="!data.agents.length" class="p-4 text-[13.5px] text-ink-faint">{{ t('agents.noAgents') }}</p>
        <ul v-else class="divide-y divide-line">
          <li v-for="a in data.agents" :key="a.id" class="flex flex-wrap items-center gap-3 px-4 py-2.5 text-[13.5px]" :data-agent="a.id">
            <span class="font-medium text-ink">{{ a.name }}</span>
            <span class="font-mono text-ink-faint">{{ a.employee_number || '—' }}</span>
            <span v-if="!a.has_pin" class="inline-flex items-center gap-1 rounded bg-warn-light/70 px-1.5 text-[12px] text-warn-dark"><KeyRound :size="12" /> {{ t('agents.noPin') }}</span>
            <span class="flex-1 text-ink-muted">{{ a.limits.length ? t('agents.nRoutes', { n: a.limits.length }) : t('agents.allRoutes') }}</span>
            <button class="btn-outline btn-sm" :disabled="!data.routes.length" @click="openLimits(a)">{{ t('agents.limits') }}</button>
          </li>
        </ul>
      </section>

      <!-- O'rinbosarlar -->
      <section class="panel" data-substitutes>
        <div class="px-4 py-3 border-b border-line">
          <h2 class="text-[15px] font-semibold text-ink">{{ t('agents.substitutes') }}</h2>
        </div>
        <ul v-if="data.substitutes.length" class="divide-y divide-line">
          <li v-for="s in data.substitutes" :key="s.id" class="flex flex-wrap items-center gap-3 px-4 py-2.5 text-[13.5px]">
            <span class="text-ink"><b>{{ s.substitute_name }}</b> → {{ s.absent_name }}</span>
            <span class="tnum text-ink-muted">{{ s.date_from }} — {{ s.date_to }}</span>
            <span class="flex-1 text-ink-faint">{{ s.note }}</span>
            <button class="btn-ghost btn-sm btn-icon hover:text-crit" :title="t('common.delete')" @click="removeSub(s)"><Trash2 :size="15" /></button>
          </li>
        </ul>
        <p v-else class="px-4 pt-3 text-[13.5px] text-ink-faint">{{ t('agents.noSubstitutes') }}</p>
        <div v-if="data.agents.length" class="grid gap-3 p-4 sm:grid-cols-2 lg:grid-cols-6 items-end">
          <div class="lg:col-span-2">
            <label class="field-label">{{ t('agents.absent') }}</label>
            <select v-model="sub.absent_user_id" class="field-input"><option value="">—</option><option v-for="a in data.agents" :key="a.id" :value="a.id">{{ a.name }}</option></select>
          </div>
          <div class="lg:col-span-2">
            <label class="field-label">{{ t('agents.substitute') }}</label>
            <select v-model="sub.substitute_user_id" class="field-input"><option value="">—</option><option v-for="c in data.candidates.filter((c) => c.id !== Number(sub.absent_user_id))" :key="c.id" :value="c.id">{{ c.name }} {{ c.employee_number ? `(${c.employee_number})` : '' }}</option></select>
          </div>
          <div><label class="field-label">{{ t('agents.from') }}</label><input v-model="sub.date_from" type="date" class="field-input"></div>
          <div><label class="field-label">{{ t('agents.till') }}</label><input v-model="sub.date_to" type="date" class="field-input"></div>
          <div class="lg:col-span-5"><input v-model="sub.note" class="field-input" :placeholder="t('agents.note')"></div>
          <button class="btn-primary whitespace-nowrap" :disabled="busy || !sub.absent_user_id || !sub.substitute_user_id" data-add-sub @click="addSub"><Plus :size="15" /> {{ t('agents.addSubstitute') }}</button>
        </div>
      </section>
    </template>

    <!-- Yo'nalish formasi -->
    <BaseModal v-model="routeOpen" size="lg" :title="editing ? t('agents.editRoute') : t('agents.addRoute')">
      <div class="grid gap-4 sm:grid-cols-2">
        <div class="sm:col-span-2">
          <label class="field-label">{{ t('agents.routeTitle') }} <span class="text-crit">*</span></label>
          <input v-model="form.title" class="field-input" maxlength="120" :placeholder="t('agents.routeTitlePh')" data-route-title>
        </div>
        <div><label class="field-label">{{ t('agents.container') }}</label><input v-model="form.container_no" class="field-input" maxlength="30"></div>
        <div><label class="field-label">{{ t('agents.defaultCode') }}</label><input v-model="form.default_code" class="field-input font-mono" maxlength="64"></div>
        <div v-if="ctx?.sees_svodka" class="sm:col-span-2">
          <label class="field-label">{{ t('agents.svodkaPoint') }}</label>
          <select v-model="form.svodka_point_id" class="field-input"><option value="">—</option><option v-for="p in data?.svodka_points ?? []" :key="p.id" :value="p.id">{{ p.name }}</option></select>
        </div>
        <div class="sm:col-span-2">
          <label class="field-label">{{ t('agents.profile') }} <span class="text-crit">*</span></label>
          <select v-model="form.test_profile_id" class="field-input" data-route-profile><option value="">—</option><option v-for="p in ctx?.profiles ?? []" :key="p.id" :value="p.id">{{ nm(p) }}</option></select>
        </div>
        <div>
          <label class="field-label">{{ t('agents.sampleType') }}</label>
          <select v-model="form.sample_type_id" class="field-input"><option value="">—</option><option v-for="ty in ctx?.sample_types ?? []" :key="ty.id" :value="ty.id">{{ nm(ty) }}</option></select>
        </div>
        <div>
          <label class="field-label">{{ t('agents.sampleState') }}</label>
          <select v-model="form.sample_state_id" class="field-input" :disabled="!typeStates.length"><option value="">—</option><option v-for="s in typeStates" :key="s.id" :value="s.id">{{ nm(s) }}</option></select>
          <p v-if="form.sample_type_id && !typeStates.length" class="mt-1 text-[12px] text-warn-dark" data-no-type-states>{{ t('agents.noTypeStates') }}</p>
        </div>
        <div>
          <label class="field-label">{{ t('agents.group') }}</label>
          <select v-model="form.laboratory_group_id" class="field-input"><option value="">{{ t('agents.groupAuto') }}</option><option v-for="g in ctx?.groups ?? []" :key="g.id" :value="g.id">{{ nm(g) }}</option></select>
        </div>
        <div>
          <label class="field-label">{{ t('agents.point') }}</label>
          <select v-model="form.receive_point_id" class="field-input"><option value="">{{ t('agents.pointAuto') }}</option><option v-for="p in ctx?.points ?? []" :key="p.id" :value="p.id">{{ pointLine(p) }}</option></select>
        </div>
        <div><label class="field-label">{{ t('agents.sort') }}</label><input v-model.number="form.sort_order" type="number" class="field-input"></div>
        <label class="flex items-center gap-2 text-[14px] mt-6"><input v-model="form.is_active" type="checkbox" class="h-4 w-4 accent-assay-500"> {{ t('agents.active') }}</label>
      </div>
      <template #footer>
        <button class="btn-ghost" @click="routeOpen = false">{{ t('common.cancel') }}</button>
        <button class="btn-primary" :disabled="busy || !form.title || !form.test_profile_id" data-save-route @click="saveRoute">{{ t('common.save') }}</button>
      </template>
    </BaseModal>

    <!-- Nusxalash -->
    <BaseModal v-model="copyOpen" size="sm" :title="t('agents.copyRoutes')">
      <label class="field-label">{{ t('agents.copyTo') }}</label>
      <select v-model="copyTo" class="field-input"><option value="">—</option><option v-for="d in (ctx?.departments ?? []).filter((d) => d.id !== Number(deptId))" :key="d.id" :value="d.id">{{ d.name }}</option></select>
      <template #footer>
        <button class="btn-ghost" @click="copyOpen = false">{{ t('common.cancel') }}</button>
        <button class="btn-primary" :disabled="busy || !copyTo" @click="copyRoutes"><Copy :size="15" /> {{ t('agents.copyRoutes') }}</button>
      </template>
    </BaseModal>

    <!-- Agent cheklovi -->
    <BaseModal :model-value="!!limitAgent" size="md" :title="limitAgent ? t('agents.limitsTitle', { name: limitAgent.name }) : ''" @update:model-value="limitAgent = null">
      <p class="text-[12.5px] text-ink-faint mb-3">{{ t('agents.limitsHint') }}</p>
      <div class="space-y-1.5 max-h-80 overflow-y-auto">
        <label v-for="r in data?.routes ?? []" :key="r.id" class="flex items-center gap-2.5 text-[14px] cursor-pointer">
          <input type="checkbox" class="h-4 w-4 accent-assay-500" :checked="limitIds.includes(r.id)" :disabled="!!copyFrom" @change="toggleLimit(r.id)">
          <span class="text-ink">{{ r.title }}</span>
        </label>
      </div>
      <div class="mt-4">
        <label class="field-label">{{ t('agents.copyFrom') }}</label>
        <select v-model="copyFrom" class="field-input"><option value="">—</option><option v-for="a in (data?.agents ?? []).filter((a) => a.id !== limitAgent?.id)" :key="a.id" :value="a.id">{{ a.name }}</option></select>
      </div>
      <template #footer>
        <button class="btn-ghost" @click="limitAgent = null">{{ t('common.cancel') }}</button>
        <button class="btn-primary" :disabled="busy" data-save-limits @click="saveLimits">{{ t('common.save') }}</button>
      </template>
    </BaseModal>
  </div>
</template>
