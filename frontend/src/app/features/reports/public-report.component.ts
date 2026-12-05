import { Component, OnInit, inject, input, signal } from '@angular/core';
import { Title } from '@angular/platform-browser';
import { HttpErrorResponse } from '@angular/common/http';
import { MatIconModule } from '@angular/material/icon';
import { MatProgressBarModule } from '@angular/material/progress-bar';
import { ReportsService } from '../../core/api.services';
import { ReportData } from '../../core/models';
import { AuditResultComponent } from '../audits/audit-result.component';

/** Informe compartido por link (sección 8.7): solo lectura, sin sesión. */
@Component({
  selector: 'app-public-report',
  standalone: true,
  imports: [MatIconModule, MatProgressBarModule, AuditResultComponent],
  template: `
    <main class="public-report">
      @if (data(); as d) {
        <app-audit-result [data]="d" [publicView]="true" />
      } @else if (error()) {
        <div class="empty public-empty">
          <mat-icon>link_off</mat-icon>
          <h1>{{ error() }}</h1>
          <p class="muted">Si te enviaron este link, pedile a quien te lo mandó uno nuevo.</p>
        </div>
      } @else {
        <mat-progress-bar mode="indeterminate" />
      }
    </main>
  `,
})
export class PublicReportComponent implements OnInit {
  token = input.required<string>();
  private api = inject(ReportsService);
  private title = inject(Title);
  data = signal<ReportData | null>(null);
  error = signal<string | null>(null);

  ngOnInit(): void {
    this.api.publicReport(this.token()).subscribe({
      next: (d) => {
        this.data.set(d);
        this.title.setTitle(`Informe de ${d.site.domain} · ${d.agency.name}`);
      },
      error: (e: HttpErrorResponse) =>
        this.error.set(e.status === 404 || e.status === 429 ? (e.status === 429 ? 'Demasiadas consultas. Probá en un minuto.' : 'Este informe no está disponible') : 'No se pudo cargar el informe.'),
    });
  }
}
