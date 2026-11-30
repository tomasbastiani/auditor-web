import { Component, OnInit, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { MatTableModule } from '@angular/material/table';
import { MatPaginatorModule, PageEvent } from '@angular/material/paginator';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { MatSelectModule } from '@angular/material/select';
import { MatIconModule } from '@angular/material/icon';
import { MatButtonModule } from '@angular/material/button';
import { MatProgressBarModule } from '@angular/material/progress-bar';
import { MatDialog } from '@angular/material/dialog';
import { ProspectsService } from '../../core/api.services';
import { Prospect } from '../../core/models';
import { NotifyService } from '../../core/notify.service';
import { PROSPECT_STATUS_LABELS } from '../../shared/score';
import { ProspectFormDialogComponent } from './prospect-form-dialog.component';

@Component({
  selector: 'app-prospects-list',
  standalone: true,
  imports: [FormsModule, MatTableModule, MatPaginatorModule, MatFormFieldModule, MatInputModule, MatSelectModule, MatIconModule, MatButtonModule, MatProgressBarModule],
  template: `
    <div class="page-title">
      <h1>Prospectos</h1>
      <span class="spacer"></span>
      <button mat-flat-button color="primary" (click)="open(null)"><mat-icon>person_add</mat-icon> Nuevo prospecto</button>
    </div>
    <div class="row filters">
      <mat-form-field subscriptSizing="dynamic" class="grow">
        <mat-label>Buscar por nombre o empresa</mat-label>
        <mat-icon matPrefix>search</mat-icon>
        <input matInput [(ngModel)]="search" (ngModelChange)="onSearch()" />
      </mat-form-field>
      <mat-form-field subscriptSizing="dynamic">
        <mat-label>Estado</mat-label>
        <mat-select [(ngModel)]="status" (ngModelChange)="page = 1; load()">
          <mat-option value="">Todos</mat-option>
          @for (s of statusKeys; track s) { <mat-option [value]="s">{{ labels[s] }}</mat-option> }
        </mat-select>
      </mat-form-field>
    </div>
    @if (loading()) { <mat-progress-bar mode="indeterminate" /> }
    @if (!loading() && items().length === 0) {
      <div class="empty"><mat-icon>groups</mat-icon><p>No hay prospectos cargados.</p></div>
    } @else {
      <div class="table-wrap">
        <table mat-table [dataSource]="items()">
          <ng-container matColumnDef="name">
            <th mat-header-cell *matHeaderCellDef>Nombre</th>
            <td mat-cell *matCellDef="let p"><strong>{{ p.name }}</strong><div class="muted small">{{ p.company }}</div></td>
          </ng-container>
          <ng-container matColumnDef="contact">
            <th mat-header-cell *matHeaderCellDef>Contacto</th>
            <td mat-cell *matCellDef="let p">{{ p.email }}<div class="muted small">{{ p.phone }}</div></td>
          </ng-container>
          <ng-container matColumnDef="status">
            <th mat-header-cell *matHeaderCellDef>Estado</th>
            <td mat-cell *matCellDef="let p"><span class="badge st-{{ p.status }}">{{ labels[p.status] }}</span></td>
          </ng-container>
          <ng-container matColumnDef="sites">
            <th mat-header-cell *matHeaderCellDef>Sitios</th>
            <td mat-cell *matCellDef="let p">{{ p.sites_count }}</td>
          </ng-container>
          <ng-container matColumnDef="actions">
            <th mat-header-cell *matHeaderCellDef></th>
            <td mat-cell *matCellDef="let p" class="actions">
              <button mat-icon-button (click)="open(p)" aria-label="Editar"><mat-icon>edit</mat-icon></button>
              <button mat-icon-button (click)="remove(p)" aria-label="Eliminar"><mat-icon>delete</mat-icon></button>
            </td>
          </ng-container>
          <tr mat-header-row *matHeaderRowDef="cols"></tr>
          <tr mat-row *matRowDef="let row; columns: cols"></tr>
        </table>
      </div>
      <mat-paginator [length]="total()" [pageSize]="perPage" [pageIndex]="page - 1" [pageSizeOptions]="[15, 30, 50, 100]" (page)="onPage($event)" />
    }
  `,
  styles: [
    `
      .small { font-size: 12px; }
      .grow { flex: 1 1 260px; }
      .filters { margin-bottom: 12px; }
      .actions { text-align: right; white-space: nowrap; }
      .st-lead { background: #e8eef8; color: #3b5b8c; }
      .st-contacted { background: var(--amber-soft); color: var(--amber); }
      .st-proposal_sent { background: #f3e8ff; color: #6b21a8; }
      .st-won { background: var(--green-soft); color: var(--green); }
      .st-lost { background: #eceff3; color: var(--muted); }
    `,
  ],
})
export class ProspectsListComponent implements OnInit {
  private api = inject(ProspectsService);
  private dialog = inject(MatDialog);
  private notify = inject(NotifyService);
  items = signal<Prospect[]>([]);
  total = signal(0);
  loading = signal(true);
  search = '';
  status = '';
  page = 1;
  perPage = 15;
  labels = PROSPECT_STATUS_LABELS;
  statusKeys = Object.keys(PROSPECT_STATUS_LABELS);
  cols = ['name', 'contact', 'status', 'sites', 'actions'];
  private debounce: ReturnType<typeof setTimeout> | null = null;

  ngOnInit(): void {
    this.load();
  }

  load(): void {
    this.loading.set(true);
    this.api.list({ page: this.page, per_page: this.perPage, search: this.search, status: this.status }).subscribe({
      next: (r) => {
        this.items.set(r.data);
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

  open(p: Prospect | null): void {
    this.dialog.open(ProspectFormDialogComponent, { width: '520px', data: p }).afterClosed().subscribe((ok) => ok && this.load());
  }

  remove(p: Prospect): void {
    if (!confirm(`¿Eliminar a ${p.name}? Sus sitios quedan cargados, sin prospecto asociado.`)) return;
    this.api.remove(p.id).subscribe({
      next: () => {
        this.notify.ok('Prospecto eliminado.');
        this.load();
      },
      error: (e) => this.notify.error(e),
    });
  }
}
