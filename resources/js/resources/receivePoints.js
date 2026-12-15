import { localized } from '@/i18n'

/*
 * [Paket 49] Qabul nuqtalari — laboratoriyaning namuna qabul qiladigan xonasi yoki binosi.
 * Bitta nuqta bir nechta guruh uchun qabul qiladi (galochka). Buyurtma yuborilganda guruhning
 * birinchi (tartib bo'yicha) faol nuqtasi avtomatik qo'yiladi; laborant sabab bilan boshqa nuqtaga uzata oladi.
 */
export const receivePointResource = {
  key: 'receive_points',
  endpoint: '/receive-points',
  permission: 'catalog',
  permissionOverrides: { create: 'catalog.manage', update: 'catalog.manage', delete: 'catalog.manage' },
  invalidates: ['receivePoints'],
  titleKey: 'receivePoint.title',
  subtitleKey: 'receivePoint.subtitle',
  itemTitleKey: 'receivePoint.one',
  createLabelKey: 'receivePoint.create',
  rowTitle: (r) => localized(r, 'name') || r?.code,
  defaultSort: { by: 'sort_order', dir: 'asc' },

  columns: [
    { key: 'code', labelKey: 'profile.code', mono: true, primary: true },
    { key: 'name', labelKey: 'sampleType.name', nowrap: false, format: (r) => localized(r, 'name') },
    { key: 'place', labelKey: 'receivePoint.place', nowrap: false,
      format: (r) => [r.building, r.room].filter(Boolean).join(', ') || '—' },
    { key: 'groups', labelKey: 'receivePoint.groups', nowrap: false,
      format: (r) => (r.groups ?? []).map((g) => localized(g, 'name') || g.code).join(', ') || '—' },
    { key: 'work_hours', labelKey: 'receivePoint.workHours', format: (r) => r.work_hours || '—' },
    { key: 'is_active', labelKey: 'catalog.isActive', type: 'bool' },
  ],

  filters: [
    { key: 'laboratory_id', type: 'relation', labelKey: 'catalog.laboratory', source: 'laboratories', nullLabelKey: 'common.all' },
    { key: 'laboratory_group_id', type: 'relation', labelKey: 'user.group', source: 'executorGroups', nullLabelKey: 'common.all' },
  ],

  form: {
    size: 'lg',
    sections: [
      {
        fields: [
          { key: 'name_uz', type: 'text', labelKey: 'catalog.nameUz', required: true, col: 2, placeholderKey: 'receivePoint.namePlaceholder' },
          { key: 'name_ru', type: 'text', labelKey: 'catalog.nameRu', required: true },
          { key: 'name_en', type: 'text', labelKey: 'catalog.nameEn', required: true },
          { key: 'code', type: 'text', labelKey: 'profile.code', hintKey: 'sampleType.codeHint' },
          { key: 'laboratory_id', type: 'relation', labelKey: 'catalog.laboratory', source: 'laboratories', required: true },
          { key: 'building', type: 'text', labelKey: 'receivePoint.building', placeholder: 'BIOX' },
          { key: 'room', type: 'text', labelKey: 'receivePoint.room', placeholder: '2' },
          { key: 'group_ids', type: 'checks', labelKey: 'receivePoint.groups', hintKey: 'receivePoint.groupsHint',
            source: 'executorGroups', fromRelation: 'groups', emptyKey: 'profile.groupsChooseLab', col: 2,
            filterOptions: (o, form) => !!form.laboratory_id && Number(o.laboratory_id) === Number(form.laboratory_id) },
          { key: 'work_hours', type: 'text', labelKey: 'receivePoint.workHours', placeholderKey: 'receivePoint.workHoursPlaceholder' },
          { key: 'sort_order', type: 'number', labelKey: 'catalog.sortOrder', default: 0 },
          { key: 'notes', type: 'textarea', labelKey: 'equipment.notes', rows: 2, col: 2 },
          { key: 'is_active', type: 'switch', labelKey: 'catalog.isActive', default: true },
        ],
      },
    ],
  },
}
