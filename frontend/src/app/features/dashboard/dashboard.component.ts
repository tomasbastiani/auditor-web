import { Component, OnInit, computed, inject, signal } from '@angular/core';
import { DatePipe, DecimalPipe } from '@angular/common';
import { RouterLink } from '@angular/router';
import { MatCardModule } from '@angular/material/card';
import { MatIconModule } from '@angular/material/icon';
import { MatButtonModule } from '@angular/material/button';
import { MatProgressBarModule } from '@angular/material/progress-bar';
import { MatTooltipModule } from '@angular/material/tooltip';
import { DashboardService } from '../../core/api.services';
import { Dashboard } from '../../core/models';
import { NotifyService } from '../../core/notify.service';
import { ScoreComponent, STATUS_LABELS } from '../../shared/score';

/** Panel de la agencia (SPEC 8.5): uso del mes, estado de la cartera, problemas frecuentes y links compartidos. */
@Component({
  selector: 'app-dashboard',
  standalone: true,
  imports: [DatePipe, DecimalPipe, RouterLink, MatCardModule, MatIconModule, MatButtonModule, MatProgressBarModule, MatTooltipModule, ScoreComponent],
  template: `
    <div class="page-title">
      <h1>Panel</h1>
      <span class="spacer"></span>
      <a mat-flat-button color="primary" routerLink="/"><mat-icon>travel_explore</mat-icon> Nueva auditoría</a>
    </div>
    @if (loading()) { <mat-progress-bar mode="indeterminate" /> }
    @if (error()) {
      <div class="error-box">No pudimos cargar el panel. <button mat-button (click)="load()">Reintentar</button></div>
    }
    @if (data(); as d) {
      @if (d.sites_count === 0 && d.recent_audits.length === 0) {
        <div class="empty">
          <mat-icon>dashboard</mat-icon>
          <p>Todavía no hay auditorías. Auditá el primer sitio y acá vas a ver cómo está tu cartera.</p>
          <a mat-flat-button color="primary" routerLink="/">Auditar un sitio</a>
        </div>
      } @else {
        <div class="card-grid">
          <mat-card class="kpi">
            <span class="kpi-label">Auditorías del mes</span>
            <span class="kpi-value">{{ d.month.used }} <small>de {{ d.month.limit }}</small></span>
            <mat-progress-bar mode="determinate" [value]="usagePct()" [color]="usagePct() >= 90 ? 'warn' : 'primary'" [attr.aria-label]="'Uso del límite mensual: ' + usagePct() + '%'" />
          </mat-card>
          <mat-card class="kpi">
            <span class="kpi-label">Puntaje promedio</span>
            <span class="kpi-value"><app-score [value]="d.average_overall" /></span>
            <span class="muted small">Última auditoría de {{ d.audited_sites }} de {{ d.sites_count }} sitios</span>
          </mat-card>
          <mat-card class="kpi">
            <span class="kpi-label">Sitios por estado</span>
            <div class="dist" role="list">
              <span role="listitem" class="score score-red" matTooltip="Puntaje 0–49">{{ d.distribution.red }} críticos</span>
              <span role="listitem" class="score score-amber" matTooltip="Puntaje 50–89">{{ d.distribution.amber }} a mejorar</span>
              <span role="listitem" class="score score-green" matTooltip="Puntaje 90–100">{{ d.distribution.green }} bien</span>
            </div>
          </mat-card>
          <mat-card class="kpi">
            <span class="kpi-label">Costo de IA del mes</span>
            <span class="kpi-value">US$ {{ d.ai_cost_month | number: '1.2-4' : 'es-AR' }}</span>
            <span class="muted small">{{ d.ai_tokens_month.in + d.ai_tokens_month.out | number: '1.0-0' : 'es-AR' }} tokens</span>
          </mat-card>
        </div>

        <div class="dash-cols">
          <section class="section">
            <h2>Problemas más frecuentes</h2>
            @if (d.top_problems.length === 0) {
              <p class="muted">Sin problemas detectados en las últimas auditorías.</p>
            } @else {
              <ol class="dash-list">
                @for (p of d.top_problems; track p.code) {
                  <li><span>{{ p.title }}</span><span class="muted">{{ p.count }} {{ p.count === 1 ? 'sitio' : 'sitios' }}</span></li>
                }
              </ol>
            }
          </section>
          <section class="section">
            <h2>Informes compartidos</h2>
            @if (d.shared_links.length === 0) {
              <p class="muted">No hay links públicos activos. Compartí un informe desde la auditoría.</p>
            } @else {
              <ul class="dash-list">
                @for (l of d.shared_links; track l.audit_id) {
                  <li>
                    <a [routerLink]="['/auditorias', l.audit_id]">{{ l.domain }}</a>
                    <span class="muted">{{ l.view_count }} {{ l.view_count === 1 ? 'visita' : 'visitas' }}@if (l.expires_at) { · vence {{ l.expires_at | date: 'shortDate' }} }</span>
                  </li>
                }
              </ul>
            }
          </section>
        </div>

        <section class="section">
          <h2>Últimas auditorías</h2>
          <ul class="dash-list">
            @for (a of d.recent_audits; track a.id) {
              <li>
                <a [routerLink]="['/auditorias', a.id]">{{ a.domain || a.url }}</a>
                <span class="muted">{{ a.created_at | date: 'short' }}</span>
                @if (a.status === 'completed') { <app-score [value]="a.scores?.overall" /> } @else { <span class="muted">{{ statusLabels[a.status] }}</span> }
              </li>
            }
          </ul>
        </section>
      }
    }
  `,
})
export class DashboardComponent implements OnInit {
  private api = inject(DashboardService);
  private notify = inject(NotifyService);
  data = signal<Dashboard | null>(null);
  loading = signal(true);
  error = signal(false);
  statusLabels = STATUS_LABELS;
  usagePct = computed(() => {
    const m = this.data()?.month;
    return m && m.limit > 0 ? Math.min(100, Math.round((m.used / m.limit) * 100)) : 0;
  });

  ngOnInit(): void {
    this.load();
  }

  load(): void {
    this.loading.set(true);
    this.error.set(false);
    this.api.get().subscribe({
      next: (d) => {
        this.data.set(d);
        this.loading.set(false);
      },
      error: (e) => {
        this.loading.set(false);
        this.error.set(true);
        this.notify.error(e);
      },
    });
  }
}
