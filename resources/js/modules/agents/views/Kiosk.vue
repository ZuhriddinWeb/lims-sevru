<script setup>
/**
 * [Paket 50] Kiosk — zavod hududidagi planshet. Bankomat kabi: tabel → PIN → yo'nalishlarni tanlash → yuborish.
 * Har qadamda katta tugmalar; harakatsizlikda avtomatik chiqish. Sahifa: /kiosk (planshet brauzerining kiosk rejimida).
 */
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { AlertTriangle, ArrowLeft, Check, CheckCircle2, Delete, LogOut, MapPin, Send, Tag, UserRound } from 'lucide-vue-next'
import api, { resetCsrf } from '@/lib/api'
import { localized, setI18nLocale } from '@/i18n'
import '../i18n'
import { openLabels } from '@/modules/ciphers/i18n' // [P54] avtomatik shifr yorliqlari

const { t, locale } = useI18n()

const phase = ref('tabel') // tabel | pin | routes | done
const tabel = ref('')
const pin = ref('')
const error = ref('')
const busy = ref(false)
const ctx = ref(null)
const deptId = ref(null)
const picked = reactive({}) // routeId -> shifr
const result = ref([])
const ciphers = ref([]) // [P54] tizim bergan shifrlar — yorliqni shu yerda chop etish

/* ---------------- Kirish ---------------- */
const entry = computed(() => (phase.value === 'pin' ? pin : tabel))
const maxLen = computed(() => (phase.value === 'pin' ? 6 : 12))
function press(d) {
  error.value = ''
  if (entry.value.value.length < maxLen.value) entry.value.value += d
}
function backspace() { entry.value.value = entry.value.value.slice(0, -1) }
function clearEntry() { entry.value.value = '' }

async function next() {
  if (phase.value === 'tabel') {
    if (tabel.value.trim()) { phase.value = 'pin'; pin.value = '' }
    return
  }
  if (pin.value.length < 4) return
  busy.value = true
  error.value = ''
  try {
    const { data } = await api.post('/portal/kiosk/login', { employee_number: tabel.value.trim(), pin: pin.value })
    resetCsrf()
    ctx.value = data
    deptId.value = data.departments[0]?.id ?? null
    Object.keys(picked).forEach((k) => delete picked[k])
    phase.value = 'routes'
    touch()
  } catch (e) {
    error.value = e?.response?.data?.errors?.pin?.[0] || e?.response?.data?.message || t('kiosk.error')
    pin.value = ''
  } finally {
    busy.value = false
  }
}

async function logout() {
  try { if (ctx.value) await api.post('/logout') } catch { /* sessiya tugagan bo'lishi mumkin */ }
  resetCsrf()
  ctx.value = null
  tabel.value = ''
  pin.value = ''
  error.value = ''
  result.value = []
  Object.keys(picked).forEach((k) => delete picked[k])
  phase.value = 'tabel'
}

/* ---------------- Yo'nalishlar ---------------- */
const dept = computed(() => ctx.value?.departments?.find((d) => d.id === deptId.value) ?? null)
const pickedIds = computed(() => Object.keys(picked).map(Number))
watch(deptId, () => Object.keys(picked).forEach((k) => delete picked[k]))

function toggle(r) {
  if (r.id in picked) delete picked[r.id]
  else picked[r.id] = r.default_code || ''
}

const typeLine = (r) => [localized(r.sample_type, 'name'), localized(r.sample_state, 'name')].filter(Boolean).join(' · ')
const pointLine = (p) => (p ? [localized(p, 'name'), [p.building, p.room].filter(Boolean).join(', ')].filter(Boolean).join(' — ') : '')

