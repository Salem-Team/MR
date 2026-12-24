<script setup lang="ts">
import { computed } from 'vue'

defineOptions({ name: 'ClientPortalCredentialsCard' })

/**
 * بطاقة موحّدة لعرض بريد/كلمة مرور بوابة العميل — صفحة العرض والتعديل.
 */
const props = withDefaults(
  defineProps<{
    email: string
    /** يوجد مستخدم دور «عميل» بنفس بريد العميل */
    portalLinked: boolean
    /** يمكن جلب/نسخ كلمة المرور من العمود المشفر */
    hasRecoverablePassword: boolean
    /** النص المعروض لكلمة المرور (مثلاً **** أو النص بعد الإظهار) */
    passwordDisplay: string
    loading?: boolean
    /** تم إظهار كلمة المرور (لأيقونة العين) */
    passwordRevealed?: boolean
    /** primary = نمط النماذج؛ profile = تدرّج دافئ لصفحة البروفايل */
    visual?: 'primary' | 'profile'
  }>(),
  {
    loading: false,
    passwordRevealed: false,
    visual: 'profile',
  },
)

/** عميل بلا بريد يدخل برقم هاتفه */
const loginLabel = computed(() => props.email.includes('@') ? 'البريد' : 'رقم الهاتف')

const emit = defineEmits<{
  copyEmail: []
  copyPassword: []
  toggleReveal: []
  copyAll: []
  copyEmailOnly: []
}>()

/** زر التذييل عندما لا يتوفر «نسخ البريد + كلمة المرور» معاً */
function onFooterPrimary() {
  emit('copyEmailOnly')
}
</script>

<template>
  <div
    class="portal-creds-card"
    :class="[`portal-creds-card--${visual}`]"
    role="region"
    aria-labelledby="portal-creds-card-title"
  >
    <div class="portal-creds-card__accent" aria-hidden="true" />
    <div class="portal-creds-card__body">
      <header class="portal-creds-card__head">
        <div class="portal-creds-card__icon" aria-hidden="true">
          <VIcon icon="tabler-shield-lock" size="26" />
        </div>
        <div class="portal-creds-card__head-text">
          <h2 id="portal-creds-card-title" class="portal-creds-card__title">
            بيانات دخول البوابة
          </h2>
          <span class="portal-creds-card__badge">حساس — للنسخ الآمن</span>
        </div>
      </header>

      <div v-if="$slots.intro" class="portal-creds-card__slot-intro">
        <slot name="intro" />
      </div>

      <div class="portal-creds-card__rows">
        <div class="portal-creds-card__row">
          <span class="portal-creds-card__label">{{ loginLabel }}</span>
          <div class="portal-creds-card__value-wrap">
            <code class="portal-creds-card__value" dir="ltr">{{ email }}</code>
          </div>
          <VBtn
            class="portal-creds-card__btn text-none"
            size="small"
            variant="flat"
            color="primary"
            prepend-icon="tabler-copy"
            @click="emit('copyEmail')"
          >
            نسخ
          </VBtn>
        </div>

        <div
          v-if="!portalLinked"
          class="portal-creds-card__notice portal-creds-card__notice--muted"
        >
          <VIcon icon="tabler-user-off" size="20" class="portal-creds-card__notice-icon" />
          <span>لا يوجد حساب بوابة مرتبطاً بهذا البريد حالياً.</span>
        </div>

        <template v-else-if="hasRecoverablePassword">
          <div class="portal-creds-card__row portal-creds-card__row--stack-sm">
            <span class="portal-creds-card__label">كلمة المرور</span>
            <div class="portal-creds-card__pwd-block">
              <code
                class="portal-creds-card__value portal-creds-card__value--pwd user-select-all"
                :class="{ 'portal-creds-card__value--plain': passwordRevealed }"
                dir="ltr"
              >{{ passwordDisplay }}</code>
              <div class="portal-creds-card__pwd-actions">
                <VTooltip location="top" text="إظهار / إخفاء">
                  <template #activator="{ props: tipProps }">
                    <VBtn
                      v-bind="tipProps"
                      icon
                      size="small"
                      variant="tonal"
                      color="secondary"
                      class="portal-creds-card__icon-btn"
                      :loading="loading"
                      :aria-pressed="passwordRevealed"
                      aria-label="إظهار أو إخفاء كلمة المرور"
                      @click="emit('toggleReveal')"
                    >
                      <VIcon :icon="passwordRevealed ? 'tabler-eye-off' : 'tabler-eye'" size="20" />
                    </VBtn>
                  </template>
                </VTooltip>
                <VBtn
                  class="text-none"
                  size="small"
                  variant="tonal"
                  color="primary"
                  prepend-icon="tabler-copy"
                  :loading="loading"
                  @click="emit('copyPassword')"
                >
                  نسخ كلمة المرور
                </VBtn>
              </div>
            </div>
          </div>
        </template>

        <div
          v-else
          class="portal-creds-card__notice"
        >
          <VIcon icon="tabler-info-circle" size="20" class="portal-creds-card__notice-icon" />
          <span>
            لا توجد كلمة مرور محفوظة للنسخ من النظام. عيّن كلمة جديدة من
            <strong class="font-weight-medium">تعديل العميل</strong>.
          </span>
        </div>
      </div>

      <footer class="portal-creds-card__footer">
        <VBtn
          v-if="portalLinked && hasRecoverablePassword"
          block
          size="default"
          color="primary"
          variant="flat"
          class="portal-creds-card__footer-btn text-none"
          prepend-icon="tabler-copy"
          :loading="loading"
          @click="emit('copyAll')"
        >
          نسخ {{ loginLabel }} وكلمة المرور
        </VBtn>
        <VBtn
          v-else
          block
          size="default"
          :color="visual === 'profile' ? 'secondary' : 'primary'"
          variant="tonal"
          class="portal-creds-card__footer-btn text-none"
          prepend-icon="tabler-copy"
          @click="onFooterPrimary()"
        >
          {{ portalLinked ? `نسخ ${loginLabel} فقط` : 'نسخ بريد العميل' }}
        </VBtn>
      </footer>
    </div>
  </div>
