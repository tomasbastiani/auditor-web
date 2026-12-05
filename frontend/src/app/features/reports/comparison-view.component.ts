import { Component, computed, input } from '@angular/core';
import { DatePipe } from '@angular/common';
import { MatIconModule } from '@angular/material/icon';
import { Comparison, ComparisonItem } from '../../core/models';
import { DIMENSION_LABELS } from '../../shared/score';

/** Comparación entre dos auditorías del mismo sitio: puntajes y hallazgos resueltos, nuevos y persistentes. */
@Component({
  selector: 'app-comparison-view',
  standalone: true,
  imports: [DatePipe, MatIconModule],
  template: `
    @if (comparison(); as c) {
    <p class="muted">
      Auditoría del {{ c.base.finished_at ?? c.base.created_at | date: "d MMM y, HH:mm" }}
      comparada con la del {{ c.other.finished_at ?? c.other.created_at | date: "d MMM y, HH:mm" }}.
    </p>
    <div class="table-wrap">
      <table class="simple cmp-scores">
        <thead><tr><th>Puntaje</th><th>Antes</th><th>Ahora</th><th>Diferencia</th></tr></thead>
        <tbody>
          @for (row of rows(); track row.key) {
            <tr>
              <td>{{ row.label }}</td>
              <td>{{ row.before ?? '—' }}</td>
              <td>{{ row.after ?? '—' }}</td>
              <td [class.cmp-up]="(row.diff ?? 0) > 0" [class.cmp-down]="(row.diff ?? 0) < 0">
                @if (row.diff === null) { — } @else if (row.diff > 0) { <mat-icon inline>arrow_upward</mat-icon> +{{ row.diff }} } @else if (row.diff < 0) { <mat-icon inline>arrow_downward</mat-icon> {{ row.diff }} } @else { = }
              </td>
            </tr>
          }
        </tbody>
      </table>
    </div>
    <div class="cmp-lists">
      @for (g of groups(); track g.key) {
        <div class="cmp-group" [class]="'cmp-group cmp-' + g.key">
          <h3><mat-icon inline>{{ g.icon }}</mat-icon> {{ g.label }} ({{ g.items.length }})</h3>
          @if (g.items.length === 0) {
            <p class="muted">{{ g.empty }}</p>
          } @else {
            <ul>
              @for (i of g.items; track i.code) { <li>{{ i.title }} <span class="muted">· {{ dimLabel(i.dimension) }}</span></li> }
            </ul>
          }
        </div>
      }
    </div>
    }
  `,
})
export class ComparisonViewComponent {
  comparison = input.required<Comparison>();

  rows = computed(() => {
    const c = this.comparison();
    return Object.entries(c.score_diff).map(([key, diff]) => ({
      key,
      label: DIMENSION_LABELS[key] ?? key,
      before: (c.other.scores as Record<string, number | null> | null)?.[key] ?? null,
      after: (c.base.scores as Record<string, number | null> | null)?.[key] ?? null,
      diff,
    }));
  });

  groups = computed(() => {
    const c = this.comparison();
    const g = (key: string, label: string, icon: string, items: ComparisonItem[], empty: string) => ({ key, label, icon, items, empty });
    return [
      g('resolved', 'Resueltos', 'check_circle', c.resolved, 'No se resolvió ningún problema.'),
      g('new', 'Nuevos', 'error', c.new, 'No aparecieron problemas nuevos.'),
      g('persistent', 'Siguen pendientes', 'schedule', c.persistent, 'No quedan problemas pendientes de antes.'),
    ];
  });

  dimLabel(key: string): string {
    return DIMENSION_LABELS[key] ?? (key === 'tech' ? 'Tecnologías' : key);
  }
}
