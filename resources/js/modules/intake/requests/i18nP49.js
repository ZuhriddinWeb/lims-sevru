/**
 * [Paket 49] Qabul nuqtasi: buyurtmada ko'rsatish, filtr, boshqa nuqtaga uzatish.
 */
import { i18n } from '@/i18n'

const uz = {
  sreq: {
    point: {
      label: 'Qabul nuqtasi',
      col: 'Qabul nuqtasi',
      all: 'Barcha nuqtalar',
      mine: 'Mening nuqtam',
      none: 'Nuqtasiz',
      myPoint: 'Ish joyingiz: {name}',
      move: 'Boshqa nuqtaga uzatish',
      moveTitle: 'Buyurtmani boshqa qabul nuqtasiga uzatish',
      moveBody: 'Namuna noto‘g‘ri xonaga kelgan bo‘lsa yoki tahlil boshqa joyda bajarilsa. Sabab tarixda saqlanadi.',
      to: 'Qaysi nuqtaga',
      reason: 'Sabab',
      reasonPlaceholder: 'Masalan: Fe tahlili BIOX binosida bajariladi',
      moved: 'Buyurtma «{name}» nuqtasiga uzatildi',
      history: 'Uzatishlar tarixi',
      historyRow: '{from} → {to}',
      noPoints: 'Faol qabul nuqtalari yo‘q — Kataloglar → Qabul nuqtalari',
      error: 'Uzatib bo‘lmadi',
    },
  },
}
const ru = {
  sreq: {
    point: {
      label: 'Пункт приёма',
      col: 'Пункт приёма',
      all: 'Все пункты',
      mine: 'Мой пункт',
      none: 'Без пункта',
      myPoint: 'Ваше рабочее место: {name}',
      move: 'Передать в другой пункт',
      moveTitle: 'Передать заявку в другой пункт приёма',
      moveBody: 'Если проба пришла не в ту комнату или анализ выполняется в другом месте. Причина сохраняется в истории.',
      to: 'В какой пункт',
      reason: 'Причина',
      reasonPlaceholder: 'Например: Fe выполняется в корпусе BIOX',
      moved: 'Заявка передана в пункт «{name}»',
      history: 'История передач',
      historyRow: '{from} → {to}',
      noPoints: 'Нет активных пунктов приёма — Справочники → Пункты приёма',
      error: 'Не удалось передать',
    },
  },
}
const en = {
  sreq: {
    point: {
      label: 'Receiving point',
      col: 'Receiving point',
      all: 'All points',
      mine: 'My point',
      none: 'No point',
      myPoint: 'Your workplace: {name}',
      move: 'Move to another point',
      moveTitle: 'Move the request to another receiving point',
      moveBody: 'If the sample came to the wrong room or the analysis is done elsewhere. The reason is kept in the history.',
      to: 'Target point',
      reason: 'Reason',
      reasonPlaceholder: 'E.g. Fe is analysed in the BIOX building',
      moved: 'Request moved to “{name}”',
      history: 'Move history',
      historyRow: '{from} → {to}',
      noPoints: 'No active receiving points — Catalog → Receiving points',
      error: 'Could not move',
    },
  },
}

export function ensureSreqP49I18n() {
  i18n.global.mergeLocaleMessage('uz', uz)
  i18n.global.mergeLocaleMessage('ru', ru)
  i18n.global.mergeLocaleMessage('en', en)
}

ensureSreqP49I18n()
