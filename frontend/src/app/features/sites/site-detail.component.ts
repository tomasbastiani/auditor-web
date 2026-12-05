import { Component, OnInit, computed, inject, input, signal } from '@angular/core';
import { Router, RouterLink } from '@angular/router';
import { DatePipe } from '@angular/common';
import { MatButtonModule } from '@angular/material/button';
import { MatIconModule } from '@angular/material/icon';
import { MatTableModule } from '@angular/material/table';
import { MatProgressBarModule } from '@angular/material/progress-bar';
import { MatDialog } from '@angular/material/dialog';
import { MatCheckboxModule } from '@angular/material/checkbox';
import { SiteEvolutionChartComponent } from './site-evolution-chart.component';
import { CompareDialogComponent } from '../reports/compare-dialog.component';
import { SitesService } from '../../core/api.services';
import { SiteDetail } from '../../core/models';
import { NotifyService, errorMessage } from '../../core/notify.service';
import { ScoreComponent, STATUS_LABELS } from '../../shared/score';
import { SiteFormDialogComponent } from './site-form-dialog.component';

@Component({
  selector: 'app-site-detail',
  standalone: true,
  imports: [RouterLink, DatePipe, MatButtonModule, MatIconModule, MatTableModule, MatProgressBarModule, MatCheckboxModule, ScoreComponent, SiteEvolutionChartComponent],
  template: `
    @if (!site()) {
      @if (error()) { <p class="error-box">{{ error() }}</p> } @else { <mat-progress-bar mode="indeterminate" /> }
    } @else {
      <div class="page-title">
        <div>
          <h1>{{ site()!.domain }}</h1>
          <div class="muted">{{ site()!.label }} @if (site()!.prospect) { · Prospecto: {{ site()!.prospect!.name }} }</div>
        </div>
        <span class="spacer"></span>
        <button mat-stroked-button (click)="edit()"><mat-icon>edit</mat-icon> Editar</button>
        <button mat-flat-button color="primary" (click)="audit()" [disabled]="busy()"><mat-icon>travel_explore</mat-icon> Auditar ahora</button>
      </div>

      <section class="section">
        <h2>Evolución</h2>
        <app-site-evolution-chart [history]="site()!.history" />
      </section>

      <section class="section">
        <div class="section-head">
          <h2>Auditorías</h2>
          <span class="spacer"></span>
          @if (completedCount() >= 2) {
            <span class="muted">{{ selected().length === 2 ? 'Listo para comparar' : 'Elegí dos auditorías completas' }}</span>
            <button mat-stroked-button (click)="compare()" [disabled]="selected().length !== 2"><mat-icon>compare_arrows</mat-icon> Comparar</button>
          }
        </div>
        @if (site()!.history.length === 0) {
          <div class="empty"><mat-icon>history</mat-icon><p>Este sitio todavía no tiene auditorías.</p></div>
        } @else {
          <div class="table-wrap">
            <table mat-table [dataSource]="site()!.history">
              <ng-container matColumnDef="select">
                <th mat-header-cell *matHeaderCellDef><span class="cdk-visually-hidden">Comparar</span></th>
                <td mat-cell *matCellDef="let a">
                  @if (a.status === 'completed') {
                    <mat-checkbox
                      [checked]="isSelected(a.id)"
                      [disabled]="!isSelected(a.id) && selected().length >= 2"
                      (change)="toggle(a.id)"
                      [aria-label]="'Comparar la auditoría del ' + (a.created_at | date: 'medium')"
                    />
                  }
                </td>
              </ng-container>
              <ng-container matColumnDef="date">
                <th mat-header-cell *matHeaderCellDef>Fecha</th>
                <td mat-cell *matCellDef="let a"><a [routerLink]="['/auditorias', a.id]">{{ a.created_at | date: 'medium' }}</a></td>
              </ng-container>
              <ng-container matColumnDef="status">
                <th mat-header-cell *matHeaderCellDef>Estado</th>
                <td mat-cell *matCellDef="let a">{{ statusLabels[a.status] }}</td>
              </ng-container>
              <ng-container matColumnDef="score">
                <th mat-header-cell *matHeaderCellDef>Puntaje general</th>
                <td mat-cell *matCellDef="let a"><app-score [value]="a.scores?.overall" /></td>
              </ng-container>
              <tr mat-header-row *matHeaderRowDef="cols"></tr>
              <tr mat-row *matRowDef="let row; columns: cols"></tr>
            </table>
          </div>
        }
      </section>
    }
  `,
})
export class SiteDetailComponent implements OnInit {
  id = input.required<string>();
  private api = inject(SitesService);
  private router = inject(Router);
  private notify = inject(NotifyService);
  private dialog = inject(MatDialog);
  site = signal<SiteDetail | null>(null);
  error = signal<string | null>(null);
  busy = signal(false);
  cols = ['select', 'date', 'status', 'score'];
  selected = signal<number[]>([]);
  completedCount = computed(() => (this.site()?.history ?? []).filter((a) => a.status === 'completed').length);

  isSelected(id: number): boolean {
    return this.selected().includes(id);
  }

  toggle(id: number): void {
    this.selected.update((ids) => (ids.includes(id) ? ids.filter((x) => x !== id) : [...ids, id].slice(-2)));
  }

  /** Compara la más nueva de las dos elegidas contra la más vieja. */
  compare(): void {
    const byId = new Map((this.site()?.history ?? []).map((a) => [a.id, a]));
    const [a, b] = this.selected().map((id) => byId.get(id)!);
    const [base, other] = (a.finished_at ?? a.created_at) >= (b.finished_at ?? b.created_at) ? [a, b] : [b, a];
    this.dialog.open(CompareDialogComponent, { width: '860px', maxWidth: '95vw', data: { baseId: base.id, otherId: other.id } });
  }
  statusLabels = STATUS_LABELS;

  ngOnInit(): void {
    this.load();
  }

  load(): void {
    this.api.get(+this.id()).subscribe({ next: (s) => this.site.set(s), error: (e) => this.error.set(errorMessage(e)) });
  }

  audit(): void {
    this.busy.set(true);
    this.api.audit(+this.id()).subscribe({
      next: (a) => this.router.navigate(['/auditorias', a.id]),
      error: (e) => {
        this.busy.set(false);
        this.notify.error(e);
      },
    });
  }

  edit(): void {
    this.dialog.open(SiteFormDialogComponent, { width: '480px', data: this.site() }).afterClosed().subscribe((ok) => ok && this.load());
  }
}
