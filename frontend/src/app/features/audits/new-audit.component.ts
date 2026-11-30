import { Component, OnInit, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { Router, RouterLink } from '@angular/router';
import { DatePipe } from '@angular/common';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { MatSelectModule } from '@angular/material/select';
import { MatButtonModule } from '@angular/material/button';
import { MatIconModule } from '@angular/material/icon';
import { MatCardModule } from '@angular/material/card';
import { MatProgressBarModule } from '@angular/material/progress-bar';
import { AuditsService, ProspectsService } from '../../core/api.services';
import { AuditSummary, Prospect } from '../../core/models';
import { errorMessage } from '../../core/notify.service';
import { ScoreComponent, STATUS_LABELS } from '../../shared/score';

@Component({
  selector: 'app-new-audit',
  standalone: true,
  imports: [FormsModule, RouterLink, DatePipe, MatFormFieldModule, MatInputModule, MatSelectModule, MatButtonModule, MatIconModule, MatCardModule, MatProgressBarModule, ScoreComponent],
  template: `
    <section class="hero">
      <h1>Auditá un sitio en minutos</h1>
      <p class="muted">Velocidad, SEO, accesibilidad, seguridad y tecnologías, con costos estimados y un plan de trabajo listo para presentar.</p>
      <form class="hero-form" (ngSubmit)="submit()">
        <mat-form-field class="url-field" subscriptSizing="dynamic">
          <mat-label>Pegá la URL del sitio</mat-label>
          <mat-icon matPrefix>language</mat-icon>
          <input matInput name="url" [(ngModel)]="url" placeholder="ejemplo.com.ar" autocomplete="off" required [disabled]="loading()" />
        </mat-form-field>
        <mat-form-field class="prospect-field" subscriptSizing="dynamic">
          <mat-label>Prospecto (opcional)</mat-label>
          <mat-select name="prospect" [(ngModel)]="prospectId" [disabled]="loading()">
            <mat-option [value]="null">Sin prospecto</mat-option>
            @for (p of prospects(); track p.id) {
              <mat-option [value]="p.id">{{ p.name }}{{ p.company ? ' · ' + p.company : '' }}</mat-option>
            }
          </mat-select>
        </mat-form-field>
        <button mat-flat-button color="primary" class="go" type="submit" [disabled]="!url.trim() || loading()">
          <mat-icon>travel_explore</mat-icon> Auditar
        </button>
      </form>
      @if (loading()) { <mat-progress-bar mode="indeterminate" /> }
      @if (error()) { <p class="error-box" role="alert">{{ error() }}</p> }
      <p class="muted small">La auditoría es automática y pasiva: solo se carga la página como lo haría un navegador.</p>
    </section>

    <section class="section">
      <h2>Últimas auditorías</h2>
      @if (recent().length === 0) {
        <div class="empty"><mat-icon>history</mat-icon><p>Todavía no hiciste auditorías. Pegá una URL arriba para empezar.</p></div>
      } @else {
        <div class="card-grid">
          @for (a of recent(); track a.id) {
            <mat-card class="recent" [routerLink]="['/auditorias', a.id]">
              <mat-card-content>
                <div class="row">
                  <strong class="domain">{{ a.domain }}</strong>
                  <span class="spacer"></span>
                  <app-score [value]="a.scores?.overall" />
                </div>
                <div class="muted small">{{ statusLabels[a.status] }} · {{ a.created_at | date: 'short' }}</div>
              </mat-card-content>
            </mat-card>
          }
        </div>
      }
    </section>
  `,
  styles: [
    `
      .hero { background: var(--surface); border: 1px solid var(--line); border-radius: 12px; padding: 32px; }
      .hero h1 { margin: 0 0 6px; font-size: 28px; font-weight: 500; }
      .hero-form { display: flex; gap: 12px; flex-wrap: wrap; align-items: center; margin-top: 20px; }
      .url-field { flex: 3 1 320px; font-size: 18px; }
      .prospect-field { flex: 1 1 200px; }
      .go { height: 56px; padding: 0 28px; font-size: 16px; }
      .small { font-size: 13px; }
      .recent { cursor: pointer; }
      .recent:hover { border-color: #9aa4c4; }
      .domain { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; max-width: 70%; }
      @media (max-width: 600px) { .hero { padding: 20px; } .go { width: 100%; } }
    `,
  ],
})
export class NewAuditComponent implements OnInit {
  private audits = inject(AuditsService);
  private prospectsApi = inject(ProspectsService);
  private router = inject(Router);

  url = '';
  prospectId: number | null = null;
  loading = signal(false);
  error = signal<string | null>(null);
  prospects = signal<Prospect[]>([]);
  recent = signal<AuditSummary[]>([]);
  statusLabels = STATUS_LABELS;

  ngOnInit(): void {
    this.prospectsApi.list({ per_page: 100 }).subscribe({ next: (r) => this.prospects.set(r.data), error: () => undefined });
    this.audits.list({ per_page: 6 }).subscribe({ next: (r) => this.recent.set(r.data), error: () => undefined });
  }

  submit(): void {
    if (!this.url.trim()) return;
    this.loading.set(true);
    this.error.set(null);
    this.audits.create(this.url.trim(), this.prospectId).subscribe({
      next: (a) => this.router.navigate(['/auditorias', a.id]),
      error: (e) => {
        this.loading.set(false);
        this.error.set(errorMessage(e, 'No se pudo iniciar la auditoría.'));
      },
    });
  }
}
