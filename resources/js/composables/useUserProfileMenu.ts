import { type ComputedRef, computed } from 'vue'
import { safeRoute } from '@/utils/route'
import { usePermission } from '@/composables/usePermission'

export interface UserProfileMenuItem {
  id: string
  icon: string
  title: string
  href: string
  section: 'personal' | 'logout'
  permission?: string
}

type MenuDefinition = Omit<UserProfileMenuItem, 'href'> & {
  routeName: string
  routeParams?: Record<string, string>
}

/**
 * Enterprise user profile menu: permission-based, role-aware, cached.
 * Used by UserProfile navbar component.
 *
 * Caching: No API calls. Uses Inertia shared auth.user (backend-cached per user)
 * and Pinia permission store (synced from auth.user in App.vue). Menu structure
 * is a computed so Vue caches it until auth/permissions change.
 */
// قائمة البروفايل في الهيدر — بدون الإشعارات (أيقونة الجرس كافية في النافبار)
const MENU_DEFINITIONS: MenuDefinition[] = [
  { id: 'profile', icon: 'tabler-user', title: 'الملف الشخصي', section: 'personal', routeName: 'pages.user-profile.tab', routeParams: { tab: 'profile' } },
  { id: 'settings', icon: 'tabler-settings', title: 'إعدادات الحساب', section: 'personal', routeName: 'account.settings' },
  { id: 'security-activity', icon: 'tabler-shield-lock', title: 'نشاط الأمان', section: 'personal', routeName: 'account.security' },
  { id: 'logout', icon: 'tabler-logout', title: 'تسجيل الخروج', section: 'logout', routeName: 'logout' },
]

function buildHref(item: MenuDefinition): string {
  if (item.routeName === 'logout')
    return ''
  return safeRoute(item.routeName, item.routeParams as Record<string, string> | undefined)
}

export function useUserProfileMenu(): {
  personalItems: ComputedRef<UserProfileMenuItem[]>
  logoutItem: ComputedRef<UserProfileMenuItem | null>
} {
  const { can } = usePermission()

  const visibleMenuItems = computed(() => {
    const items: UserProfileMenuItem[] = []
    for (const def of MENU_DEFINITIONS) {
      if (def.section === 'logout') {
        items.push({
          ...def,
          href: buildHref(def),
        })
        continue
      }
      if (def.permission && !can(def.permission))
        continue
      items.push({
        id: def.id,
        icon: def.icon,
        title: def.title,
        section: def.section,
        permission: def.permission,
        href: buildHref(def),
      })
    }
    return items
  })

  const personalItems = computed(() =>
    visibleMenuItems.value.filter(i => i.section === 'personal'),
  )
  const logoutItem = computed(() =>
    visibleMenuItems.value.find(i => i.section === 'logout') ?? null,
  )

  return {
    personalItems,
    logoutItem,
  }
}
