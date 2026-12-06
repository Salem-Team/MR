<script setup lang="ts">
import { computed } from 'vue'
import { branchColorVars } from '@/utils/branchColors'

/**
 * شارة فرع موحّدة على مستوى النظام — لون ثابت لكل فرع يُشتق من معرّفه،
 * بدرجتين (لايت/دارك) للقراءة المثالية في الثيمين.
 */
const props = withDefaults(defineProps<{
  /** كائن الفرع كما يصل من الباكند */
  branch?: { id?: number | null; name?: string | null } | null
  /** بديل: معرّف واسم مباشرة */
  branchId?: number | null
  name?: string | null
  /** نسخة مصغّرة للاستخدام داخل الصفوف الكثيفة */
  sm?: boolean
  /** نص يظهر عند غياب الفرع (افتراضي: شرطة) */
  fallback?: string
}>(), {
  branch: null,
  branchId: null,
  name: null,
  sm: false,
  fallback: '—',
})

const resolvedId = computed(() => props.branch?.id ?? props.branchId ?? null)
const resolvedName = computed(() => props.branch?.name ?? props.name ?? '')
</script>

<template>
  <span
    v-if="resolvedName"
    class="branch-chip"
    :class="{ 'branch-chip--sm': sm }"
    :style="branchColorVars(resolvedId)"
  >
    <span class="branch-chip__dot" />
    {{ resolvedName }}
  </span>
  <span v-else class="text-caption text-disabled">{{ fallback }}</span>
</template>

<style scoped>
.branch-chip {
  --branch-color: var(--branch-light, #64748b);

  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 3px 10px;
  font-size: 0.72rem;
  font-weight: 700;
  white-space: nowrap;
  border-radius: 999px;
  color: var(--branch-color);
  background: color-mix(in srgb, var(--branch-color) 11%, transparent);
  border: 1px solid color-mix(in srgb, var(--branch-color) 28%, transparent);
}

/* مهم: السيلكتور كاملاً داخل :global() — الصيغة ‎:global(x) y‎ يجمّعها Vue إلى ‎x‎ فقط
   فتنطبق الخلفية على كل عنصر Vuetify في الدارك مود (كارثة على مستوى النظام) */
:global(.v-theme--dark .branch-chip) {
  --branch-color: var(--branch-dark, #94a3b8);

  background: color-mix(in srgb, var(--branch-color) 14%, transparent);
  border-color: color-mix(in srgb, var(--branch-color) 32%, transparent);
}

.branch-chip--sm {
  padding: 2px 8px;
  font-size: 0.68rem;
}

.branch-chip__dot {
  width: 7px;
  height: 7px;
  border-radius: 50%;
  flex-shrink: 0;
  background: var(--branch-color);
  box-shadow: 0 0 0 2.5px color-mix(in srgb, var(--branch-color) 22%, transparent);
}
</style>
