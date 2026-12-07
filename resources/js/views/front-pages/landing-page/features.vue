<script setup lang="ts">
import { computed } from 'vue'
import check from '@images/svg/Check.svg'
import keyboard from '@images/svg/keyboard.svg'
import laptop from '@images/svg/laptop.svg'
import paper from '@images/svg/paper-send.svg'
import rocket from '@images/svg/rocket.svg'
import user from '@images/svg/user.svg'
import { useBranding } from '@/composables/useBranding'

const { displayName, branding } = useBranding()

const featuresData = [
  { title: 'تنظيم العمليات', desc: 'إدارة العملاء والمشاريع والمهام في مكان واحد بوضوح.', icon: laptop },
  { title: 'متابعة الالتزامات', desc: 'تذكيرات ومواعيد لتقليل التأخير وتحسين الالتزام.', icon: rocket },
  { title: 'إدارة المستندات', desc: 'حفظ ومشاركة المستندات بأمان مع صلاحيات واضحة.', icon: paper },
  { title: 'فواتير ومتابعة', desc: 'إصدار الفواتير ومتابعة التحصيل بسهولة.', icon: check },
  { title: 'دعم احترافي', desc: `فريق متخصص لخدمة عملاء ${displayName.value}.`, icon: user },
  { title: 'تقارير ولوحات', desc: 'تقارير ولوحات تحكم لمتابعة الأداء يومياً.', icon: keyboard },
]

const featuresHeadline = computed(() =>
  branding.value.websiteDescription
    ? `كل ما تحتاجه لـ ${displayName.value}`
    : `كل ما تحتاجه لإدارة أعمالك مع ${displayName.value}`,
)
</script>

<template>
  <VContainer id="features">
    <div class="feature-cards">
      <div class="headers d-flex justify-center flex-column align-center mb-12">
        <VChip
          label
          color="primary"
          class="mb-4"
          size="small"
        >
          مزايا النظام
        </VChip>
        <div class="d-flex text-h4 mb-1 align-center flex-wrap justify-center">
          <div class="position-relative me-2">
            <div class="section-title">
              {{ featuresHeadline }}
            </div>
          </div>
        </div>
        <p class="text-body-1 mb-0">
          {{ branding.websiteDescription || 'نظام متكامل لإدارة العملاء والمشاريع والعمليات اليومية.' }}
        </p>
      </div>
      <VRow>
        <VCol
          v-for="(data, index) in featuresData"
          :key="index"
          cols="12"
          md="4"
          sm="6"
        >
          <div class="d-flex flex-column align-center justify-center gap-4 mx-auto">
            <VIcon
              :icon="data.icon"
              size="64"
              color="primary"
            />
            <div class="text-center">
              <h5 class="text-h5 mb-2">
                {{ data.title }}
              </h5>
              <p class="text-body-1 mb-6 max-inline-310">
                {{ data.desc }}
              </p>
            </div>
          </div>
        </VCol>
      </VRow>
    </div>
  </VContainer>
</template>

<style lang="scss" scoped>
.feature-cards {
  margin-block: 3.75rem;
}

.section-title::after {
  position: absolute;
  background: url("@images/front-pages/icons/section-title-icon.png") no-repeat left bottom;
  background-size: contain;
  block-size: 100%;
  content: "";
  inline-size: 120%;
  inset-block-end: 0;
  inset-inline-start: -12%;
}

.section-title {
  font-size: 24px;
  font-weight: 800;
  line-height: 36px;
}

.feature {
  .v-avatar {
    &.v-avatar--variant-outlined {
      border: 2px solid rgba(var(--v-theme-primary), 0.32);

      &:hover {
        background: rgba(var(--v-theme-primary), 0.16);
        cursor: pointer;
      }
    }
  }
}
</style>
