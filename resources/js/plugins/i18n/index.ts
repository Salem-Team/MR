import type { App } from 'vue'
import { createI18n } from 'vue-i18n'
import { cookieRef } from '@layouts/stores/config'
import { themeConfig } from '@themeConfig'
import { ar, en, fr as frVuetify } from 'vuetify/locale'

import arMessages from './locales/ar.json'
import enMessages from './locales/en.json'
import frMessages from './locales/fr.json'

const messages: any = {
  ar: arMessages,
  en: enMessages,
  fr: frMessages,
}

// Helper for deep merging locale objects
function deepMerge(target: any, source: any) {
  if (!source || typeof source !== 'object')
    return target
  Object.keys(source).forEach((key) => {
    if (source[key] && typeof source[key] === 'object' && !Array.isArray(source[key])) {
      if (!target[key] || typeof target[key] !== 'object')
        target[key] = {}
      deepMerge(target[key], source[key])
    }
    else {
      target[key] = source[key]
    }
  })
  return target
}

// Merge Vuetify messages
Object.keys(messages).forEach((locale) => {
  const vuetifyLocale = locale === 'ar' ? ar : locale === 'en' ? en : locale === 'fr' ? frVuetify : null
  if (vuetifyLocale) {
    const customVuetify = { ...messages[locale].$vuetify }
    messages[locale].$vuetify = deepMerge({}, vuetifyLocale)
    deepMerge(messages[locale].$vuetify, customVuetify)
  }
})

let _i18n: any = null

export function getI18n() {
  if (_i18n === null) {
    _i18n = createI18n({
      legacy: false,
      locale: cookieRef('language', themeConfig.app.i18n.defaultLocale).value,
      fallbackLocale: 'ar',
      messages,
      warnHtmlInMessage: 'off',
      missingHandler: (locale: string, key: string) => {
        return key // Always return the key as a string to avoid non-string errors
      },
    })
  }

  return _i18n
}

export default function (app: App) {
  app.use(getI18n())
}
