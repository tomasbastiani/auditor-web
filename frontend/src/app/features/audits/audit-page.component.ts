import { Component, DestroyRef, effect, inject, input, signal, untracked } from '@angular/core';
import { MatProgressBarModule } from '@angular/material/progress-bar';
import { AuditDetail, AuditsService } from '../../core/api.services';
import { NotifyService, errorMessage } from '../../core/notify.service';
import { AuditProgressComponent } from './audit-progress.component';
import { AuditResultComponent } from './audit-result.component';

@Component({
  selector: 'app-audit-page',
  standalone: true,
  imports: [MatProgressBarModule, AuditProgressComponent, AuditResultComponent],
  template: `
    @if (error()) {
      <p class="error-box">{{ error() }}</p>
    } @else if (!audit()) {
      <mat-progress-bar mode="indeterminate" />
    } @else if (audit()!.status === 'completed') {
      <app-audit-result [audit]="audit()!" (updated)="audit.set($event)" />
    } @else {
      <app-audit-progress [audit]="audit()!" [retrying]="retrying()" (retry)="retry()" />
    }
  `,
})
export class AuditPageComponent {
  id = input.required<string>();
  private api = inject(AuditsService);
  private notify = inject(NotifyService);
  private destroyRef = inject(DestroyRef);

  audit = signal<AuditDetail | null>(null);
  error = signal<string | null>(null);
  retrying = signal(false);
  private timer: ReturnType<typeof setTimeout> | null = null;

  constructor() {
    this.destroyRef.onDestroy(() => this.stopPolling());
    // "Volver a auditar" navega a otra auditoría con el mismo componente: se recarga al cambiar el id
    effect(() => {
      this.id();
      untracked(() => {
        this.audit.set(null);
        this.error.set(null);
        this.load();
      });
    });
  }

  load(): void {
    this.stopPolling();
    this.api.get(+this.id()).subscribe({
      next: (a) => {
        this.audit.set(a);
        if (a.status === 'queued' || a.status === 'running') {
          this.timer = setTimeout(() => this.load(), 3000);
        }
      },
      error: (e) => this.error.set(errorMessage(e, 'No se pudo cargar la auditoría.')),
    });
  }

  retry(): void {
    this.retrying.set(true);
    this.api.retry(+this.id()).subscribe({
      next: (a) => {
        this.retrying.set(false);
        this.audit.set(a);
        this.load();
      },
      error: (e) => {
        this.retrying.set(false);
        this.notify.error(e);
      },
    });
  }

  private stopPolling(): void {
    if (this.timer) clearTimeout(this.timer);
    this.timer = null;
  }
}
