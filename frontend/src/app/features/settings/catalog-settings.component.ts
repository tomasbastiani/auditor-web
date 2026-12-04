import { Component, OnInit, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { MAT_DIALOG_DATA, MatDialog, MatDialogModule, MatDialogRef } from '@angular/material/dialog';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { MatSelectModule } from '@angular/material/select';
import { MatButtonModule } from '@angular/material/button';
import { MatIconModule } from '@angular/material/icon';
import { MatSlideToggleModule } from '@angular/material/slide-toggle';
import { FindingTypesService } from '../../core/api.services';
import { FindingType } from '../../core/models';
import { NotifyService, errorMessage, fieldErrors } from '../../core/notify.service';
import { DIMENSION_LABELS } from '../../shared/score';
import { EFFORT_LABELS, HoursPipe, IMPACT_LABELS } from '../../shared/format';

const dimLabel = (k: string): string => DIMENSION_LABELS[k] ?? (k === 'tech' ? 'Tecnologías' : k);

@Component({
  selector: 'app-catalog-settings',
  standalone: true,
  imports: [FormsModule, MatFormFieldModule, MatSelectModule, MatButtonModule, MatIconModule, MatSlideToggleModule, HoursPipe],
  template: `
    <p class="muted">Textos, impacto, dificultad y horas que reciben los hallazgos de las <strong>auditorías nuevas</strong>. Las auditorías ya hechas conservan sus valores (se editan desde cada informe).</p>
    <mat-form-field>
      <mat-label>Área</mat-label>
      <mat-select [(ngModel)]="filter">
        <mat-option value="">Todas</mat-option>
        @for (d of dimensions(); track d) { <mat-option [value]="d">{{ label(d) }}</mat-option> }
      </mat-select>
    </mat-form-field>
    @if (error()) { <p class="error-box">{{ error() }}</p> }
    <div class="table-wrap">
      <table class="simple">
        <thead><tr><th>Título</th><th>Área</th><th>Impacto</th><th>Dificultad</th><th>Horas</th><th>Activo</th><th></th></tr></thead>
        <tbody>
          @for (t of visible(); track t.id) {
            <tr [class.inactive]="!t.is_active">
              <td>{{ t.default_title }}<div class="code">{{ t.code }}</div></td>
              <td>{{ label(t.dimension) }}</td>
              <td>{{ impactLabels[t.impact] }}</td>
              <td>{{ effortLabels[t.effort] }}</td>
              <td class="nowrap">{{ t.hours_min | hours: t.hours_max }}</td>
              <td><mat-slide-toggle [checked]="t.is_active" (change)="toggle(t, $event.checked)" [attr.aria-label]="'Activar ' + t.default_title" /></td>
              <td><button mat-icon-button (click)="edit(t)" aria-label="Editar"><mat-icon>edit</mat-icon></button></td>
            </tr>
          }
        </tbody>
      </table>
    </div>
  `,
  styles: [
    `
      table.simple { width: 100%; border-collapse: collapse; font-size: 14px; }
      table.simple th, table.simple td { padding: 8px 12px; border-bottom: 1px solid var(--line); text-align: left; vertical-align: top; }
      table.simple th { font-size: 12px; color: var(--muted); font-weight: 500; }
      .code { font-size: 11px; color: var(--muted); font-family: monospace; }
      .inactive td { color: var(--muted); }
      .nowrap { white-space: nowrap; }
    `,
  ],
})
export class CatalogSettingsComponent implements OnInit {
  private api = inject(FindingTypesService);
  private dialog = inject(MatDialog);
  private notify = inject(NotifyService);
  types = signal<FindingType[]>([]);
  error = signal<string | null>(null);
  filterValue = signal('');
  impactLabels = IMPACT_LABELS;
  effortLabels = EFFORT_LABELS;
  label = dimLabel;

  get filter(): string {
    return this.filterValue();
  }
  set filter(v: string) {
    this.filterValue.set(v);
  }

  dimensions = computed(() => [...new Set(this.types().map((t) => t.dimension))]);
  visible = computed(() => (this.filterValue() ? this.types().filter((t) => t.dimension === this.filterValue()) : this.types()));

  ngOnInit(): void {
    this.load();
  }

  load(): void {
    this.api.list().subscribe({ next: (r) => this.types.set(r.data), error: (e) => this.error.set(errorMessage(e)) });
  }

  toggle(t: FindingType, active: boolean): void {
    this.api.update(t.id, { is_active: active }).subscribe({ next: (u) => this.replace(u), error: (e) => this.notify.error(e) });
  }

  edit(t: FindingType): void {
    this.dialog.open(FindingTypeDialogComponent, { width: '640px', data: t }).afterClosed().subscribe((u?: FindingType) => u && this.replace(u));
  }

  private replace(u: FindingType): void {
    this.types.update((list) => list.map((t) => (t.id === u.id ? u : t)));
  }
}

@Component({
  selector: 'app-finding-type-dialog',
  standalone: true,
  imports: [FormsModule, MatDialogModule, MatFormFieldModule, MatInputModule, MatSelectModule, MatButtonModule],
  template: `
    <h2 mat-dialog-title>Editar tipo de hallazgo</h2>
    <mat-dialog-content>
      @if (error()) { <p class="error-box">{{ error() }}</p> }
      <p class="muted">{{ data.code }}</p>
      <mat-form-field class="full"><mat-label>Título</mat-label><input matInput [(ngModel)]="form.default_title" maxlength="255" /></mat-form-field>
      <mat-form-field class="full"><mat-label>Explicación para el cliente</mat-label><textarea matInput rows="4" [(ngModel)]="form.default_business_explanation"></textarea></mat-form-field>
      <mat-form-field class="full"><mat-label>Cómo resolverlo</mat-label><textarea matInput rows="3" [(ngModel)]="form.default_fix"></textarea></mat-form-field>
      <div class="row">
        <mat-form-field>
          <mat-label>Impacto</mat-label>
          <mat-select [(ngModel)]="form.impact">@for (n of levels; track n) { <mat-option [value]="n">{{ impactLabels[n] }}</mat-option> }</mat-select>
        </mat-form-field>
        <mat-form-field>
          <mat-label>Dificultad</mat-label>
          <mat-select [(ngModel)]="form.effort">@for (n of levels; track n) { <mat-option [value]="n">{{ effortLabels[n] }}</mat-option> }</mat-select>
        </mat-form-field>
        <mat-form-field><mat-label>Horas mínimas</mat-label><input matInput type="number" min="0" step="0.5" [(ngModel)]="form.hours_min" /></mat-form-field>
        <mat-form-field>
          <mat-label>Horas máximas</mat-label><input matInput type="number" min="0" step="0.5" [(ngModel)]="form.hours_max" />
          @if (errors()['hours_max']) { <mat-hint class="hint-error">{{ errors()['hours_max'] }}</mat-hint> }
        </mat-form-field>
      </div>
    </mat-dialog-content>
    <mat-dialog-actions align="end">
      <button mat-button mat-dialog-close>Cancelar</button>
      <button mat-flat-button color="primary" (click)="save()" [disabled]="saving()">Guardar</button>
    </mat-dialog-actions>
  `,
})
export class FindingTypeDialogComponent {
  data = inject<FindingType>(MAT_DIALOG_DATA);
  private ref = inject(MatDialogRef<FindingTypeDialogComponent>);
  private api = inject(FindingTypesService);
  saving = signal(false);
  error = signal<string | null>(null);
  errors = signal<Record<string, string>>({});
  levels = [1, 2, 3, 4, 5];
  impactLabels = IMPACT_LABELS;
  effortLabels = EFFORT_LABELS;
  form = {
    default_title: this.data.default_title,
    default_business_explanation: this.data.default_business_explanation,
    default_fix: this.data.default_fix,
    impact: this.data.impact,
    effort: this.data.effort,
    hours_min: this.data.hours_min,
    hours_max: this.data.hours_max,
  };

  save(): void {
    this.saving.set(true);
    this.api.update(this.data.id, { ...this.form, hours_min: Number(this.form.hours_min), hours_max: Number(this.form.hours_max) }).subscribe({
      next: (u) => this.ref.close(u),
      error: (e) => {
        this.saving.set(false);
        this.errors.set(fieldErrors(e));
        this.error.set(errorMessage(e));
      },
    });
  }
}
