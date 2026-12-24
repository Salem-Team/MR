<script setup lang="ts">
import { computed } from 'vue'
import { Head } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import { useDisplay } from 'vuetify'
import { tenantDeniesPath } from '@/utils/tenantModules'

const { t } = useI18n()
const display = useDisplay()
const reportAvatarSize = computed(() => (display.xs.value ? 40 : 48))
const reportIconSize = computed(() => (display.xs.value ? 20 : 24))

const reportCategories = [
  {
    title: 'التقارير المالية',
    icon: 'tabler-currency-dollar',
    color: 'primary',
    reports: [
      {
        title: 'ميزان المراجعة',
        description: 'تقرير شامل لجميع الحسابات وأرصدتها',
        href: '/finance/reports/trial-balance',
        icon: 'tabler-scale',
      },
      {
        title: 'دفتر الأستاذ العام',
        description: 'كشف حركات حساب من دليل الحسابات',
        href: '/finance/reports/general-ledger',
        icon: 'tabler-book',
      },
      {
        title: 'الميزانية العمومية',
        description: 'عرض الأصول والخصوم وحقوق الملكية',
        href: '/finance/reports/balance-sheet',
        icon: 'tabler-file-report',
      },
      {
        title: 'قائمة الدخل',
        description: 'الإيرادات والمصروفات وصافي الربح',
        href: '/finance/reports/income-statement',
        icon: 'tabler-chart-line',
      },
      {
        title: 'التدفق النقدي',
        description: 'تدفقات النقد من الأنشطة التشغيلية والاستثمارية والتمويلية',
        href: '/finance/reports/cash-flow',
        icon: 'tabler-cash',
      },
      {
        title: 'الذمم المدينة',
        description: 'تقرير الفواتير المستحقة من العملاء',
        href: '/finance/reports/accounts-receivable',
        icon: 'tabler-arrow-down-left',
      },
      {
        title: 'الذمم الدائنة',
        description: 'تقرير الفواتير المستحقة للموردين',
        href: '/finance/reports/accounts-payable',
        icon: 'tabler-arrow-up-right',
      },
      {
        title: 'تقرير المصروفات',
        description: 'تحليل تفصيلي للمصروفات',
        href: '/finance/reports/expense-report',
        icon: 'tabler-receipt',
      },
      {
        title: 'ربحية المشاريع',
        description: 'تحليل الربحية لكل مشروع',
        href: '/finance/reports/project-profitability',
        icon: 'tabler-chart-pie',
      },
      {
        title: 'تقرير مخصص',
        description: 'إنشاء تقرير مخصص حسب احتياجاتك',
        href: '/finance/reports/custom',
        icon: 'tabler-settings',
      },
      {
        title: 'ملخص مالي شامل',
        description: 'نظرة شاملة على الوضع المالي',
        href: '/reports/finance/financial-summary',
        icon: 'tabler-dashboard',
      },
    ],
  },
  {
    title: 'تقارير الموارد البشرية',
    icon: 'tabler-users',
    color: 'success',
    reports: [
      {
        title: 'ملخص الموظفين',
        description: 'إحصائيات شاملة عن الموظفين',
        href: '/reports/hr/employee-summary',
        icon: 'tabler-user-check',
      },
      {
        title: 'تقرير الرواتب',
        description: 'تفاصيل الرواتب والمستحقات',
        href: '/reports/hr/salary',
        icon: 'tabler-wallet',
      },
      {
        title: 'تقرير الحضور',
        description: 'تحليل الحضور والغياب',
        href: '/reports/hr/attendance',
        icon: 'tabler-calendar-check',
      },
      {
        title: 'تقرير الإجازات',
        description: 'تفاصيل الإجازات المستخدمة والمتبقية',
        href: '/reports/hr/leaves',
        icon: 'tabler-calendar-off',
      },
    ],
  },
  {
    title: 'تقارير المشاريع',
    icon: 'tabler-folder',
    color: 'info',
    reports: [
      {
        title: 'أداء المشاريع',
        description: 'تحليل أداء المشاريع والربحية',
        href: '/reports/projects/performance',
        icon: 'tabler-chart-bar',
      },
      {
        title: 'تقرير المهام',
        description: 'حالة المهام والتقدم',
        href: '/reports/projects/tasks',
        icon: 'tabler-checklist',
      },
    ],
  },
  {
    title: 'تقارير المخزون',
    icon: 'tabler-package',
    color: 'warning',
    reports: [
      {
        title: 'ملخص المخزون',
        description: 'نظرة شاملة على المخزون والأصول',
        href: '/reports/inventory/summary',
        icon: 'tabler-box',
      },
      {
        title: 'استخدام الأصول',
        description: 'تحليل استخدام الأصول وتوزيعها',
        href: '/reports/inventory/asset-utilization',
        icon: 'tabler-device-desktop',
      },
    ],
  },
  {
    title: 'تقارير الفروع والعهد',
    icon: 'tabler-building',
    color: 'error',
    reports: [
      {
        title: 'أداء الفروع',
        description: 'تحليل أداء الفروع والموظفين',
        href: '/reports/branches/performance',
        icon: 'tabler-building-store',
      },
      {
        title: 'تقرير العهد المالية',
        description: 'تفاصيل العهد المالية والمصروفات',
        href: '/reports/custodies/report',
        icon: 'tabler-wallet',
      },
    ],
  },
].map(c => ({ ...c, reports: c.reports.filter(r => !tenantDeniesPath(r.href)) })).filter(c => c.reports.length)
</script>

