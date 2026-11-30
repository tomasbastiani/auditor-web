import { Component, computed, input, output } from '@angular/core';
import { MatIconModule } from '@angular/material/icon';
import { MatButtonModule } from '@angular/material/button';
import { MatProgressSpinnerModule } from '@angular/material/progress-spinner';
import { AuditDetail } from '../../core/api.services';

export const AUDIT_STEPS = ['Abriendo el sitio', 'Midiendo velocidad', 'Revisando SEO y seguridad', 'Analizando diseño con IA', 'Armando el informe'];

@Component({
  selector: 'app-audit-progress',
  standalone: true,
  imports: [MatIconModule, MatButtonModule, MatProgressSpinnerModule],
  template: `
    <div class="progress-card">
      <h1>{{ audit().domain }}</h1>
      <p class="muted url">{{ audit().url }}</p>

      @if (audit().status === 'failed') {
        <div class="error-box failed" role="alert">
          <mat-icon>error_outline</mat-icon>
          <div>
            <strong>No pudimos completar la auditoría.</strong>
            <p>{{ audit().error_message || 'Ocurrió un error inesperado.' }}</p>
          </div>
        </div>
        <button mat-flat-button color="primary" (click)="retry.emit()" [disabled]="retrying()"><mat-icon>refresh</mat-icon> Reintentar</button>
      } @else {
        <ol class="steps">
          @for (s of steps; track s; let i = $index) {
            <li [class.done]="i < currentIndex()" [class.current]="i === currentIndex()">
              @if (i < currentIndex()) {
                <mat-icon>check_circle</mat-icon>
              } @else if (i === currentIndex()) {
                <mat-spinner diameter="20" />
              } @else {
                <mat-icon>radio_button_unchecked</mat-icon>
              }
              <span>{{ s }}</span>
            </li>
          }
        </ol>
        <p class="muted">{{ audit().status === 'queued' ? 'En cola: arranca en unos segundos…' : 'Esto suele tardar entre 1 y 3 minutos. Podés salir de esta pantalla: la auditoría sigue en curso.' }}</p>
      }

      @if (audit().screenshots.length) {
        <div class="shots">
          @for (s of audit().screenshots; track s.device) {
            <figure [class.mobile]="s.device === 'mobile'">
              <img [src]="s.url" [alt]="'Captura ' + (s.device === 'mobile' ? 'celular' : 'escritorio')" loading="lazy" />
              <figcaption>{{ s.device === 'mobile' ? 'Celular' : 'Escritorio' }}</figcaption>
            </figure>
          }
        </div>
      }
    </div>
  `,
  styles: [
    `
      .progress-card { background: var(--surface); border: 1px solid var(--line); border-radius: 12px; padding: 28px; }
      h1 { margin: 0; font-weight: 500; }
      .url { word-break: break-all; margin-top: 4px; }
      .steps { list-style: none; padding: 0; margin: 24px 0; display: grid; gap: 14px; }
      .steps li { display: flex; align-items: center; gap: 12px; color: var(--muted); }
      .steps li.done { color: var(--green); }
      .steps li.current { color: var(--text); font-weight: 500; }
      .failed { display: flex; gap: 12px; align-items: flex-start; margin: 20px 0; }
      .failed p { margin: 4px 0 0; }
      .shots { display: flex; gap: 16px; margin-top: 24px; align-items: flex-start; flex-wrap: wrap; }
      figure { margin: 0; flex: 3 1 300px; max-height: 420px; overflow: hidden; border: 1px solid var(--line); border-radius: 8px; }
      figure.mobile { flex: 1 1 140px; max-width: 220px; }
      figure img { width: 100%; display: block; }
      figcaption { font-size: 12px; color: var(--muted); padding: 6px 8px; }
    `,
  ],
})
export class AuditProgressComponent {
  audit = input.required<AuditDetail>();
  retrying = input(false);
  retry = output<void>();
  steps = AUDIT_STEPS;

  currentIndex = computed(() => {
    const a = this.audit();
    if (a.status === 'queued') return 0;
    const i = this.steps.indexOf(a.progress_step ?? '');
    return i < 0 ? 0 : i;
  });
}
