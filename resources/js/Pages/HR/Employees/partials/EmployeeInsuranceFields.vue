<script setup lang="ts">
defineProps<{
  form: any
  medicalPlans: Array<{ id: number; name: string }>
}>()
</script>

<template>
  <VCol cols="12">
    <div class="text-subtitle-1 font-weight-bold">
      التأمينات
    </div>
    <VSwitch
      v-model="form.social_insured"
      label="مؤمَّن عليه اجتماعياً"
      hide-details="auto"
      :error-messages="form.errors.social_insured"
    />
  </VCol>
  <template v-if="form.social_insured">
    <VCol cols="12" md="6">
      <AppTextField
        v-model="form.social_insurance_number"
        label="الرقم التأميني"
        :error-messages="form.errors.social_insurance_number"
      />
    </VCol>
    <VCol cols="12" md="6">
      <AppTextField
        v-model="form.social_insurable_wage"
        label="أجر الاشتراك (الشريحة)"
        type="number"
        step="0.01"
        :error-messages="form.errors.social_insurable_wage"
      />
    </VCol>
    <VCol cols="12" md="6">
      <AppDateTimePicker
        v-model="form.social_insurance_start_date"
        label="تاريخ بدء التأمين الاجتماعي"
        :error-messages="form.errors.social_insurance_start_date"
      />
    </VCol>
  </template>
  <VCol cols="12">
    <VSwitch
      v-model="form.medical_insured"
      label="مؤمَّن عليه طبياً"
      hide-details="auto"
      :error-messages="form.errors.medical_insured"
    />
  </VCol>
  <template v-if="form.medical_insured">
    <VCol cols="12" md="6">
      <AppSelect
        v-model="form.medical_plan_id"
        :items="medicalPlans"
        item-title="name"
        item-value="id"
        label="فئة التأمين الطبي"
        variant="outlined"
        density="comfortable"
        no-data-text="أضف الفئات من إعدادات الموارد البشرية"
        :error-messages="form.errors.medical_plan_id"
      />
    </VCol>
    <VCol cols="12" md="6">
      <AppTextField
        v-model="form.medical_card_number"
        label="رقم البطاقة الطبية"
        :error-messages="form.errors.medical_card_number"
      />
    </VCol>
    <VCol cols="12" md="6">
      <AppDateTimePicker
        v-model="form.medical_insurance_start_date"
        label="تاريخ بدء التأمين الطبي"
        :error-messages="form.errors.medical_insurance_start_date"
      />
    </VCol>
  </template>
</template>
