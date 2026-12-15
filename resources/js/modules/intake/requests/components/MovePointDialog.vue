<script setup>
/** [Paket 49] Buyurtmani boshqa qabul nuqtasiga uzatish: nuqta + sabab (majburiy). Tarix serverda saqlanadi. */
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { ArrowRightLeft } from 'lucide-vue-next'
import BaseModal from '@/components/ui/BaseModal.vue'
import { pointText } from '../points'
import '../i18nP49'

const props = defineProps({
  modelValue: Boolean,
  points: { type: Array, default: () => [] },
  currentId: { type: Number, default: null },
  loading: Boolean,
  error: { type: String, default: '' },
})
const emit = defineEmits(['update:modelValue', 'confirm'])
const { t, locale } = useI18n()
const to = ref('')
const reason = ref('')
watch(() => props.modelValue, (v) => { if (v) { to.value = ''; reason.value = '' } })

const choices = computed(() => props.points.filter((p) => p.id !== props.currentId))
const ok = computed(() => !!to.value && reason.value.trim().length >= 3)
</script>

<template>
  <BaseModal :model-value="modelValue" size="md" :title="t('sreq.point.moveTitle')" @update:model-value="emit('update:modelValue', $event)">
    <p class="text-[13.5px] text-ink-muted mb-4">{{ t('sreq.point.moveBody') }}</p>
    <p v-if="!choices.length" class="text-[13.5px] text-ink-faint">{{ t('sreq.point.noPoints') }}</p>
    <div v-else class="space-y-4">
      <div>
        <label class="field-label" for="mp-to">{{ t('sreq.point.to') }} <span class="text-crit">*</span></label>
        <select id="mp-to" v-model="to" class="field-input" data-move-to>
          <option value="">{{ t('common.selectPlaceholder') }}</option>
          <option v-for="p in choices" :key="p.id" :value="p.id">{{ pointText(p, locale) }}</option>
        </select>
      </div>
      <div>
        <label class="field-label" for="mp-reason">{{ t('sreq.point.reason') }} <span class="text-crit">*</span></label>
        <textarea id="mp-reason" v-model="reason" rows="2" class="field-input" :placeholder="t('sreq.point.reasonPlaceholder')" data-move-reason />
      </div>
      <p v-if="error" class="text-[12.5px] text-crit">{{ error }}</p>
    </div>
    <template #footer>
      <button class="btn-ghost" @click="emit('update:modelValue', false)">{{ t('common.cancel') }}</button>
      <button class="btn-primary" :disabled="loading || !ok" data-move-confirm @click="emit('confirm', { receive_point_id: Number(to), reason: reason.trim() })">
        <ArrowRightLeft :size="15" /> {{ loading ? t('common.loading') : t('sreq.point.move') }}
      </button>
    </template>
  </BaseModal>
</template>
