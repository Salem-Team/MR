import { h } from 'vue'
import { VIcon } from 'vuetify/components/VIcon'
import { defineThemeConfig } from '@core'
import { Skins } from '@core/enums'

import { AppContentLayoutNav, ContentWidth, FooterType, NavbarType } from '@layouts/enums'

export const { themeConfig, layoutConfig } = defineThemeConfig({
  app: {
    title: 'Default Company',
    /** مفتاح حفظ الثيم في localStorage — يجب أن يطابق app.blade.php. v1: افتراضي فاتح لكل من لم يختر بعد (مفتاح جديد يتجاهل قيم قديمة تالفة). */
    themeStorageKey: 'app-ui-theme-v1',
    isRTL: true,
    logo: h('img', {
      src: '/branding/default-logo.svg',
      alt: 'Company',
      class: 'app-logo-img',
    }),
    contentWidth: ContentWidth.Boxed,
    contentLayoutNav: AppContentLayoutNav.Vertical,
    // 920: السايدبار يصبح drawer تحته؛ من 920 فما فوق يظهر في التدفق (يتوافق مع VerticalNavLayout و AppSidebar).
    overlayNavFromBreakpoint: 970,
    i18n: {
      enable: true,
      defaultLocale: 'ar',
      langConfig: [
        {
          label: 'العربية',
          i18nLang: 'ar',
          isRTL: true,
        },
        {
          label: 'English',
          i18nLang: 'en',
          isRTL: false,
        },
        {
          label: 'French',
          i18nLang: 'fr',
          isRTL: false,
        },
      ],
    },
    /** الافتراضي: فاتح — يمكن للمستخدم التبديل أو «تلقائي (النظام)» من شريط الأدوات */
    theme: 'light',
    skin: Skins.Default,
    iconRenderer: VIcon,
  },
  navbar: {
    type: NavbarType.Sticky,
    navbarBlur: true,
  },
  footer: { type: FooterType.Static },
  verticalNav: {
    isVerticalNavCollapsed: false,
    defaultNavItemIconProps: { icon: 'tabler-circle' },
    isVerticalNavSemiDark: false,
  },
  horizontalNav: {
    type: 'sticky',
    transition: 'slide-y-reverse-transition',
    popoverOffset: 6,
  },

  /*
  // ℹ️  In below Icons section, you can specify icon for each component. Also you can use other props of v-icon component like `color` and `size` for each icon.
  // Such as: chevronDown: { icon: 'tabler-chevron-down', color:'primary', size: '24' },
  */
  icons: {
    chevronDown: { icon: 'tabler-chevron-down' },
    chevronRight: { icon: 'tabler-chevron-right', size: 20 },
    close: { icon: 'tabler-x', size: 20 },
    verticalNavPinned: { icon: 'tabler-circle-dot', size: 20 },
    verticalNavUnPinned: { icon: 'tabler-circle', size: 20 },
    sectionTitlePlaceholder: { icon: 'tabler-minus' },
  },
})
