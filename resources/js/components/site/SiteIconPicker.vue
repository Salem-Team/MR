<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import {
  SITE_ICON_CATALOG,
  SITE_ICON_CATEGORIES,
  resolveSiteIconTitle,
  type SiteIconOption,
} from '@/constants/siteIconCatalog'

const props = withDefaults(defineProps<{
  modelValue?: string | null
  label?: string
  hint?: string
  disabled?: boolean
  allowEmpty?: boolean
  /** compact: زر يفتح حوار الاختيار */
  compact?: boolean
  defaultIcon?: string
  maxHeight?: string | number
}>(), {
  modelValue: '',
  label: 'اختيار الأيقونة',
  hint: 'اختر أيقونة احترافية كما ستظهر للزائر على الموقع',
  disabled: false,
  allowEmpty: true,
  compact: false,
  defaultIcon: 'tabler-circle-check',
  maxHeight: 320,
})

const emit = defineEmits<{
  'update:modelValue': [value: string]
}>()

const search = ref('')
const category = ref('all')
const dialogOpen = ref(false)

const selected = computed({
  get: () => props.modelValue || '',
  set: (v: string) => emit('update:modelValue', v),
})

const selectedPreview = computed(() => selected.value || props.defaultIcon)
const selectedTitle = computed(() => resolveSiteIconTitle(selected.value))

const filtered = computed(() => {
  const q = search.value.trim().toLowerCase()
  return SITE_ICON_CATALOG.filter((item: SiteIconOption) => {
    if (category.value !== 'all' && item.category !== category.value)
      return false
    if (!q)
      return true
    const hay = `${item.title} ${item.value} ${item.keywords || ''}`.toLowerCase()
    return hay.includes(q) || item.value.replace('tabler-', '').includes(q)
  })
})

function pick(value: string) {
  if (props.disabled)
    return
  selected.value = value
  if (props.compact)
    dialogOpen.value = false
}

function clearIcon() {
  if (props.disabled || !props.allowEmpty)
    return
  selected.value = ''
  if (props.compact)
    dialogOpen.value = false
}

watch(dialogOpen, open => {
  if (open) {
    search.value = ''
    category.value = 'all'
  }
})
</script>

<template>
  <div class="sip" :class="{ 'sip--compact': compact, 'sip--disabled': disabled }">
    <!-- Compact trigger -->
    <template v-if="compact">
      <button
        type="button"
        class="sip__trigger"
        :disabled="disabled"
        @click="dialogOpen = true"
      >
        <span class="sip__trigger-icon" aria-hidden="true">
          <VIcon :icon="selectedPreview" size="22" />
        </span>
        <span class="sip__trigger-meta">
          <span class="sip__trigger-label">{{ label }}</span>
          <span class="sip__trigger-value">{{ selectedTitle }}</span>
        </span>
        <VIcon icon="tabler-chevron-down" size="18" class="sip__trigger-chevron" />
      </button>
    </template>

    <!-- Inline panel -->
    <template v-else>
      <div class="sip__panel">
        <div class="sip__head">
          <div class="sip__head-text">
            <h3 class="sip__title">
              {{ label }}
            </h3>
            <p v-if="hint" class="sip__hint">
              {{ hint }}
            </p>
          </div>
          <div class="sip__selected">
            <span class="sip__selected-tile" aria-hidden="true">
              <VIcon :icon="selectedPreview" size="28" />
            </span>
            <div class="sip__selected-meta">
              <span class="sip__selected-title">{{ selectedTitle }}</span>
              <span class="sip__selected-code" dir="ltr">{{ selected || '—' }}</span>
            </div>
          </div>
        </div>

        <div class="sip__toolbar">
          <AppTextField
            v-model="search"
            density="comfortable"
            hide-details
            placeholder="ابحث بالعربية أو الإنجليزية…"
            prepend-inner-icon="tabler-search"
            :disabled="disabled"
            class="sip__search"
          />
          <VBtn
            v-if="allowEmpty && selected"
            variant="tonal"
            color="secondary"
            size="small"
            :disabled="disabled"
            @click="clearIcon"
          >
            مسح
          </VBtn>
        </div>

        <div class="sip__cats" role="tablist" aria-label="تصنيفات الأيقونات">
          <button
            v-for="cat in SITE_ICON_CATEGORIES"
            :key="cat.value"
            type="button"
            class="sip__cat"
            :class="{ 'sip__cat--active': category === cat.value }"
            :disabled="disabled"
            @click="category = cat.value"
          >
            <VIcon :icon="cat.icon" size="16" />
            <span>{{ cat.title }}</span>
          </button>
        </div>

        <div class="sip__grid" :style="{ maxHeight: typeof maxHeight === 'number' ? `${maxHeight}px` : maxHeight }">
          <button
            v-for="item in filtered"
            :key="item.value"
            type="button"
            class="sip__tile"
            :class="{ 'sip__tile--active': selected === item.value }"
            :disabled="disabled"
            :title="item.title"
            @click="pick(item.value)"
          >
            <span class="sip__tile-icon">
              <VIcon :icon="item.value" size="24" />
            </span>
            <span class="sip__tile-title">{{ item.title }}</span>
          </button>
          <div v-if="filtered.length === 0" class="sip__empty">
            لا توجد أيقونات مطابقة لبحثك
          </div>
        </div>
      </div>
    </template>

    <!-- Dialog for compact mode -->
    <VDialog v-model="dialogOpen" max-width="720" scrollable>
      <VCard class="sip-dialog" dir="rtl">
        <VCardTitle class="d-flex align-center justify-space-between flex-wrap gap-2">
          <span class="text-h6 font-weight-bold">{{ label }}</span>
          <VBtn icon variant="text" @click="dialogOpen = false">
            <VIcon icon="tabler-x" />
          </VBtn>
        </VCardTitle>
        <VDivider />
        <VCardText class="pa-4">
          <div class="sip__selected sip__selected--dialog mb-4">
            <span class="sip__selected-tile sip__selected-tile--lg" aria-hidden="true">
              <VIcon :icon="selectedPreview" size="34" />
            </span>
            <div class="sip__selected-meta">
              <span class="sip__selected-title">{{ selectedTitle }}</span>
              <span class="sip__selected-code" dir="ltr">{{ selected || '—' }}</span>
            </div>
            <VBtn
              v-if="allowEmpty && selected"
              variant="tonal"
              color="secondary"
              size="small"
              class="ms-auto"
              @click="clearIcon"
            >
              مسح الاختيار
            </VBtn>
          </div>

          <AppTextField
            v-model="search"
            density="comfortable"
            hide-details
            placeholder="ابحث بالعربية أو الإنجليزية…"
            prepend-inner-icon="tabler-search"
            class="mb-3"
          />

          <div class="sip__cats mb-3">
            <button
              v-for="cat in SITE_ICON_CATEGORIES"
              :key="cat.value"
              type="button"
              class="sip__cat"
              :class="{ 'sip__cat--active': category === cat.value }"
              @click="category = cat.value"
            >
              <VIcon :icon="cat.icon" size="16" />
              <span>{{ cat.title }}</span>
            </button>
          </div>

          <div class="sip__grid sip__grid--dialog">
            <button
              v-for="item in filtered"
              :key="item.value"
              type="button"
              class="sip__tile"
              :class="{ 'sip__tile--active': selected === item.value }"
              @click="pick(item.value)"
            >
              <span class="sip__tile-icon">
                <VIcon :icon="item.value" size="24" />
              </span>
              <span class="sip__tile-title">{{ item.title }}</span>
            </button>
            <div v-if="filtered.length === 0" class="sip__empty">
              لا توجد أيقونات مطابقة لبحثك
            </div>
          </div>
        </VCardText>
        <VDivider />
        <VCardActions class="pa-4">
          <VSpacer />
          <VBtn color="primary" @click="dialogOpen = false">
            تم
          </VBtn>
        </VCardActions>
      </VCard>
    </VDialog>
  </div>
