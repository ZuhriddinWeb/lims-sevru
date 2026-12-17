<script setup>
/**
 * [Paket 54] «Shifrlarim» — bo'limning kunlik shifrlari (jadval bo'yicha oldindan + kioskdan avtomatik).
 * Bo'lim xodimi: nuqta → shifr ro'yxati, yorliqlarni o'z printerida chop etadi.
 * Laboratoriya (shifr huquqi bilan): istalgan bo'limni ko'radi; nuqta nomi — faqat manbani ko'rish huquqi bilan.
 */
import { computed, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { CalendarDays, Printer, ShieldCheck, Tag } from 'lucide-vue-next'
import api from '@/lib/api'
import PageHeader from '@/components/ui/PageHeader.vue'
import { useUiStore } from '@/stores/ui'
import { openLabels } from '../i18n'

const { t } = useI18n()
const ui = useUiStore()

const today = () => new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 10)
const date = ref(today())
const depId = ref('')
const data = ref(null)
const loading = ref(false)

async function load() {
  loading.value = true
  try {
    const { data: d } = await api.get('/portal/ciphers', { params: { date: date.value, department_id: depId.value || undefined } })
    data.value = d
    if (d.department_id && Number(depId.value) !== Number(d.department_id)) depId.value = d.department_id
  } catch (e) {
    ui.error(e?.response?.data?.message || t('cipher.error'))
  } finally {
    loading.value = false
  }
}
onMounted(load)
watch([date, depId], (n, o) => { if (n[0] !== o[0] || Number(n[1]) !== Number(o[1])) load() })

const dep = computed(() => (data.value?.departments ?? []).find((d) => Number(d.id) === Number(depId.value)))
const slots = computed(() => data.value?.slots ?? [])
const live = (items) => items.filter((i) => i.status !== 'void')
const allCodes = computed(() => slots.value.flatMap((s) => live(s.items).map((i) => i.code)))
const newCodes = computed(() => slots.value.flatMap((s) => live(s.items).filter((i) => !i.printed && i.status === 'free').map((i) => i.code)))
const hasLabels = computed(() => slots.value.some((s) => s.items.some((i) => i.label)))

function print(codes) {
  if (!codes.length) return
  openLabels({ codes: codes.join(',') })
  setTimeout(load, 4000)
}
const esc = (v) => String(v ?? '').replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]))
/** Bo'lim uchun ro'yxat (nuqta → shifr) — alohida oynada, A4 */
function printList() {
  const w = window.open('', '_blank', 'width=900,height=700')
  if (!w) return
  const body = slots.value.map((s) => `
    <h2>${esc(s.time ?? t('cmode.kiosk'))}</h2>
    <table><thead><tr><th>${esc(t('cmode.point'))}</th><th>${esc(t('cmode.code'))}</th><th>${esc(t('cmode.elements'))}</th><th>✓</th></tr></thead>
    <tbody>${live(s.items).map((i) => `<tr><td><b>${esc(i.label)}</b></td><td class="m">${esc(i.code)}</td><td>${esc(i.elements.join(', '))}</td><td class="c">☐</td></tr>`).join('')}</tbody></table>`).join('')
  w.document.write(`<!doctype html><html><head><meta charset="utf-8"><title>${esc(t('cmode.title'))}</title><style>
    body { font: 12px/1.35 system-ui, sans-serif; padding: 12mm; color: #111; }
    h1 { font-size: 16px; margin: 0 0 6px; } h2 { font-size: 13px; margin: 12px 0 4px; }
    table { width: 100%; border-collapse: collapse; } th, td { border: 1px solid #999; padding: 3px 6px; text-align: left; }
    th { background: #eee; font-weight: 600; } .m { font-family: ui-monospace, monospace; font-size: 13px; } .c { text-align: center; width: 24px; }
    @page { size: A4; margin: 0 } @media print { body { padding: 10mm; } h2 { break-after: avoid; } tr { break-inside: avoid; } }
  </style></head><body><h1>${esc(dep.value?.name ?? '')} · ${esc(fmtDate(data.value.date))}</h1>${body}
  <script>window.onload = function () { window.focus(); window.print(); }<\/script></body></html>`)
  w.document.close()
}

