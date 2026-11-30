import { Component, Pipe, PipeTransform, input } from '@angular/core';

/** Clase de color según puntaje: 0–49 rojo, 50–89 ámbar, 90–100 verde. */
export function scoreClass(score: number | null | undefined): string {
  if (score === null || score === undefined) return 'score-none';
  if (score < 50) return 'score-red';
  if (score < 90) return 'score-amber';
  return 'score-green';
}

@Pipe({ name: 'scoreClass', standalone: true })
export class ScoreClassPipe implements PipeTransform {
  transform(score: number | null | undefined): string {
    return scoreClass(score);
  }
}

@Component({
  selector: 'app-score',
  standalone: true,
  template: `<span class="score" [class]="'score ' + cls()" [attr.aria-label]="'Puntaje ' + (value() ?? 'sin dato')">{{ value() ?? '—' }}</span>`,
})
export class ScoreComponent {
  value = input<number | null | undefined>(null);
  cls(): string {
    return scoreClass(this.value());
  }
}

export const DIMENSION_LABELS: Record<string, string> = {
  overall: 'General',
  performance: 'Velocidad',
  seo: 'SEO',
  accessibility: 'Accesibilidad',
  security: 'Seguridad',
  ux: 'Experiencia de uso (UX)',
  content: 'Contenido',
  marketing: 'Marketing',
};

export const PROSPECT_STATUS_LABELS: Record<string, string> = {
  lead: 'Lead',
  contacted: 'Contactado',
  proposal_sent: 'Propuesta enviada',
  won: 'Ganado',
  lost: 'Perdido',
};

export const SEVERITY_LABELS: Record<string, string> = {
  critical: 'Crítico',
  high: 'Alto',
  medium: 'Medio',
  low: 'Bajo',
};

export const STATUS_LABELS: Record<string, string> = {
  queued: 'En cola',
  running: 'En curso',
  completed: 'Completada',
  failed: 'Fallida',
};