</template>

<style scoped lang="scss">
.sip {
  width: 100%;
}

.sip--disabled {
  opacity: 0.65;
  pointer-events: none;
}

.sip__panel {
  border: 1px solid rgba(var(--brand-primary-rgb), 0.16);
  border-radius: 18px;
  padding: 1.1rem 1.15rem 1.15rem;
  background:
    linear-gradient(165deg, rgba(var(--brand-primary-rgb), 0.05), rgba(var(--brand-secondary-rgb), 0.03)),
    rgba(var(--v-theme-surface), 0.96);
  box-shadow: 0 10px 28px rgba(var(--brand-secondary-rgb), 0.05);
}

.sip__head {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 1rem;
  flex-wrap: wrap;
  margin-bottom: 1rem;
}

.sip__title {
  margin: 0 0 0.25rem;
  font-size: 1rem;
  font-weight: 800;
  color: rgba(var(--v-theme-on-surface), 0.92);
}

.sip__hint {
  margin: 0;
  font-size: 0.8125rem;
  color: rgba(var(--v-theme-on-surface), 0.55);
  line-height: 1.5;
}

.sip__selected {
  display: flex;
  align-items: center;
  gap: 0.75rem;
  min-width: 0;
}

.sip__selected--dialog {
  padding: 0.85rem 1rem;
  border-radius: 14px;
  background: rgba(var(--brand-primary-rgb), 0.06);
  border: 1px solid rgba(var(--brand-primary-rgb), 0.12);
}

.sip__selected-tile {
  width: 52px;
  height: 52px;
  border-radius: 14px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
  color: var(--brand-primary);
  background: linear-gradient(145deg, rgba(var(--brand-primary-rgb), 0.16), rgba(var(--brand-secondary-rgb), 0.1));
  border: 1px solid rgba(var(--brand-primary-rgb), 0.18);
  box-shadow: 0 8px 18px rgba(var(--brand-secondary-rgb), 0.08);

  &--lg {
    width: 64px;
    height: 64px;
    border-radius: 16px;
  }
}

.sip__selected-meta {
  display: flex;
  flex-direction: column;
  min-width: 0;
}