const statusText = (i) => (i.missed && i.status !== 'used' ? t('cmode.missed') : t(`cmode.${i.status}`))
const statusClass = (i) => (i.status === 'used' ? 'text-ok-dark' : i.status === 'void' || i.missed ? 'text-ink-faint line-through' : 'text-ink')
const modeText = (m) => t(`cmode.${m}Short`)
const fmtDate = (d) => d.split('-').reverse().join('.')
</script>

<template>
  <div class="portal-ciphers">
    <PageHeader :title="t('cmode.title')" :subtitle="t('cmode.subtitle')" />

    <div class="panel mb-4 flex flex-wrap items-end gap-3 p-3">
      <div v-if="(data?.departments ?? []).length > 1">
        <label class="field-label">{{ t('cmode.department') }}</label>
        <select v-model="depId" class="field-input w-auto min-w-[220px]" data-dep>
          <option v-for="d in data.departments" :key="d.id" :value="d.id">{{ d.name }} · {{ modeText(d.mode) }}</option>
        </select>
      </div>
      <div>
        <label class="field-label">{{ t('cmode.date') }}</label>
        <input v-model="date" type="date" class="field-input w-auto" data-date>
      </div>
      <div class="ml-auto flex flex-wrap gap-2">
        <button class="btn-outline" :disabled="!newCodes.length" data-print-new @click="print(newCodes)"><Tag :size="16" /> {{ t('cmode.printNew', { n: newCodes.length }) }}</button>
        <button class="btn-outline" :disabled="!allCodes.length" data-print-all @click="print(allCodes)"><Tag :size="16" /> {{ t('cmode.printAll', { n: allCodes.length }) }}</button>
        <button v-if="hasLabels" class="btn-primary" :disabled="!allCodes.length" @click="printList"><Printer :size="16" /> {{ t('cmode.printList') }}</button>
      </div>
    </div>

    <p v-if="dep?.confidential" class="panel mb-4 flex items-start gap-2 p-3 text-[13px] text-ink-muted">
      <ShieldCheck :size="16" class="mt-0.5 shrink-0 text-assay-500" /> {{ t('cmode.confidentialHint') }}
    </p>

    <div v-if="loading && !data" class="h-60 animate-pulse rounded-panel bg-surface-sunken" />
    <p v-else-if="data && !slots.length" class="panel p-5 text-[13.5px] text-ink-faint">
      {{ dep?.mode === 'manual' ? t('cmode.emptyManual') : t('cmode.empty') }}
    </p>

    <div v-else-if="data" class="print-area" data-slots>
      <div v-for="s in slots" :key="s.key" class="panel mb-3 overflow-hidden" :data-slot="s.key">
        <div class="flex items-center gap-2 border-b border-line px-4 py-2">
          <CalendarDays :size="15" class="text-assay-500" />
          <span class="font-mono text-[15px] font-semibold tnum">{{ s.time ?? t('cmode.kiosk') }}</span>
          <span class="text-[12.5px] text-ink-faint">· {{ s.items.length }}</span>
          <button class="btn-ghost btn-sm ml-auto" :disabled="!live(s.items).length" @click="print(live(s.items).map((i) => i.code))">
            <Tag :size="15" /> {{ t('cmode.printSlot') }}
          </button>
        </div>
        <table class="w-full text-[13.5px]">
          <thead>
            <tr class="text-left text-[12px] text-ink-faint">
              <th v-if="hasLabels" class="px-4 py-1.5 font-medium">{{ t('cmode.point') }}</th>
              <th class="px-4 py-1.5 font-medium">{{ t('cmode.code') }}</th>
              <th class="px-4 py-1.5 font-medium">{{ t('cmode.elements') }}</th>
              <th class="px-4 py-1.5 font-medium">{{ t('cmode.status') }}</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-line">
            <tr v-for="i in s.items" :key="i.code" :data-code="i.code">
              <td v-if="hasLabels" class="px-4 py-1.5 font-mono font-semibold">{{ i.label }}</td>
              <td class="px-4 py-1.5 font-mono">{{ i.code }}</td>
              <td class="px-4 py-1.5 text-ink-muted">{{ i.elements.join(', ') }}</td>
              <td class="px-4 py-1.5 whitespace-nowrap" :class="statusClass(i)">
                {{ statusText(i) }}<span v-if="i.printed" class="text-ink-faint"> · {{ t('cmode.printed') }}</span>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</template>

