import { localized } from '@/i18n'
import { useCatalogStore } from '@/stores/catalogs'

/*
 * [Paket 48] Namuna turlari va holatlari.
 * Namuna turi (bo'tana, ruda, kek …) — qaysi holatlarda (suyuq, quyuq, qattiq, kukun) qabul qilinishi galochka bilan.
 * Sinov profilida va namunada holat faqat tanlangan turning holatlaridan chiqadi; bitta bo'lsa — avtomatik tanlanadi.
 */

/** Tanlangan turning holatlari (id ro'yxati) — katalogdan */
export function typeStateIds(typeId) {
  if (!typeId) return []
  const type = useCatalogStore().get('sampleTypes').find((t) => Number(t.id) === Number(typeId))
  return (type?.states ?? []).map((s) => Number(s.id))
}

/** Tur o'zgarganda holatni moslash: bitta holat — avtomatik; mos kelmaydigan holat — bo'shatiladi */
export async function syncStateWithType(typeId, { form, catalogs }, stateKey = 'sample_state_id') {
  await catalogs.load('sampleTypes')
  const ids = typeStateIds(typeId)
  if (ids.length === 1) form[stateKey] = ids[0]
  else if (!ids.includes(Number(form[stateKey]))) form[stateKey] = null
}

/** Holat maydoni uchun variantlar filtri: faqat tanlangan turning holatlari */
export const stateOfType = (typeKey = 'sample_type_id') => (o, form) => typeStateIds(form[typeKey]).includes(Number(o.id))

const ACTIVE_COLUMN = { key: 'is_active', labelKey: 'catalog.isActive', type: 'bool' }

export const sampleTypeResource = {
  key: 'sample_types',
  endpoint: '/sample-types',
  permission: 'catalog',
  permissionOverrides: { create: 'catalog.manage', update: 'catalog.manage', delete: 'catalog.manage' },
  invalidates: ['sampleTypes'],
  titleKey: 'sampleType.title',
  subtitleKey: 'sampleType.subtitle',
  itemTitleKey: 'sampleType.one',
  createLabelKey: 'sampleType.create',
  rowTitle: (r) => localized(r, 'name') || r?.code,
  defaultSort: { by: 'sort_order', dir: 'asc' },

  columns: [
    { key: 'code', labelKey: 'profile.code', mono: true, primary: true },
    { key: 'name', labelKey: 'sampleType.name', nowrap: false, format: (r) => localized(r, 'name') },
    { key: 'states', labelKey: 'sampleType.states', nowrap: false,
      format: (r) => (r.states ?? []).map((s) => localized(s, 'name')).join(', ') || '—' },
    { key: 'default_amount', labelKey: 'sampleType.defaultAmount' },
    { key: 'hazard', labelKey: 'sampleType.hazard', nowrap: false, format: (r) => r.hazard || '—' },
    ACTIVE_COLUMN,
  ],

  filters: [
    { key: 'laboratory_id', type: 'relation', labelKey: 'catalog.laboratory', source: 'laboratories', nullLabelKey: 'common.all' },
  ],

  form: {
    size: 'lg',
    sections: [
      {
        fields: [
          { key: 'name_uz', type: 'text', labelKey: 'catalog.nameUz', required: true, col: 2 },
          { key: 'name_ru', type: 'text', labelKey: 'catalog.nameRu', required: true },
          { key: 'name_en', type: 'text', labelKey: 'catalog.nameEn', required: true },
          { key: 'code', type: 'text', labelKey: 'profile.code', hintKey: 'sampleType.codeHint' },
          { key: 'laboratory_id', type: 'relation', labelKey: 'catalog.laboratory', source: 'laboratories', nullLabelKey: 'common.all' },
          { key: 'state_ids', type: 'checks', labelKey: 'sampleType.states', hintKey: 'sampleType.statesHint',
            source: 'sampleStates', fromRelation: 'states', emptyKey: 'sampleType.noStates', col: 2 },
          { key: 'default_amount', type: 'text', labelKey: 'sampleType.defaultAmount', placeholder: '500 ml' },
          { key: 'hazard', type: 'text', labelKey: 'sampleType.hazard', placeholderKey: 'sampleType.hazardPlaceholder' },
          { key: 'notes', type: 'textarea', labelKey: 'equipment.notes', rows: 2, col: 2 },
          { key: 'sort_order', type: 'number', labelKey: 'catalog.sortOrder', default: 0 },
          { key: 'is_active', type: 'switch', labelKey: 'catalog.isActive', default: true },
        ],
      },
    ],
  },
}

export const sampleStateResource = {
  key: 'sample_states',
  endpoint: '/sample-states',
  permission: 'catalog',
  permissionOverrides: { create: 'catalog.manage', update: 'catalog.manage', delete: 'catalog.manage' },
  invalidates: ['sampleStates', 'sampleTypes'],
  titleKey: 'sampleState.title',
  subtitleKey: 'sampleState.subtitle',
  itemTitleKey: 'sampleState.one',
  createLabelKey: 'sampleState.create',
  rowTitle: (r) => localized(r, 'name') || r?.code,
  defaultSort: { by: 'sort_order', dir: 'asc' },

  columns: [
    { key: 'code', labelKey: 'profile.code', mono: true, primary: true },
    { key: 'name', labelKey: 'sampleType.name', nowrap: false, format: (r) => localized(r, 'name') },
    { key: 'matter', labelKey: 'sampleState.matter', format: (r, { t }) => t(`sample.${r.matter}`) },
    { key: 'sort_order', labelKey: 'catalog.sortOrder' },
    ACTIVE_COLUMN,
  ],

  form: {
    size: 'md',
    sections: [
      {
        fields: [
          { key: 'name_uz', type: 'text', labelKey: 'catalog.nameUz', required: true, col: 2 },
          { key: 'name_ru', type: 'text', labelKey: 'catalog.nameRu', required: true },
          { key: 'name_en', type: 'text', labelKey: 'catalog.nameEn', required: true },
          { key: 'code', type: 'text', labelKey: 'profile.code', required: true },
          { key: 'matter', type: 'select', labelKey: 'sampleState.matter', hintKey: 'sampleState.matterHint', required: true, default: 'solid',
            options: [{ value: 'liquid', labelKey: 'sample.liquid' }, { value: 'solid', labelKey: 'sample.solid' }] },
          { key: 'sort_order', type: 'number', labelKey: 'catalog.sortOrder', default: 0 },
          { key: 'is_active', type: 'switch', labelKey: 'catalog.isActive', default: true },
        ],
      },
    ],
  },
}
