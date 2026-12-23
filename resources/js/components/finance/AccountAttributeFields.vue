<script setup lang="ts">
import {
  activityTypeOptions,
  analysisTypeOptions,
  costCenterPolicyOptions,
  statementImpactOptions,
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
      :items="statementImpactOptions"
      label="أثره على القوائم المالية"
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
