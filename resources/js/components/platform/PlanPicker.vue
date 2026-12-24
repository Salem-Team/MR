<script setup lang="ts">
import { PLANS, type Plan } from './plans'

defineProps<{ errors?: Record<string, string> }>()

const plan = defineModel<Plan>('plan', { required: true })
const months = defineModel<number | null>('months', { required: true })
</script>

<template>
  <div class="plan-picker">
    <VRadioGroup v-model="plan" inline hide-details label="نوع الاشتراك">
      <VRadio v-for="p in PLANS" :key="p.value" :value="p.value" :label="p.title" />
    </VRadioGroup>
    <AppTextField
      v-if="plan === 'custom'"
      v-model.number="months"
      type="number"
      min="1"
      max="120"
      label="عدد الشهور"
      :error-messages="errors?.months"
      class="plan-picker__months"
    />
  </div>
</template>

<style scoped>
.plan-picker { display: grid; gap: 16px; }
.plan-picker__months { max-inline-size: 200px; }
</style>
