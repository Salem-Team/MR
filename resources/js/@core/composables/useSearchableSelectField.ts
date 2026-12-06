import { computed, unref, type MaybeRef } from 'vue'
import { selectItemFilter } from '@/utils/selectSearchFilter'

interface UseSearchableSelectFieldOptions {
  attrs: Record<string, unknown>
  baseContentClasses: string[]
  fieldErrorCount?: MaybeRef<number>
}

export function useSearchableSelectField(options: UseSearchableSelectFieldOptions) {
  const { attrs, baseContentClasses, fieldErrorCount = 0 } = options

  const isSearchable = computed(() => {
    if (attrs.searchable === false)
      return false
    if (attrs.readonly === true || attrs.readonly === '')
      return false
    if (attrs.disabled === true || attrs.disabled === '')
      return false

    return true
  })
  const hasInlineErrors = computed(() => (unref(fieldErrorCount) ?? 0) > 0)

  const fieldAttrs = computed(() => {
    const {
      class: _c,
      label: _l,
      menuProps: _mp,
      'error-messages': _em,
      searchable: _s,
      ...rest
    } = attrs

    const hideDetailsForInlineErrors = hasInlineErrors.value

    const base: Record<string, unknown> = {
      ...rest,
      'hide-details': hideDetailsForInlineErrors ? true : (attrs['hide-details'] ?? false),
    }

    if (!isSearchable.value)
      return base

    return {
      ...base,
      customFilter: attrs['custom-filter'] ?? attrs.customFilter ?? selectItemFilter,
      autoSelectFirst: attrs.autoSelectFirst ?? attrs['auto-select-first'] ?? false,
      noDataText: attrs.noDataText ?? attrs['no-data-text'] ?? 'لا توجد نتائج مطابقة',
    }
  })

  const mergedMenuProps = computed(() => {
    const user = (attrs.menuProps as Record<string, unknown> | undefined) || {}
    const userClass = user.contentClass
    const extra = Array.isArray(userClass)
      ? userClass.map(String)
      : userClass
        ? [String(userClass)]
        : []

    const contentClass = [...baseContentClasses, ...extra]

    if (isSearchable.value) {
      contentClass.push('app-autocomplete__content', 'v-autocomplete__content')
    }

    return {
      attach: 'body',
      zIndex: 4500,
      maxHeight: 360,
      ...user,
      contentClass,
    }
  })

  return {
    isSearchable,
    fieldAttrs,
    mergedMenuProps,
  }
}