.sip__selected-title {
  font-weight: 700;
  font-size: 0.9375rem;
  color: rgba(var(--v-theme-on-surface), 0.9);
}

.sip__selected-code {
  font-size: 0.75rem;
  color: rgba(var(--v-theme-on-surface), 0.45);
  font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
}

.sip__toolbar {
  display: flex;
  align-items: center;
  gap: 0.65rem;
  margin-bottom: 0.75rem;
}

.sip__search {
  flex: 1;
  min-width: 0;
}

.sip__cats {
  display: flex;
  flex-wrap: wrap;
  gap: 0.4rem;
  margin-bottom: 0.85rem;
}

.sip__cat {
  display: inline-flex;
  align-items: center;
  gap: 0.35rem;
  border: 1px solid rgba(var(--brand-secondary-rgb), 0.1);
  background: #fff;
  color: rgba(var(--brand-secondary-rgb), 0.72);
  border-radius: 999px;
  padding: 0.35rem 0.7rem;
  font-size: 0.75rem;
  font-weight: 700;
  cursor: pointer;
  transition: all 0.2s ease;

  &:hover {
    border-color: rgba(var(--brand-primary-rgb), 0.35);
    color: var(--brand-secondary);
  }

  &--active {
    background: linear-gradient(135deg, var(--brand-secondary), var(--brand-primary));
    border-color: transparent;
    color: #fff;
    box-shadow: 0 8px 18px rgba(var(--brand-primary-rgb), 0.28);
  }
}

.sip__grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(108px, 1fr));
  gap: 0.55rem;
  overflow: auto;
  padding: 2px;
  -webkit-overflow-scrolling: touch;

  &--dialog {
    max-height: 360px;
  }
}

.sip__tile {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 0.45rem;
  padding: 0.75rem 0.45rem 0.65rem;
  border-radius: 14px;
  border: 1px solid rgba(var(--brand-secondary-rgb), 0.08);
  background: rgba(255, 255, 255, 0.92);
  cursor: pointer;
  transition: transform 0.2s ease, box-shadow 0.2s ease, border-color 0.2s ease;
  text-align: center;
  min-height: 88px;

  &:hover {
    transform: translateY(-2px);
    border-color: rgba(var(--brand-primary-rgb), 0.35);
    box-shadow: 0 10px 22px rgba(var(--brand-secondary-rgb), 0.08);
  }

  &--active {
    border-color: rgba(var(--brand-primary-rgb), 0.55);
    background: linear-gradient(160deg, rgba(var(--brand-primary-rgb), 0.12), rgba(var(--brand-secondary-rgb), 0.06));
    box-shadow: 0 12px 24px rgba(var(--brand-primary-rgb), 0.14);

    .sip__tile-icon {
      color: var(--brand-primary);
      background: rgba(var(--brand-primary-rgb), 0.14);
    }
  }
}

.sip__tile-icon {
  width: 42px;
  height: 42px;
  border-radius: 12px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  color: var(--brand-secondary);
  background: rgba(var(--brand-secondary-rgb), 0.06);
}

.sip__tile-title {
  font-size: 0.72rem;
  font-weight: 700;
  line-height: 1.3;
  color: rgba(var(--brand-secondary-rgb), 0.82);
}

.sip__empty {
  grid-column: 1 / -1;
  text-align: center;
  padding: 1.5rem;
  color: rgba(var(--v-theme-on-surface), 0.5);
  font-size: 0.875rem;
}

.sip__trigger {
  width: 100%;
  display: flex;
  align-items: center;
  gap: 0.7rem;
  padding: 0.55rem 0.7rem;
  border-radius: 14px;
  border: 1px solid rgba(var(--brand-primary-rgb), 0.18);
  background: linear-gradient(145deg, rgba(var(--brand-primary-rgb), 0.06), rgba(255, 255, 255, 0.95));
  cursor: pointer;
  text-align: start;
  transition: border-color 0.2s ease, box-shadow 0.2s ease;

  &:hover:not(:disabled) {
    border-color: rgba(var(--brand-primary-rgb), 0.4);
    box-shadow: 0 8px 20px rgba(var(--brand-secondary-rgb), 0.08);
  }
}

.sip__trigger-icon {
  width: 42px;
  height: 42px;
  border-radius: 12px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  color: var(--brand-primary);
  background: rgba(var(--brand-primary-rgb), 0.12);
  flex-shrink: 0;
}

.sip__trigger-meta {
  display: flex;
  flex-direction: column;
  min-width: 0;
  flex: 1;
}

.sip__trigger-label {
  font-size: 0.7rem;
  font-weight: 600;
  color: rgba(var(--v-theme-on-surface), 0.5);
}

.sip__trigger-value {
  font-size: 0.875rem;
  font-weight: 700;
  color: rgba(var(--v-theme-on-surface), 0.9);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.sip__trigger-chevron {
  color: rgba(var(--v-theme-on-surface), 0.4);
  flex-shrink: 0;
}

.sip-dialog {
  border-radius: 18px !important;
  overflow: hidden;
}

@media (max-width: 600px) {
  .sip__grid {
    grid-template-columns: repeat(3, minmax(0, 1fr));
  }
}
</style>