</template>

<style scoped>
.portal-creds-card {
  position: relative;
  border-radius: 18px;
  margin-bottom: 1.25rem;
  overflow: hidden;
  border: 1px solid rgba(var(--v-border-color), 0.28);
  box-shadow:
    0 4px 6px -1px rgba(0, 0, 0, 0.06),
    0 12px 28px -8px rgba(0, 0, 0, 0.12);
}

.portal-creds-card--profile {
  background: linear-gradient(
    145deg,
    rgba(var(--v-theme-surface), 1) 0%,
    rgba(var(--v-theme-surface), 0.97) 40%,
    rgba(var(--v-theme-primary), 0.07) 100%
  );
}

.portal-creds-card--primary {
  background: linear-gradient(
    145deg,
    rgba(var(--v-theme-surface), 1),
    rgba(var(--v-theme-primary), 0.04)
  );
}

.portal-creds-card__accent {
  position: absolute;
  inset-inline-start: 0;
  top: 0;
  bottom: 0;
  width: 4px;
  border-radius: 18px 0 0 18px;
  background: linear-gradient(
    180deg,
    rgb(var(--v-theme-primary)),
    rgba(var(--v-theme-primary), 0.45)
  );
}

[dir='rtl'] .portal-creds-card__accent {
  inset-inline-start: auto;
  inset-inline-end: 0;
  border-radius: 0 18px 18px 0;
}

.portal-creds-card__body {
  padding: 1.25rem 1.35rem 1.15rem;
  padding-inline-start: 1.5rem;
}

[dir='rtl'] .portal-creds-card__body {
  padding-inline-start: 1.35rem;
  padding-inline-end: 1.5rem;
}

.portal-creds-card__head {
  display: flex;
  align-items: flex-start;
  gap: 0.875rem;
  margin-bottom: 0.75rem;
}

.portal-creds-card__icon {
  flex-shrink: 0;
  width: 48px;
  height: 48px;
  border-radius: 14px;
  display: flex;
  align-items: center;
  justify-content: center;
  color: rgb(var(--v-theme-primary));
  background: rgba(var(--v-theme-primary), 0.12);
  border: 1px solid rgba(var(--v-theme-primary), 0.2);
}

