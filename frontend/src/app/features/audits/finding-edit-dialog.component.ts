import { Component, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { MAT_DIALOG_DATA, MatDialogModule, MatDialogRef } from '@angular/material/dialog';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { MatSelectModule } from '@angular/material/select';
import { MatButtonModule } from '@angular/material/button';
import { FindingsService } from '../../core/api.services';
import { Finding, FindingStatus } from '../../core/models';
import { errorMessage, fieldErrors } from '../../core/notify.service';
import { FINDING_STATUS_LABELS } from '../../shared/format';

/** Edita un hallazgo. Al guardar, el backend recalcula ranking, costos y roadmap. */
@Component({
  selector: 'app-finding-edit-dialog',
  standalone: true,
  imports: [FormsModule, MatDialogModule, MatFormFieldModule, MatInputModule, MatSelectModule, MatButtonModule],
  template: `
    <h2 mat-dialog-title>Editar hallazgo</h2>
    <mat-dialog-content>
      @if (error()) { <p class="error-box">{{ error() }}</p> }
      <mat-form-field class="full">
        <mat-label>Título</mat-label>
        <input matInput [(ngModel)]="title" maxlength="255" />
        @if (errors()['title']) { <mat-hint class="hint-error">{{ errors()['title'] }}</mat-hint> }
      </mat-form-field>
      <mat-form-field class="full">
        <mat-label>Explicación para el cliente</mat-label>
        <textarea matInput [(ngModel)]="explanation" rows="4" maxlength="5000"></textarea>
      </mat-form-field>
      <mat-form-field class="full">
        <mat-label>Cómo resolverlo</mat-label>
        <textarea matInput [(ngModel)]="fix" rows="3" maxlength="5000"></textarea>
      </mat-form-field>
      <div class="row">
        <mat-form-field>
          <mat-label>Horas mínimas</mat-label>
          <input matInput type="number" min="0" step="0.5" [(ngModel)]="hoursMin" />
        </mat-form-field>
        <mat-form-field>
          <mat-label>Horas máximas</mat-label>
          <input matInput type="number" min="0" step="0.5" [(ngModel)]="hoursMax" />
          @if (errors()['hours_max']) { <mat-hint class="hint-error">{{ errors()['hours_max'] }}</mat-hint> }
        </mat-form-field>
        <mat-form-field>
          <mat-label>Estado</mat-label>
          <mat-select [(ngModel)]="status">
            @for (s of statuses; track s) { <mat-option [value]="s">{{ statusLabels[s] }}</mat-option> }
          </mat-select>
        </mat-form-field>
      </div>
      <p class="muted small">Al guardar se recalculan el ranking, los costos y el roadmap.</p>
    </mat-dialog-content>
    <mat-dialog-actions align="end">
      <button mat-button mat-dialog-close>Cancelar</button>
      <button mat-flat-button color="primary" (click)="save()" [disabled]="saving() || !title.trim()">Guardar</button>
    </mat-dialog-actions>
  `,
  styles: [`.small { font-size: 12px; margin: 0; }`],
})
export class FindingEditDialogComponent {
  data = inject<Finding>(MAT_DIALOG_DATA);
  private ref = inject(MatDialogRef<FindingEditDialogComponent>);
  private api = inject(FindingsService);
  saving = signal(false);
  error = signal<string | null>(null);
  errors = signal<Record<string, string>>({});
  statuses: FindingStatus[] = ['open', 'accepted', 'dismissed'];
  statusLabels = FINDING_STATUS_LABELS;

  title = this.data.title;
  explanation = this.data.business_explanation;
  fix = this.data.fix_suggestion ?? '';
  hoursMin = this.data.hours_min;
  hoursMax = this.data.hours_max;
  status: FindingStatus = this.data.status;

  save(): void {
    this.saving.set(true);
    this.error.set(null);
    this.api
      .update(this.data.id, {
        title: this.title.trim(),
        business_explanation: this.explanation.trim(),
        fix_suggestion: this.fix.trim() || null,
        hours_min: Number(this.hoursMin),
        hours_max: Number(this.hoursMax),
        status: this.status,
      })
      .subscribe({
        next: (audit) => this.ref.close(audit),
        error: (e) => {
          this.saving.set(false);
          this.errors.set(fieldErrors(e));
          this.error.set(errorMessage(e, 'No se pudo guardar el hallazgo.'));
        },
      });
  }
}
