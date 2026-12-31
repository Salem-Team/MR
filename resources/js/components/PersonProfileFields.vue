<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { GENDERS, MARITAL_STATUSES, ageFrom, toOptions } from '@/utils/personProfile'

// form is an Inertia useForm object shared with the parent
const props = defineProps<{ form: any }>()
const { t } = useI18n()
const age = computed(() => ageFrom(props.form.date_of_birth))
</script>

<template>
  <VCol cols="12" md="6">
    <AppDateTimePicker
      v-model="form.date_of_birth"
      :label="`${t('hr.employees.birthDate')} *`"
      :hint="age === null ? '' : `العمر: ${age} سنة`"
      persistent-hint
      prepend-inner-icon="tabler-cake"
      :error-messages="form.errors.date_of_birth"
    />
  </VCol>
  <VCol cols="12" md="6">
    <AppTextField
      v-model="form.experience_years"
      label="سنوات الخبرة *"
      type="number"
      min="0"
      max="60"
      variant="outlined"
      density="comfortable"
      :error-messages="form.errors.experience_years"
      prepend-inner-icon="tabler-briefcase"
    />
  </VCol>
  <VCol cols="12" md="6">
    <AppSelect
      v-model="form.marital_status"
      :items="toOptions(MARITAL_STATUSES)"
      label="الحالة الاجتماعية *"
      variant="outlined"
      density="comfortable"
      :error-messages="form.errors.marital_status"
      prepend-inner-icon="tabler-heart"
    />
  </VCol>
  <VCol cols="12" md="6">
    <AppSelect
      v-model="form.gender"
      :items="toOptions(GENDERS)"
      label="النوع *"
      variant="outlined"
      density="comfortable"
      :error-messages="form.errors.gender"
      prepend-inner-icon="tabler-gender-bigender"
    />
  </VCol>
</template>
