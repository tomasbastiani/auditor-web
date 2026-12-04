import { Pipe, PipeTransform } from '@angular/core';

/** Monto en es-AR con la moneda de la agencia: "US$ 1.234", "$ 25.000". */
export function formatMoney(value: number | null | undefined, currency: string): string {
  if (value === null || value === undefined) return '—';
  try {
    return new Intl.NumberFormat('es-AR', { style: 'currency', currency, maximumFractionDigits: 0 }).format(value);
  } catch {
    return `${currency} ${Math.round(value).toLocaleString('es-AR')}`;
  }
}

/** Rango de costo: siempre se muestra como rango (mínimo – máximo). */
export function formatMoneyRange(min: number | null | undefined, max: number | null | undefined, currency: string): string {
  if (min === null || min === undefined || max === null || max === undefined) return '—';
  if (Math.round(min) === Math.round(max)) return formatMoney(min, currency);
  return `${formatMoney(min, currency)} – ${formatMoney(max, currency)}`;
}

export function formatHours(min: number, max: number): string {
  const f = (n: number) => n.toLocaleString('es-AR', { maximumFractionDigits: 1 });
  return min === max ? `${f(max)} h` : `${f(min)}–${f(max)} h`;
}

@Pipe({ name: 'moneyRange', standalone: true })
export class MoneyRangePipe implements PipeTransform {
  transform(min: number | null | undefined, max: number | null | undefined, currency: string): string {
    return formatMoneyRange(min, max, currency);
  }
}

@Pipe({ name: 'hours', standalone: true })
export class HoursPipe implements PipeTransform {
  transform(min: number, max: number): string {
    return formatHours(min, max);
  }
}

export const IMPACT_LABELS: Record<number, string> = { 1: 'Muy bajo', 2: 'Bajo', 3: 'Medio', 4: 'Alto', 5: 'Muy alto' };
export const EFFORT_LABELS: Record<number, string> = { 1: 'Muy fácil', 2: 'Fácil', 3: 'Media', 4: 'Difícil', 5: 'Muy difícil' };
export const FINDING_STATUS_LABELS: Record<string, string> = { open: 'Abierto', accepted: 'Aceptado', dismissed: 'Descartado' };
export const TECH_DIMENSIONS = ['tech', 'marketing'];
