/** [Paket 49] Qabul nuqtasi matni: «A xona — BIOX, 2-xona · 08:00–20:00» */
import { nameOf } from './shared'

export function pointText(p, locale) {
  if (!p) return '—'
  const place = [p.building, p.room].filter(Boolean).join(', ')
  return [nameOf(p, locale) + (place ? ` — ${place}` : ''), p.work_hours].filter(Boolean).join(' · ')
}
