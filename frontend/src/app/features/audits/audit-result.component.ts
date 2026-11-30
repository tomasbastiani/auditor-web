import { Component, computed, input, output } from '@angular/core';
import { AuditDetail } from '../../core/api.services';
import { Scores } from '../../core/models';
import { DIMENSION_LABELS, ScoreComponent } from '../../shared/score';

/** Vista provisoria del resultado (se reemplaza por el informe completo en la etapa 5). */
@Component({
  selector: 'app-audit-result',
  standalone: true,
  imports: [ScoreComponent],
  template: `
    <h1>{{ audit().domain }}</h1>
    <div class="row">
      @for (s of entries(); track s.key) {
        <span>{{ s.label }} <app-score [value]="s.value" /></span>
      }
    </div>
  `,
})
export class AuditResultComponent {
  audit = input.required<AuditDetail>();
  changed = output<void>();
  entries = computed(() => {
    const scores: Scores = this.audit().scores ?? {};
    return (Object.keys(scores) as (keyof Scores)[]).map((k) => ({ key: k, label: DIMENSION_LABELS[k] ?? k, value: scores[k] }));
  });
}
