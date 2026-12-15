/** [Paket 52] Jurnal raqami va me'yorlar tarjimalari */
import { i18n } from '@/i18n'

const msgs = {
  uz: {
    norm: {
      journalNo: 'Qog‘oz jurnal №',
      journalNoHint: 'Masalan: 65. Namunalarni jurnal bo‘yicha filtrlash va chop etish uchun',
      button: 'Me’yorlar',
      title: '{name}: me’yorlar',
      hint: 'Natija chegaradan chiqsa — namunada «muvofiq emas» chiqadi. Bo‘sh — tekshirilmaydi. Faqat min yoki faqat max ham bo‘ladi',
      element: 'Element',
      min: 'Min',
      max: 'Max',
      unit: 'Birlik',
      note: 'Hujjat / izoh',
      notePh: 'TU, GOST yoki «sex chegarasi»',
      noElements: 'Profilda element yo‘q — avval profilga elementlarni qo‘shing',
      saved: 'Me’yorlar saqlandi',
      error: 'Saqlab bo‘lmadi',
      ok: 'Muvofiq',
      low: 'Me’yordan past',
      high: 'Me’yordan yuqori',
      range: 'Me’yor',
      atLeast: 'kamida {v}',
      atMost: 'ko‘pi bilan {v}',
    },
  },
  ru: {
    norm: {
      journalNo: 'Бумажный журнал №',
      journalNoHint: 'Например: 65. Для фильтра и печати проб по журналу',
      button: 'Нормы',
      title: '{name}: нормы',
      hint: 'Если результат вне нормы — в пробе будет «не соответствует». Пусто — не проверяется. Можно указать только min или только max',
      element: 'Элемент',
      min: 'Мин',
      max: 'Макс',
      unit: 'Ед.',
      note: 'Документ / примечание',
      notePh: 'ТУ, ГОСТ или «предел цеха»',
      noElements: 'В профиле нет элементов — сначала добавьте элементы',
      saved: 'Нормы сохранены',
      error: 'Не удалось сохранить',
      ok: 'Соответствует',
      low: 'Ниже нормы',
      high: 'Выше нормы',
      range: 'Норма',
      atLeast: 'не менее {v}',
      atMost: 'не более {v}',
    },
  },
  en: {
    norm: {
      journalNo: 'Paper journal No.',
      journalNoHint: 'E.g. 65. To filter and print samples by journal',
      button: 'Norms',
      title: '{name}: norms',
      hint: 'A result outside the norm shows as “non-compliant” on the sample. Empty — not checked. Min only or max only is fine',
      element: 'Element',
      min: 'Min',
      max: 'Max',
      unit: 'Unit',
      note: 'Document / note',
      notePh: 'Spec, GOST or “plant limit”',
      noElements: 'The profile has no elements — add elements first',
      saved: 'Norms saved',
      error: 'Could not save',
      ok: 'Compliant',
      low: 'Below norm',
      high: 'Above norm',
      range: 'Norm',
      atLeast: 'at least {v}',
      atMost: 'at most {v}',
    },
  },
}

for (const [loc, m] of Object.entries(msgs)) i18n.global.mergeLocaleMessage(loc, m)

/** «0,5 – 2», «kamida 98», «ko‘pi bilan 0,5» */
export function normText(norm, t, fmt = (v) => v) {
  if (!norm) return ''
  const { min, max } = norm
  if (min != null && max != null) return `${fmt(min)} – ${fmt(max)}`
  if (min != null) return t('norm.atLeast', { v: fmt(min) })
  if (max != null) return t('norm.atMost', { v: fmt(max) })
  return ''
}
