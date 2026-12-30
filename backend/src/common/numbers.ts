/** Money is rounded as PHP's round() does: half away from zero, on the decimal the reader sees rather than its binary tail. */
export function round(value: number, digits = 2): number {
  const [mantissa, exponent] = Number(Math.abs(value).toPrecision(15)).toExponential().split('e') as [string, string];
  const shifted = Math.round(Number(`${mantissa}e${Number(exponent) + digits}`));
  return Math.sign(value) * Number(`${shifted}e-${digits}`) || 0;
}

/** PHP's (float): what a number starts with, else zero. Accepts database decimals. */
export const float = (value: unknown): number => {
  if (typeof value === 'boolean') return value ? 1 : 0;
  return value === null || value === undefined ? 0 : parseFloat(`${value as string}`) || 0;
};
/** PHP's (bool). */
export const truthy = (value: unknown) => Boolean(value) && value !== '0' && !(Array.isArray(value) && !value.length);
export const sum = (values: unknown[]) => values.reduce<number>((total, value) => total + float(value), 0);

/** 1234.50 as "1,234.5" */
export const short = (value: number) => round(value).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).replace(/0+$/, '').replace(/\.$/, '');
