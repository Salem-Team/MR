import { selectItemFilter } from '@/utils/selectSearchFilter'

// خيارات «عدد العناصر في الصفحة» الافتراضية في Vuetify تتضمن «الكل» بقيمة -1،
// والسيرفر يقصّ القيم غير الصالحة بـ max(1, ...) فتتحول -1 إلى صف واحد لكل صفحة.
// قائمة موحدة بقيم صالحة فقط لكل جداول النظام.
const tablePerPageOptions = [
  { value: 5, title: '5' },
  { value: 15, title: '15' },
  { value: 25, title: '25' },
  { value: 50, title: '50' },
  { value: 100, title: '100' },
]

export default {
  IconBtn: {
    icon: true,
    color: 'default',
    variant: 'text',
  },
  VAlert: {
    density: 'comfortable',
    VBtn: {
      color: undefined,
    },
  },
  VAvatar: {
    // ℹ️ Remove after next release
    variant: 'flat',
  },
  VBadge: {
    // set v-badge default color to primary
    color: 'primary',
  },
  VBtn: {
    color: 'primary',
    rounded: 'lg', // 8px border-radius
  },
  VChip: {
    label: true,
  },
  VDataTable: {
    dir: 'rtl',
    // الموبايل: كل صف يظهر ككارت بدل التمرير الأفقي
    mobile: null, // Vuetify 3.6: القيمة الافتراضية false تتجاهل mobileBreakpoint
    mobileBreakpoint: 'sm',
    itemsPerPageOptions: tablePerPageOptions,
    VPagination: {
      showFirstLastPage: true,
      firstIcon: 'tabler-chevrons-left',
      lastIcon: 'tabler-chevrons-right',
    },
  },
  VDataTableServer: {
    dir: 'rtl',
    // الموبايل: كل صف يظهر ككارت بدل التمرير الأفقي
    mobile: null, // Vuetify 3.6: القيمة الافتراضية false تتجاهل mobileBreakpoint
    mobileBreakpoint: 'sm',
    itemsPerPageOptions: tablePerPageOptions,
    VPagination: {
      showFirstLastPage: true,
      firstIcon: 'tabler-chevrons-left',
      lastIcon: 'tabler-chevrons-right',
    },
  },
  VTable: {
    dir: 'rtl',
  },
  VForm: {
    dir: 'rtl',
  },
  VCard: {
    dir: 'rtl',
    rounded: 'lg',
    variant: 'flat',
  },
  VExpansionPanel: {
    expandIcon: 'tabler-chevron-right',
    collapseIcon: 'tabler-chevron-right',
  },
  VExpansionPanelTitle: {
    expandIcon: 'tabler-chevron-right',
    collapseIcon: 'tabler-chevron-right',
  },
  VList: {
    color: 'primary',
    density: 'compact',
    VCheckboxBtn: {
      density: 'compact',
    },
    VListItem: {
      ripple: false,
      VAvatar: {
        size: 40,
      },
    },
  },
  VMenu: {
    offset: '2px',
    attach: 'body',
  },
  VPagination: {
    density: 'comfortable',
    variant: 'tonal',
  },
  VTabs: {
    // set v-tabs default color to primary
    color: 'primary',
    density: 'comfortable',
    VSlideGroup: {
      showArrows: true,
    },
  },
  VTooltip: {
    // set v-tooltip default location to top
    location: 'top',
  },
  VCheckboxBtn: {
    color: 'primary',
  },
  VCheckbox: {
    // set v-checkbox default color to primary
    color: 'primary',
    density: 'comfortable',
    hideDetails: 'auto',
  },
  VRadioGroup: {
    color: 'primary',
    density: 'comfortable',
    hideDetails: 'auto',
  },
  VRadio: {
    density: 'comfortable',
    hideDetails: 'auto',
  },
  VSelect: {
    variant: 'outlined',
    color: 'primary',
    density: 'comfortable',
    hideDetails: 'auto',
    // معظم قوائم المشروع `{ title, value }` — بدون هذا قد يُمرَّر كائن كامل في v-model فيفشل التحقق أو FormData
    itemTitle: 'title',
    itemValue: 'value',
    // إلزامي في الإنتاج: القائمة على body + z-index فوق السايدبار الثابت (~2200) وإلا تُقصّ أو تختفي خلف التخطيط
    menuProps: {
      attach: 'body',
      zIndex: 4500,
      contentClass: 'app-v-select-menu',
    },
    VChip: {
      label: true,
    },
  },
  VRangeSlider: {
    // set v-range-slider default color to primary
    color: 'primary',
    trackSize: 6,
    thumbSize: 22,
    density: 'comfortable',
    thumbLabel: true,
    hideDetails: 'auto',
  },
  VRating: {
    // set v-rating default color to primary
    color: 'warning',
  },
  VProgressLinear: {
    height: 6,
    roundedBar: true,
    rounded: true,
    bgColor: 'rgba(var(--v-track-bg))',
  },
  VSlider: {
    // set v-range-slider default color to primary
    color: 'primary',
    thumbLabel: true,
    hideDetails: 'auto',
    thumbSize: 22,
    trackSize: 6,
    elevation: 4,
  },
  VTextField: {
    variant: 'outlined',
    density: 'comfortable',
    color: 'primary',
    hideDetails: 'auto',
  },
  VAutocomplete: {
    variant: 'outlined',
    color: 'primary',
    density: 'comfortable',
    hideDetails: 'auto',
    itemTitle: 'title',
    itemValue: 'value',
    autoSelectFirst: false,
    customFilter: selectItemFilter,
    noDataText: 'لا توجد نتائج مطابقة',
    menuProps: {
      attach: 'body',
      zIndex: 4500,
      maxHeight: 360,
      contentClass: 'app-inner-list app-autocomplete__content v-autocomplete__content',
    },
    VChip: {
      label: true,
    },
  },
  VCombobox: {
    variant: 'outlined',
    density: 'comfortable',
    color: 'primary',
    hideDetails: 'auto',
    itemTitle: 'title',
    itemValue: 'value',
    autoSelectFirst: false,
    customFilter: selectItemFilter,
    noDataText: 'لا توجد نتائج مطابقة',
    menuProps: {
      attach: 'body',
      zIndex: 4500,
      maxHeight: 360,
      contentClass: 'app-inner-list app-combobox__content v-combobox__content',
    },
    VChip: {
      label: true,
    },
  },
  VFileInput: {
    variant: 'outlined',
    density: 'comfortable',
    color: 'primary',
    hideDetails: 'auto',
  },
  VTextarea: {
    variant: 'outlined',
    density: 'comfortable',
    color: 'primary',
    hideDetails: 'auto',
  },
  VSnackbar: {
    VBtn: {
      density: 'comfortable',
    },
  },
  VSwitch: {
    // set v-switch default color to primary
    inset: true,
    color: 'primary',
    hideDetails: 'auto',
    ripple: false,
  },
  VNavigationDrawer: {
    touchless: true,
  },
}