<template>
  <Head :title="t('Reports')" />

  <div class="index-page-layout reports-hub-page reports-page-layout" dir="rtl">
    <VRow>
      <VCol cols="12">
        <VCard>
          <VCardTitle class="ds-section-title text-h5 mb-4">
            تقارير
          </VCardTitle>
          <VDivider />
          <VCardText>
            <div class="d-flex flex-column gap-6">
              <div
                v-for="category in reportCategories"
                :key="category.title"
              >
                <div class="d-flex align-center gap-3 mb-4">
                  <VAvatar
                    :color="category.color"
                    size="40"
                  >
                    <VIcon
                      :icon="category.icon"
                      size="24"
                    />
                  </VAvatar>
                  <h3 class="text-h6">
                    {{ category.title }}
                  </h3>
                </div>
                <VRow>
                  <VCol
                    v-for="report in category.reports"
                    :key="report.title"
                    cols="12"
                    sm="6"
                    lg="4"
                  >
                    <VCard
                      variant="outlined"
                      class="h-100 cursor-pointer reports-report-card"
                      role="link"
                      tabindex="0"
                      @click="$inertia.visit(report.href)"
                      @keydown.enter.space.prevent="$inertia.visit(report.href)"
                    >
                      <VCardText class="pa-4 pa-sm-5">
                        <div class="d-flex align-start gap-3">
                          <VAvatar
                            :color="category.color"
                            variant="tonal"
                            :size="reportAvatarSize"
                          >
                            <VIcon
                              :icon="report.icon"
                              :size="reportIconSize"
                            />
                          </VAvatar>
                          <div class="flex-grow-1 min-width-0">
                            <h4 class="text-subtitle-1 text-sm-h6 font-weight-bold mb-1 text-truncate">
                              {{ report.title }}
                            </h4>
                            <p class="text-body-2 text-medium-emphasis mb-0 reports-report-desc">
                              {{ report.description }}
                            </p>
                          </div>
                          <VIcon
                            icon="tabler-chevron-left"
                            size="20"
                            class="text-medium-emphasis"
                          />
                        </div>
                      </VCardText>
                    </VCard>
                  </VCol>
                </VRow>
              </div>
            </div>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>
  </div>
</template>

<style scoped>
.reports-hub-page {
  padding-inline: 12px;
  box-sizing: border-box;
  min-width: 0;
}

@media (min-width: 600px) {
  .reports-hub-page {
    padding-inline: 0;
  }
}

@media (max-width: 599px) {
  .reports-report-desc {
    display: -webkit-box;
    -webkit-line-clamp: 3;
    -webkit-box-orient: vertical;
    overflow: hidden;
  }
}

.cursor-pointer {
  cursor: pointer;
  transition: transform 0.2s ease, box-shadow 0.2s ease;
}

.reports-report-card:active {
  transform: scale(0.99);
}

.cursor-pointer:hover {
  transform: translateY(-2px);
  box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
}
</style>
