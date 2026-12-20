<script setup lang="ts">
import { router } from '@inertiajs/vue3'
import { ref } from 'vue'

// زر "استيراد Excel" واحد: القائمة تحتوي اختيار الملف وتنزيل النموذج. أي صف خاطئ يلغي الاستيراد كله ويُعرض رقم الصف.
defineOptions({ inheritAttrs: false })

const props = defineProps<{ url: string; templateUrl: string }>()

const fileInput = ref<HTMLInputElement | null>(null)
const errors = ref('')
const dialog = ref(false)

const pick = (e: Event) => {
  const file = (e.target as HTMLInputElement).files?.[0]
  if (!file) return
  router.post(props.url, { file }, {
    forceFormData: true,
    preserveScroll: true,
    onError: (err) => { errors.value = Object.values(err)[0] as string; dialog.value = true },
    onFinish: () => { if (fileInput.value) fileInput.value.value = '' },
  })
}
</script>

<template>
  <VBtn variant="tonal" v-bind="$attrs" prepend-icon="tabler-file-import" append-icon="tabler-chevron-down">
    استيراد Excel
    <VMenu activator="parent">
      <VList density="compact">
        <VListItem prepend-icon="tabler-upload" title="اختيار ملف للاستيراد" @click="fileInput?.click()" />
        <VListItem prepend-icon="tabler-download" title="تنزيل نموذج الاستيراد" :href="templateUrl" />
      </VList>
    </VMenu>
  </VBtn>
  <input ref="fileInput" type="file" accept=".xlsx,.xls,.csv" hidden @change="pick">
  <VDialog v-model="dialog" max-width="560">
    <VCard title="تعذر الاستيراد">
      <VCardText style="white-space: pre-line">{{ errors }}</VCardText>
      <VCardActions>
        <VSpacer />
        <VBtn @click="dialog = false">إغلاق</VBtn>
      </VCardActions>
    </VCard>
  </VDialog>
</template>
