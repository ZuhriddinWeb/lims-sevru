<script setup>
/**
 * [Paket 53] Yorliqlarni chop etish — menyusiz alohida oyna.
 *   /print/labels?batch=12      — smena shifr varag'i (oldindan chop etilgan kodlar)
 *   /print/labels?samples=1,2,3 — qabul qilingan namunalar yorlig'i (ichki shifr)
 *   /print/labels?codes=A,B     — [P54] bo'lim yoki kiosk: berilgan shifrlar (jadval / avtomatik rejim)
 * O'lcham sozlamadan: A4 varaqda katakchalar yoki termo-printerda har yorliq alohida sahifa.
 */
import { computed, nextTick, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import api from '@/lib/api'
import { localized } from '@/i18n'
import { qrEncode, qrSvgPath } from '@/lib/qr'
import '../i18n'

const route = useRoute()
const { t } = useI18n()
const s = ref(null)
const items = ref([])
const head = ref(null)
const error = ref('')

function qr(text) {
  try {
    const q = qrEncode(String(text), 'M')
    return { d: qrSvgPath(q, 0), n: q.size }
  } catch {
    return null
  }
}

onMounted(async () => {
  try {
    if (route.query.batch) {
      const { data } = await api.get(`/ciphers/batches/${Number(route.query.batch)}`)
      s.value = data.settings
      head.value = data
      const sub = [data.department, [data.shift_date?.split('-').reverse().join('.'), data.shift].filter(Boolean).join(' · ')].filter(Boolean)
      items.value = data.codes.filter((c) => c.status !== 'void').map((c) => ({ code: c.code, lines: sub, qr: qr(c.code) }))
    } else if (route.query.codes) { // [P54] bo'lim / kiosk: berilgan shifrlar yorlig'i
      const { data } = await api.get('/portal/ciphers/labels', { params: { codes: String(route.query.codes) } })
      s.value = data.settings
      items.value = data.labels.map((l) => ({ code: l.code, lines: l.lines, qr: qr(l.code) }))
      window.addEventListener('afterprint', () => api.post('/portal/ciphers/printed', { codes: data.labels.map((l) => l.code) }).catch(() => {}), { once: true })
    } else {
      const { data } = await api.get('/ciphers/labels/samples', { params: { ids: String(route.query.samples ?? '') } })
      s.value = data.settings
      items.value = data.labels.map((l) => ({
        code: l.code,
        lines: [
          [l.type ? localized(l.type, 'name') : '', l.elements.join(', ')].filter(Boolean).join(' · '),
          [l.number, l.customer_code && l.customer_code !== l.number ? l.customer_code : null, l.date].filter(Boolean).join(' · '),
        ].filter(Boolean),
        qr: qr(l.code),
      }))
    }
    await nextTick()
    setTimeout(() => window.print(), 300)
    if (route.query.batch) {
      window.addEventListener('afterprint', () => api.post(`/ciphers/batches/${Number(route.query.batch)}/printed`).catch(() => {}), { once: true })
    }
  } catch (e) {
    error.value = e?.response?.data?.message || t('cipher.error')
  }
})

const perPage = computed(() => (s.value?.page === 'label' ? 1 : s.value.cols * s.value.rows))
const pages = computed(() => {
  if (!s.value) return []
  const out = []
  for (let i = 0; i < items.value.length; i += perPage.value) out.push(items.value.slice(i, i + perPage.value))
  return out
})
const pageCss = computed(() => (s.value?.page === 'label'
  ? `@page { size: ${s.value.label_w}mm ${s.value.label_h}mm; margin: 0 }`
  : '@page { size: A4; margin: 0 }'))
const sheetStyle = computed(() => (s.value?.page === 'label'
  ? { width: `${s.value.label_w}mm`, height: `${s.value.label_h}mm` }
  : {
      width: '210mm', minHeight: '297mm', padding: `${s.value.margin}mm`, display: 'grid', alignContent: 'start',
      gridTemplateColumns: `repeat(${s.value.cols}, ${s.value.label_w}mm)`, gridAutoRows: `${s.value.label_h}mm`, gap: `${s.value.gap}mm`,
    }))
const doPrint = () => window.print()
const doClose = () => window.close()
const cell = computed(() => ({ width: `${s.value.label_w}mm`, height: `${s.value.label_h}mm` }))
const qrMm = computed(() => (s.value.show_qr ? Math.max(8, Math.min(s.value.label_h - 4, s.value.label_w * 0.42)) : 0))
const qrSize = computed(() => `${qrMm.value}mm`)
// Kod yorliqqa sig'sin: matn eni = yorliq − QR − chetlar; bir belgi ≈ 0,62 shrift o'lchami (monospace)
const codeFont = (code) => {
  const room = s.value.label_w - qrMm.value - (qrMm.value ? 1.5 : 0) - 3.6
  return `${Math.max(2.4, Math.min(4.2, room / (String(code).length * 0.62))).toFixed(2)}mm`
}
</script>

<template>
  <div class="lp">
    <component :is="'style'">{{ pageCss }}</component>
    <div class="lp-bar no-print">
      <b>{{ t('cipher.labels') }}: {{ items.length }}</b>
      <span v-if="s && s.page === 'A4'">· {{ t('cipher.perSheet', { n: perPage }) }}</span>
      <span class="flex-1" />
      <button class="btn-primary btn-sm" @click="doPrint">{{ t('cipher.print') }}</button>
      <button class="btn-ghost btn-sm" @click="doClose">{{ t('cipher.close') }}</button>
    </div>
    <p v-if="error" class="no-print p-6 text-crit">{{ error }}</p>
    <div v-for="(pg, pi) in pages" :key="pi" class="lp-sheet" :style="sheetStyle">
      <div v-for="(it, i) in pg" :key="i" class="lp-cell" :style="cell" data-label>
        <svg v-if="s.show_qr && it.qr" :viewBox="`0 0 ${it.qr.n} ${it.qr.n}`" :style="{ width: qrSize, height: qrSize }" shape-rendering="crispEdges" class="lp-qr">
          <path :d="it.qr.d" fill="#000" />
        </svg>
        <div class="lp-txt">
          <div class="lp-code" :style="{ fontSize: codeFont(it.code) }">{{ it.code }}</div>
          <div v-for="(l, k) in it.lines" :key="k" class="lp-line">{{ l }}</div>
        </div>
      </div>
    </div>
  </div>
</template>

<style scoped>
.lp { background: #e9e9e9; min-height: 100vh; color: #000; font-family: system-ui, -apple-system, 'Segoe UI', Roboto, Arial, sans-serif; }
.lp-bar { position: sticky; top: 0; display: flex; align-items: center; gap: 10px; padding: 10px 16px; background: #fff; border-bottom: 1px solid #ccc; font-size: 14px; z-index: 2; }
.lp-sheet { background: #fff; margin: 12px auto; box-sizing: border-box; overflow: hidden; page-break-after: always; break-after: page; }
.lp-cell { box-sizing: border-box; border: 0.2mm dashed #aaa; display: flex; align-items: center; gap: 1.5mm; padding: 1.2mm 1.8mm; overflow: hidden; }
.lp-qr { flex: none; }
.lp-txt { min-width: 0; line-height: 1.15; }
.lp-code { font: 700 4.2mm/1.1 ui-monospace, Menlo, Consolas, monospace; letter-spacing: .02em; white-space: nowrap; }
.lp-line { font-size: 2.6mm; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
@media print {
  .no-print { display: none !important; }
  .lp { background: none; }
  .lp-sheet { margin: 0; }
  .lp-cell { border-color: #ddd; }
}
</style>
