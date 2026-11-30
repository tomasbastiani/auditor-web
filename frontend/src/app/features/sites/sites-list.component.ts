import { Component, OnInit, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { DatePipe } from '@angular/common';
import { MatTableModule } from '@angular/material/table';
import { MatPaginatorModule, PageEvent } from '@angular/material/paginator';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { MatIconModule } from '@angular/material/icon';
import { MatButtonModule } from '@angular/material/button';
import { MatProgressBarModule } from '@angular/material/progress-bar';
import { MatDialog } from '@angular/material/dialog';
import { SitesService } from '../../core/api.services';
import { SiteSummary } from '../../core/models';
import { NotifyService } from '../../core/notify.service';
import { ScoreComponent } from '../../shared/score';
import { SiteFormDialogComponent } from './site-form-dialog.component';

@Component({
  selector: 'app-sites-list',
  standalone: true,
  imports: [FormsModule, RouterLink, DatePipe, MatTableModule, MatPaginatorModule, MatFormFieldModule, MatInputModule, MatIconModule, MatButtonModule, MatProgressBarModule, ScoreComponent],
  template: `
    <div class="page-title">
      <h1>Sitios</h1>
      <span class="spacer"></span>
      <button mat-flat-button color="primary" (click)="openForm()"><mat-icon>add</mat-icon> Nuevo sitio</button>
    </div>
    <mat-form-field class="full" subscriptSizing="dynamic">
      <mat-label>Buscar por dominio o nombre</mat-label>
      <mat-icon matPrefix>search</mat-icon>
      <input matInput [(ngModel)]="search" (ngModelChange)="onSearch()" />
    </mat-form-field>
    @if (loading()) { <mat-progress-bar mode="indeterminate" /> }
    @if (!loading() && sites().length === 0) {
      <div class="empty"><mat-icon>language</mat-icon><p>No hay sitios todavía. Se crean solos cuando auditás una URL, o podés cargarlos acá.</p></div>
    } @else {
      <div class="table-wrap">
        <table mat-table [dataSource]="sites()">
          <ng-container matColumnDef="domain">
            <th mat-header-cell *matHeaderCellDef>Sitio</th>
            <td mat-cell *matCellDef="let s"><a [routerLink]="['/sitios', s.id]"><strong>{{ s.domain }}</strong></a><div class="muted small">{{ s.label }}</div></td>
          </ng-container>
          <ng-container matColumnDef="prospect">
            <th mat-header-cell *matHeaderCellDef>Prospecto</th>
            <td mat-cell *matCellDef="let s">{{ s.prospect?.name || '—' }}</td>
          </ng-container>
          <ng-container matColumnDef="score">
            <th mat-header-cell *matHeaderCellDef>Último puntaje</th>
            <td mat-cell *matCellDef="let s">
              <app-score [value]="s.last_score" />
              @if (s.trend === 'up') { <mat-icon class="trend up" aria-label="Mejoró">arrow_upward</mat-icon> }
              @if (s.trend === 'down') { <mat-icon class="trend down" aria-label="Empeoró">arrow_downward</mat-icon> }
            </td>
          </ng-container>
          <ng-container matColumnDef="date">
            <th mat-header-cell *matHeaderCellDef>Última auditoría</th>
            <td mat-cell *matCellDef="let s">{{ s.last_audit_at ? (s.last_audit_at | date: 'mediumDate') : 'Sin auditar' }}</td>
          </ng-container>
          <ng-container matColumnDef="count">
            <th mat-header-cell *matHeaderCellDef>Auditorías</th>
            <td mat-cell *matCellDef="let s">{{ s.audits_count }}</td>
          </ng-container>
          <tr mat-header-row *matHeaderRowDef="cols"></tr>
          <tr mat-row *matRowDef="let row; columns: cols"></tr>
        </table>
      </div>
      <mat-paginator [length]="total()" [pageSize]="perPage" [pageIndex]="page - 1" [pageSizeOptions]="[15, 30, 50, 100]" (page)="onPage($event)" />
    }
  `,
  styles: [`.small { font-size: 12px; } .trend { font-size: 18px; vertical-align: middle; } .up { color: var(--green); } .down { color: var(--red); } a { color: inherit; }`],
})
export class SitesListComponent implements OnInit {
  private api = inject(SitesService);
  private dialog = inject(MatDialog);
  private notify = inject(NotifyService);
  sites = signal<SiteSummary[]>([]);
  total = signal(0);
  loading = signal(true);
  search = '';
  page = 1;
  perPage = 15;
  cols = ['domain', 'prospect', 'score', 'date', 'count'];
  private debounce: ReturnType<typeof setTimeout> | null = null;

  ngOnInit(): void {
    this.load();
  }

  load(): void {
    this.loading.set(true);
    this.api.list({ page: this.page, per_page: this.perPage, search: this.search }).subscribe({
      next: (r) => {
        this.sites.set(r.data);
        this.total.set(r.meta.total);
        this.loading.set(false);
      },
      error: (e) => {
        this.loading.set(false);
        this.notify.error(e);
      },
    });
  }

  onSearch(): void {
    if (this.debounce) clearTimeout(this.debounce);
    this.debounce = setTimeout(() => {
      this.page = 1;
      this.load();
    }, 300);
  }

  onPage(e: PageEvent): void {
    this.page = e.pageIndex + 1;
    this.perPage = e.pageSize;
    this.load();
  }

  openForm(): void {
    this.dialog.open(SiteFormDialogComponent, { width: '480px', data: null }).afterClosed().subscribe((ok) => ok && this.load());
  }
}