async function send() {
  if (!pickedIds.value.length || !dept.value) return
  busy.value = true
  error.value = ''
  try {
    const { data } = await api.post('/portal/kiosk/submit', {
      department_id: dept.value.id,
      items: pickedIds.value.map((id) => ({ route_id: id, customer_code: picked[id] || null })),
    })
    result.value = data.requests
    ciphers.value = data.ciphers ?? []
    phase.value = 'done'
    touch(20)
  } catch (e) {
    const errs = e?.response?.data?.errors
    error.value = (errs && Object.values(errs)[0]?.[0]) || e?.response?.data?.message || t('kiosk.error')
  } finally {
    busy.value = false
  }
}

/* ---------------- Harakatsizlik: avtomatik chiqish ---------------- */
const left = ref(0)
let deadline = 0
let timer = null
function touch(seconds) {
  if (phase.value !== 'routes' && phase.value !== 'done') return
  deadline = Date.now() + 1000 * (seconds ?? ctx.value?.idle_seconds ?? 60)
}
function tick() {
  if (phase.value === 'routes' || phase.value === 'done') {
    left.value = Math.max(0, Math.ceil((deadline - Date.now()) / 1000))
    if (left.value === 0) logout()
  } else if (phase.value === 'pin' && tabel.value && Date.now() - lastKey > 45000) {
    logout() // PIN kiritilmay qoldi
  }
}
let lastKey = Date.now()
function onActivity() {
  lastKey = Date.now()
  if (phase.value === 'routes') touch()
}

onMounted(() => {
  timer = setInterval(tick, 500)
  window.addEventListener('pointerdown', onActivity)
  window.addEventListener('keydown', onActivity)
})
onBeforeUnmount(() => {
  clearInterval(timer)
  window.removeEventListener('pointerdown', onActivity)
  window.removeEventListener('keydown', onActivity)
})

function lang(l) { setI18nLocale(l) }
const KEYS = ['1', '2', '3', '4', '5', '6', '7', '8', '9']
</script>