.portal-creds-card__head-text {
  min-width: 0;
  flex: 1;
}

.portal-creds-card__title {
  margin: 0;
  font-size: 1.0625rem;
  font-weight: 700;
  line-height: 1.35;
  letter-spacing: -0.01em;
  color: rgb(var(--v-theme-on-surface));
}

.portal-creds-card__badge {
  display: inline-block;
  margin-top: 0.35rem;
  padding: 0.15rem 0.5rem;
  font-size: 0.6875rem;
  font-weight: 600;
  text-transform: uppercase;
  letter-spacing: 0.04em;
  border-radius: 6px;
  color: rgba(var(--v-theme-on-surface), 0.75);
  background: rgba(var(--v-theme-on-surface), 0.06);
  border: 1px solid rgba(var(--v-theme-on-surface), 0.08);
}

.portal-creds-card__slot-intro :deep(p),
.portal-creds-card__slot-intro {
  margin: 0 0 1rem;
  font-size: 0.8125rem;
  line-height: 1.55;
  color: rgba(var(--v-theme-on-surface), 0.78);
}

.portal-creds-card__rows {
  display: flex;
  flex-direction: column;
  gap: 0.75rem;
}

.portal-creds-card__row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.5rem 0.75rem;
  padding: 0.65rem 0.85rem;
  border-radius: 12px;
  background: rgba(var(--v-theme-on-surface), 0.035);
  border: 1px solid rgba(var(--v-theme-on-surface), 0.06);
}

.portal-creds-card__row--stack-sm {
  align-items: flex-start;
}

.portal-creds-card__label {
  flex: 0 0 5.5rem;
  font-size: 0.8125rem;
  font-weight: 600;
  color: rgba(var(--v-theme-on-surface), 0.62);
}

.portal-creds-card__value-wrap {
  flex: 1 1 10rem;
  min-width: 0;
}

.portal-creds-card__value {
  display: block;
  padding: 0.35rem 0.55rem;
  border-radius: 8px;
  font-size: 0.8125rem;
  line-height: 1.45;
  word-break: break-all;
  background: rgba(var(--v-theme-on-surface), 0.06);
  border: 1px solid rgba(var(--v-theme-on-surface), 0.07);
  color: rgba(var(--v-theme-on-surface), 0.92);
}

.portal-creds-card__value--pwd {
  letter-spacing: 0.12em;
}

.portal-creds-card__value--plain {
  letter-spacing: normal;
}

.portal-creds-card__pwd-block {
  flex: 1 1 100%;
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.5rem;
  min-width: 0;
}

@media (min-width: 600px) {
  .portal-creds-card__pwd-block {
    flex: 1 1 12rem;
  }
}

.portal-creds-card__pwd-actions {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.35rem;
}

.portal-creds-card__btn {
  font-weight: 600;
}

.portal-creds-card__icon-btn {
  flex-shrink: 0;
}

.portal-creds-card__notice {
  display: flex;
  align-items: flex-start;
  gap: 0.5rem;
  padding: 0.65rem 0.85rem;
  border-radius: 12px;
  font-size: 0.8125rem;
  line-height: 1.5;
  color: rgba(var(--v-theme-on-surface), 0.85);
  background: rgba(var(--v-theme-info), 0.08);
  border: 1px solid rgba(var(--v-theme-info), 0.18);
}

.portal-creds-card__notice--muted {
  background: rgba(var(--v-theme-on-surface), 0.04);
  border-color: rgba(var(--v-theme-on-surface), 0.08);
  color: rgba(var(--v-theme-on-surface), 0.72);
}

.portal-creds-card__notice-icon {
  flex-shrink: 0;
  margin-top: 1px;
  opacity: 0.85;
}

.portal-creds-card__footer {
  margin-top: 1rem;
  padding-top: 0.85rem;
  border-top: 1px dashed rgba(var(--v-theme-on-surface), 0.1);
}

.portal-creds-card__footer-btn {
  font-weight: 600;
  border-radius: 12px !important;
}
</style>
