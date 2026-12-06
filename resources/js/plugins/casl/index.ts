import type { App } from 'vue'
import { abilitiesPlugin } from '@casl/vue'
import { ability } from './ability'

export default function (app: App) {
  // We'll primarily rely on Inertia props for permissions,
  // but we can initialize from cookie for faster initial load if available
  try {
    const userAbilityRules = useCookie<any[]>('userAbilityRules')
    if (userAbilityRules.value)
      ability.update(userAbilityRules.value)
  }
  catch (e) {
    // Cookie plugin might not be initialized yet or not available
  }

  app.use(abilitiesPlugin, ability, {
    useGlobalProperties: true,
  })
}