<template>
  <div class="min-h-screen bg-surface-sunken text-ink flex flex-col select-none" data-kiosk>
    <!-- Sarlavha -->
    <header class="flex items-center gap-4 px-6 h-20 bg-surface border-b border-line">
      <span class="text-[22px] font-semibold tracking-tight">{{ t('kiosk.title') }}</span>
      <span class="flex-1" />
      <template v-if="ctx">
        <img v-if="ctx.user.photo_url" :src="ctx.user.photo_url" alt="" class="h-12 w-12 rounded-full object-cover border border-line">
        <span v-else class="h-12 w-12 rounded-full bg-surface-sunken grid place-items-center"><UserRound :size="24" /></span>
        <div class="leading-tight">
          <div class="text-[18px] font-semibold" data-kiosk-user>{{ ctx.user.name }}</div>
          <div class="text-[14px] text-ink-muted">{{ ctx.user.position || '' }} <span class="font-mono">{{ ctx.user.employee_number }}</span></div>
        </div>
        <button class="btn-outline h-14 px-5 text-[17px]" data-kiosk-logout @click="logout"><LogOut :size="20" /> {{ t('kiosk.logout') }}</button>
      </template>
      <div v-else class="flex gap-2">
        <button v-for="l in ['uz', 'ru']" :key="l" class="h-12 w-14 rounded-md border text-[16px] font-semibold"
                :class="locale === l ? 'bg-assay-500 border-assay-500 text-white' : 'border-line'" @click="lang(l)">{{ l.toUpperCase() }}</button>
      </div>
    </header>

    <!-- 1–2. Tabel va PIN -->
    <main v-if="phase === 'tabel' || phase === 'pin'" class="flex-1 grid place-items-center p-6">
      <div class="w-full max-w-md">
        <p class="text-center text-[24px] font-semibold mb-5">{{ phase === 'tabel' ? t('kiosk.tabel') : t('kiosk.pin') }}</p>
        <div class="h-20 rounded-xl border-2 border-line bg-surface grid place-items-center text-[38px] font-mono tracking-[0.3em] mb-3" data-kiosk-entry>
          {{ phase === 'pin' ? '•'.repeat(pin.length) : tabel }}&nbsp;
        </div>
        <p class="h-7 text-center text-[16px] text-crit" data-kiosk-error>{{ error }}</p>
        <div class="grid grid-cols-3 gap-3 mt-2">
          <button v-for="k in KEYS" :key="k" class="h-20 rounded-xl bg-surface border border-line text-[32px] font-semibold active:bg-assay-50" @click="press(k)">{{ k }}</button>
          <button class="h-20 rounded-xl bg-surface border border-line text-[17px] text-ink-muted" @click="clearEntry">{{ t('kiosk.clear') }}</button>
          <button class="h-20 rounded-xl bg-surface border border-line text-[32px] font-semibold active:bg-assay-50" @click="press('0')">0</button>
          <button class="h-20 rounded-xl bg-surface border border-line grid place-items-center" :aria-label="t('kiosk.clear')" @click="backspace"><Delete :size="30" /></button>
        </div>
        <div class="grid grid-cols-2 gap-3 mt-3">
          <button class="h-16 rounded-xl border border-line bg-surface text-[18px] disabled:opacity-40" :disabled="phase === 'tabel'" @click="phase = 'tabel'; error = ''">
            <ArrowLeft :size="20" class="inline" /> {{ t('kiosk.back') }}
          </button>
          <button class="h-16 rounded-xl bg-assay-500 text-white text-[20px] font-semibold disabled:opacity-40" data-kiosk-next
                  :disabled="busy || (phase === 'tabel' ? !tabel : pin.length < 4)" @click="next">
            {{ phase === 'tabel' ? t('kiosk.next') : t('kiosk.login') }}
          </button>
        </div>
      </div>
    </main>

    <!-- 3. Yo'nalishlar -->
    <main v-else-if="phase === 'routes'" class="flex-1 flex flex-col p-6 gap-4 min-h-0">
      <div class="flex flex-wrap items-center gap-3">
        <p class="text-[22px] font-semibold flex-1">{{ t('kiosk.hello', { name: ctx.user.name }) }} · {{ t('kiosk.choose') }}</p>
        <span v-if="left <= 15" class="text-[15px] text-warn-dark">{{ t('kiosk.autoOut', { s: left }) }}</span>
      </div>
      <div v-if="ctx.departments.length > 1" class="flex flex-wrap gap-2">
        <button v-for="d in ctx.departments" :key="d.id" class="h-14 px-5 rounded-xl border-2 text-[18px] font-semibold"
                :class="d.id === deptId ? 'border-assay-500 bg-assay-50 dark:bg-assay-900/40' : 'border-line bg-surface'" @click="deptId = d.id">
          {{ d.name }} <span v-if="d.via" class="text-[14px] font-normal text-ink-muted">({{ t('kiosk.via', { name: d.via }) }})</span>
        </button>
      </div>
      <p v-else-if="dept?.via" class="text-[16px] text-ink-muted">{{ dept.name }} · {{ t('kiosk.via', { name: dept.via }) }}</p>

      <p v-if="!ctx.departments.length" class="panel p-6 text-[19px] text-ink-muted" data-kiosk-empty>{{ t('kiosk.noRoutes') }}</p>

      <div v-else class="flex-1 overflow-y-auto grid gap-3 content-start sm:grid-cols-2 xl:grid-cols-3" data-kiosk-routes>
        <div v-for="r in dept?.routes ?? []" :key="r.id"
             class="rounded-xl border-2 bg-surface p-4 cursor-pointer transition-colors"
             :class="r.id in picked ? 'border-assay-500 bg-assay-50/60 dark:bg-assay-900/30' : 'border-line'"
             :data-route="r.id" @click="toggle(r)">
          <div class="flex items-start gap-3">
            <span class="h-8 w-8 rounded-md border-2 grid place-items-center shrink-0 mt-0.5"
                  :class="r.id in picked ? 'bg-assay-500 border-assay-500 text-white' : 'border-line'">
              <Check v-if="r.id in picked" :size="20" :stroke-width="3" />
            </span>
            <div class="min-w-0 flex-1">
              <div class="text-[21px] font-semibold leading-snug">{{ r.title }}</div>
              <div class="text-[15px] text-ink-muted mt-0.5">
                <span v-if="r.container_no">{{ t('kiosk.container', { n: r.container_no }) }} · </span>{{ typeLine(r) || localized(r.profile, 'name') }}
              </div>
              <div v-if="r.effective_point" class="text-[15px] text-ink mt-1 flex items-center gap-1.5"><MapPin :size="16" class="text-assay-500" /> {{ pointLine(r.effective_point) }}</div>
              <div v-if="r.hazard" class="text-[14px] text-crit mt-1 flex items-center gap-1.5"><AlertTriangle :size="15" /> {{ t('kiosk.hazard') }}: {{ r.hazard }}</div>
            </div>
          </div>
          <div v-if="r.id in picked" class="mt-3" @click.stop>
            <label class="text-[14px] text-ink-muted">{{ t('kiosk.code') }}</label>
            <input v-model="picked[r.id]" class="field-input h-14 text-[20px] font-mono mt-1" maxlength="64" :data-code="r.id">
            <p v-if="dept?.cipher_auto" class="mt-1 text-[14px] text-assay-600" data-cipher-auto>{{ t('cmode.kioskAuto') }}</p>
          </div>
        </div>
      </div>

      <div class="flex items-center gap-4 pt-2 border-t border-line">
        <p class="flex-1 text-[16px] text-crit">{{ error }}</p>
        <button class="h-16 px-8 rounded-xl bg-assay-500 text-white text-[21px] font-semibold disabled:opacity-40 inline-flex items-center gap-2"
                :disabled="busy || !pickedIds.length" data-kiosk-send @click="send">
          <Send :size="22" /> {{ busy ? t('kiosk.sending') : t('kiosk.send', { n: pickedIds.length }) }}
        </button>
      </div>
    </main>

    <!-- 4. Natija -->
    <main v-else class="flex-1 grid place-items-center p-6" data-kiosk-done>
      <div class="w-full max-w-2xl text-center">
        <CheckCircle2 :size="72" class="mx-auto text-ok" />
        <p class="text-[30px] font-semibold mt-3">{{ t('kiosk.done') }}</p>
        <p class="text-[19px] text-ink-muted mt-2">{{ t('kiosk.bring') }}</p>
        <div class="mt-5 space-y-3 text-left">
          <div v-for="r in result" :key="r.id" class="panel p-4 flex items-center gap-4">
            <span class="font-mono text-[22px] font-semibold">{{ r.number }}</span>
            <div class="flex-1">
              <div class="text-[20px] font-semibold flex items-center gap-2"><MapPin :size="20" class="text-assay-500" /> {{ r.receive_point ? pointLine(r.receive_point) : t('kiosk.noPoint') }}</div>
              <div class="text-[15px] text-ink-muted">{{ t('kiosk.samples', { n: r.items }) }}<span v-if="r.codes.length"> · {{ r.codes.join(', ') }}</span></div>
            </div>
          </div>
        </div>
        <button v-if="ciphers.length" class="mt-8 mr-3 h-16 px-8 rounded-xl border-2 border-assay-500 text-assay-600 text-[21px] font-semibold inline-flex items-center gap-2"
          data-kiosk-labels @click="openLabels({ codes: ciphers.join(',') }); touch(60)"><Tag :size="22" /> {{ t('cmode.kioskPrint', { n: ciphers.length }) }}</button>
        <button class="mt-8 h-16 px-10 rounded-xl bg-assay-500 text-white text-[21px] font-semibold" @click="logout">{{ t('kiosk.finish') }}</button>
        <p class="mt-3 text-[15px] text-ink-faint">{{ t('kiosk.autoOut', { s: left }) }}</p>
      </div>
    </main>
  </div>
</template>
