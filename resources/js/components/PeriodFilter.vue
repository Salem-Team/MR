<script setup lang="ts">
// اختيار فترة التقرير داخل رأس الصفحة
import { ref, watch } from 'vue'

const props = defineProps<{ from?: string | null; to?: string | null }>()
const emit = defineEmits<{ apply: [from: string, to: string] }>()

const start = ref(props.from || '')
const end = ref(props.to || '')

watch(() => [props.from, props.to], () => {
  start.value = props.from || ''
  end.value = props.to || ''
})

function reset() {
  start.value = ''
  end.value = ''
  emit('apply', '', '')
}
</script>

<template>
  <form class="period-filter" @submit.prevent="emit('apply', start || '', end || '')">
    <label>من <input v-model="start" type="date" :max="end || undefined"></label>
    <label>إلى <input v-model="end" type="date" :min="start || undefined"></label>
    <VBtn type="submit" class="header-btn" variant="tonal" color="white">عرض</VBtn>
    <VBtn v-if="from || to" class="header-btn" variant="text" color="white" icon="tabler-x" size="small" aria-label="إلغاء الفترة" @click="reset" />
  </form>
</template>

<style scoped lang="scss">
.period-filter {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.5rem;
  color: #fff;

  label {
    display: flex;
    align-items: center;
    gap: 0.4rem;
  }

  input {
    min-height: 2.75rem;
    padding: 0 0.6rem;
    border: 1px solid rgba(255, 255, 255, 0.28);
    border-radius: 8px;
    background: rgba(255, 255, 255, 0.14);
    color: #fff;
    color-scheme: dark;
    font: inherit;
  }
}
</style>
