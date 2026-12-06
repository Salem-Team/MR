import { isToday } from './helpers'
import { formatSystemDate, formatSystemDateTime, formatSystemTime12 } from '@/utils/date'

export function avatarText(value: string) {
  if (!value)
    return ''
  const nameArray = value.split(' ')

  return nameArray.map(word => word.charAt(0).toUpperCase()).join('')
}

// TODO: Try to implement this: https://twitter.com/fireship_dev/status/1565424801216311297
export function kFormatter(num: number) {
  const regex = /\B(?=(\d{3})+(?!\d))/g

  return Math.abs(num) > 9999 ? `${Math.sign(num) * +((Math.abs(num) / 1000).toFixed(1))}k` : Math.abs(num).toFixed(0).replace(regex, ',')
}

/**
 * Format and return date with Intl options (avoids duplicate name with @/utils/date formatDate).
 * Intl docs: https://developer.mozilla.org/en-US/docs/Web/JavaScript/Reference/Global_Objects/Intl/DateTimeFormat/format
 * @param {string} value date to format
 * @param {Intl.DateTimeFormatOptions} formatting Intl object to format with
 */
/** تنسيق تاريخ/وقت مع خيارات Intl — التاريخ: يوم، شهر، سنة — الوقت: 12 ساعة */
export function formatDateIntl(value: string, formatting: Intl.DateTimeFormatOptions = { day: 'numeric', month: 'long', year: 'numeric' }) {
  if (!value)
    return value

  const hasTime = Object.prototype.hasOwnProperty.call(formatting, 'hour') || Object.prototype.hasOwnProperty.call(formatting, 'minute')
  return hasTime ? formatSystemDateTime(value) : formatSystemDate(value)
}

/**
 * Return short human friendly month representation of date (day, month, year).
 * Can also convert date to only time if date is of today (12-hour format).
 */
export function formatDateToMonthShort(value: string, toTimeForCurrentDay = true) {
  const date = new Date(value)
  if (toTimeForCurrentDay && isToday(date))
    return formatSystemTime12(value)

  return formatSystemDate(value)
}

export const prefixWithPlus = (value: number) => value > 0 ? `+${value}` : value
