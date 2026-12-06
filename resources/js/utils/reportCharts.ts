import type { ThemeInstance } from 'vuetify'
import { getBarChartConfig, getDonutChartConfig } from '@core/libs/apex-chart/apexCharConfig'

type ThemeColors = ThemeInstance['themes']['value']['colors']

/** خيارات Donut موحّدة لتقارير النظام (Apex + ثيم Vuetify) */
export function buildReportDonutOptions(themeColors: ThemeColors, labels: string[]) {
  return {
    ...getDonutChartConfig(themeColors),
    labels,
    stroke: { width: 0 },
    legend: { position: 'bottom' as const },
  }
}

/** خيارات Bar أفقية بسيطة للتقارير */
/** أعمدة متعددة السلاسل (مثلاً إيرادات مقابل تكاليف) */
export function buildReportGroupedBarOptions(
  themeColors: ThemeColors,
  categories: string[],
  opts?: { colors?: string[]; yAxisFormatter?: (v: number) => string },
) {
  const base = getBarChartConfig(themeColors) as Record<string, unknown>
  const xaxis = (base.xaxis ?? {}) as Record<string, unknown>
  const yAxisFormatter = opts?.yAxisFormatter ?? ((v: number) => String(Math.round(Number(v))))

  return {
    ...base,
    chart: {
      ...(base.chart as Record<string, unknown>),
      toolbar: { show: false },
      parentHeightOffset: 0,
    },
    plotOptions: {
      bar: { borderRadius: 6, columnWidth: '52%' },
    },
    colors: opts?.colors ?? ['rgb(var(--v-theme-success))', 'rgb(var(--v-theme-error))'],
    dataLabels: { enabled: false },
    xaxis: {
      ...xaxis,
      categories: categories.length ? categories : ['—'],
      labels: { trim: true },
    },
    yaxis: { labels: { formatter: yAxisFormatter } },
    legend: { position: 'bottom' as const },
    grid: { borderColor: 'rgba(var(--v-border-color), 0.16)' },
  }
}

export function buildReportBarOptions(
  categories: string[],
  options?: { color?: string; yAxisFormatter?: (v: number) => string },
) {
  const color = options?.color ?? 'rgb(var(--v-theme-primary))'
  const yAxisFormatter = options?.yAxisFormatter ?? ((v: number) => String(Math.round(Number(v))))

  return {
    chart: { type: 'bar' as const, toolbar: { show: false }, parentHeightOffset: 0 },
    colors: [color],
    plotOptions: { bar: { borderRadius: 6, columnWidth: '48%' } },
    dataLabels: { enabled: false },
    xaxis: { categories: categories.length ? categories : ['—'], labels: { trim: true } },
    yaxis: { labels: { formatter: yAxisFormatter } },
    grid: { borderColor: 'rgba(var(--v-border-color), 0.16)' },
  }
}

/** أعمدة أفقية — مناسبة لأسماء مشاريع/فروع طويلة (RTL) */
export function buildReportHorizontalBarOptions(themeColors: ThemeColors, categories: string[]) {
  const base = getBarChartConfig(themeColors) as Record<string, unknown>
  const xaxis = (base.xaxis ?? {}) as Record<string, unknown>
  return {
    ...base,
    chart: {
      ...(base.chart as Record<string, unknown>),
      toolbar: { show: false },
      parentHeightOffset: 0,
    },
    plotOptions: {
      bar: {
        borderRadius: 6,
        barHeight: '72%',
        horizontal: true,
      },
    },
    xaxis: {
      ...xaxis,
      categories: categories.length ? categories : ['—'],
    },
  }
}

/** أعمدة أفقية مكدّسة نسبية (100%) — مكتمل vs غير مكتمل لكل مشروع */
export function buildReportStackedHorizontalBarOptions(themeColors: ThemeColors, categories: string[]) {
  const base = getBarChartConfig(themeColors) as Record<string, unknown>
  const xaxis = (base.xaxis ?? {}) as Record<string, unknown>
  return {
    ...base,
    chart: {
      ...(base.chart as Record<string, unknown>),
      toolbar: { show: false },
      parentHeightOffset: 0,
      stacked: true,
      stackType: '100%',
    },
    plotOptions: {
      bar: {
        borderRadius: 4,
        barHeight: '68%',
        horizontal: true,
        stacked: true,
      },
    },
    colors: ['rgb(var(--v-theme-success))', 'rgb(var(--v-theme-primary))'],
    legend: { position: 'bottom' as const },
    dataLabels: { enabled: false },
    xaxis: {
      ...xaxis,
      categories: categories.length ? categories : ['—'],
    },
  }
}
