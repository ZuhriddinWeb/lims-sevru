<script setup>
/**
 * [Paket 49] Foydalanuvchi fotosi — ro'yxat qatorida kichik rasm (yoki kamera belgisi); bosilsa — yuklash / o'chirish.
 * Foto kioskda va imzo kartalarida xodimni tanish uchun. Fayl serverda yopiq saqlanadi.
 */
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { Camera, Trash2, Upload } from 'lucide-vue-next'
import api from '@/lib/api'
import BaseModal from '@/components/ui/BaseModal.vue'
import { useAuthStore } from '@/stores/auth'
import { useUiStore } from '@/stores/ui'

const props = defineProps({ row: { type: Object, required: true } })
const emit = defineEmits(['changed'])
const { t } = useI18n()
const auth = useAuthStore()
const ui = useUiStore()

const canEdit = computed(() => auth.can('users.update'))
const open = ref(false)
const busy = ref(false)
const url = ref(props.row.photo_url ?? null)
const fileInput = ref(null)

const errMsg = (e) => e?.response?.data?.errors?.photo?.[0] || e?.response?.data?.message || t('user.photoError')

async function onFile(ev) {
  const f = ev.target.files?.[0]
  ev.target.value = ''
  if (!f) return
  busy.value = true
  try {
    const fd = new FormData()
    fd.append('photo', f)
    const { data } = await api.post(`/users/${props.row.id}/photo`, fd, { headers: { 'Content-Type': 'multipart/form-data' } })
    url.value = data.photo_url
    ui.success(t('user.photoSaved'))
    emit('changed')
  } catch (e) {
    ui.error(errMsg(e))
  } finally {
    busy.value = false
  }
}

async function remove() {
  busy.value = true
  try {
    await api.delete(`/users/${props.row.id}/photo`)
    url.value = null
    emit('changed')
  } catch (e) {
    ui.error(errMsg(e))
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <button
    type="button" class="btn-ghost btn-sm btn-icon overflow-hidden" :title="t('user.photo')" data-user-photo
    @click.stop="open = true"
  >
    <img v-if="url" :src="url" alt="" class="h-7 w-7 rounded-full object-cover">
    <Camera v-else :size="15" />
  </button>

  <BaseModal v-model="open" size="sm" :title="t('user.photo')" :subtitle="row.name">
    <div class="flex flex-col items-center gap-4 py-2">
      <div class="h-40 w-32 rounded-md border border-line bg-surface-sunken grid place-items-center overflow-hidden">
        <img v-if="url" :src="url" alt="" class="h-full w-full object-cover">
        <Camera v-else :size="32" class="text-ink-faint" />
      </div>
      <p class="text-[12.5px] text-ink-faint text-center">{{ t('user.photoHint') }}</p>
      <input ref="fileInput" type="file" accept="image/jpeg,image/png,image/webp" class="hidden" @change="onFile">
    </div>
    <template #footer>
      <button v-if="canEdit && url" class="btn-ghost text-crit" :disabled="busy" @click="remove"><Trash2 :size="15" /> {{ t('common.delete') }}</button>
      <span class="flex-1" />
      <button class="btn-ghost" @click="open = false">{{ t('common.cancel') }}</button>
      <button v-if="canEdit" class="btn-primary" :disabled="busy" @click="fileInput?.click()">
        <Upload :size="15" /> {{ busy ? t('common.loading') : t('user.photoUpload') }}
      </button>
    </template>
  </BaseModal>
</template>
