<script setup lang="ts">
import {
  activityTypeOptions,
  analysisTypeOptions,
  costCenterPolicyOptions,
  statementImpactOptionsFor,
} from '@/utils/accountAttributes'

defineProps<{ form: any }>()
</script>

<template>
  <VCol
    cols="12"
    md="6"
  >
    <AppSelect
      v-model="form.activity_type"
      :items="activityTypeOptions"
      label="نوع النشاط"
      hint="يحدد مكان حركة الحساب في قائمة التدفقات النقدية"
      persistent-hint
      :error-messages="form.errors.activity_type"
    />
  </VCol>
  <VCol
    cols="12"
    md="6"
  >
    <AppSelect
      v-model="form.cost_center_policy"
      :items="costCenterPolicyOptions"
      label="مركز التكلفة"
      :error-messages="form.errors.cost_center_policy"
    />
  </VCol>
  <VCol
    cols="12"
    md="6"
  >
    <AppSelect
      v-model="form.analysis_type"
      :items="analysisTypeOptions"
      label="نوع التحليل"
      :error-messages="form.errors.analysis_type"
    />
  </VCol>
  <VCol
    cols="12"
    md="6"
  >
    <AppSelect
      v-model="form.statement_impact"
      :items="statementImpactOptionsFor(form.account_type)"
      label="أثره على القوائم المالية"
      hint="إيراد أو مصروف أثره «حقوق الملكية» يظهر فيها مباشرة ولا يدخل صافي الربح"
      persistent-hint
      :error-messages="form.errors.statement_impact"
    />
  </VCol>
  <VCol
    cols="12"
    md="6"
  >
    <VCheckbox
      v-model="form.accepts_costs"
      label="يقبل ترحيل التكاليف"
      :error-messages="form.errors.accepts_costs"
    />
  </VCol>
</template>
