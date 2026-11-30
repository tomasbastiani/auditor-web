import { Component, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { MAT_DIALOG_DATA, MatDialogModule, MatDialogRef } from '@angular/material/dialog';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { MatSelectModule } from '@angular/material/select';
import { MatButtonModule } from '@angular/material/button';
import { ProspectsService } from '../../core/api.services';
import { Prospect, ProspectStatus } from '../../core/models';
import { errorMessage } from '../../core/notify.service';
import { PROSPECT_STATUS_LABELS } from '../../shared/score';

@Component({
  selector: 'app-prospect-form-dialog',
  standalone: true,
  imports: [ReactiveFormsModule, MatDialogModule, MatFormFieldModule, MatInputModule, MatSelectModule, MatButtonModule],
  template: `
    <h2 mat-dialog-title>{{ data ? 'Editar prospecto' : 'Nuevo prospecto' }}</h2>
    <mat-dialog-content>
      @if (error()) { <p class="error-box">{{ error() }}</p> }
      <form [formGroup]="form" class="grid">
        <mat-form-field><mat-label>Nombre</mat-label><input matInput formControlName="name" required /></mat-form-field>
        <mat-form-field><mat-label>Empresa</mat-label><input matInput formControlName="company" /></mat-form-field>
        <mat-form-field><mat-label>Email</mat-label><input matInput type="email" formControlName="email" /></mat-form-field>
        <mat-form-field><mat-label>Teléfono</mat-label><input matInput formControlName="phone" /></mat-form-field>
        <mat-form-field class="wide">
          <mat-label>Estado comercial</mat-label>
          <mat-select formControlName="status">
            @for (s of statusKeys; track s) { <mat-option [value]="s">{{ labels[s] }}</mat-option> }
          </mat-select>
        </mat-form-field>
        <mat-form-field class="wide"><mat-label>Notas internas</mat-label><textarea matInput rows="3" formControlName="notes"></textarea></mat-form-field>
      </form>
    </mat-dialog-content>
    <mat-dialog-actions align="end">
      <button mat-button mat-dialog-close>Cancelar</button>
      <button mat-flat-button color="primary" (click)="save()" [disabled]="form.invalid || saving()">Guardar</button>
    </mat-dialog-actions>
  `,
  styles: [`.grid { display: grid; grid-template-columns: 1fr 1fr; gap: 0 12px; } .wide { grid-column: 1 / -1; } @media (max-width: 520px) { .grid { grid-template-columns: 1fr; } }`],
})
export class ProspectFormDialogComponent {
  data = inject<Prospect | null>(MAT_DIALOG_DATA);
  private ref = inject(MatDialogRef<ProspectFormDialogComponent>);
  private api = inject(ProspectsService);
  private fb = inject(FormBuilder);
  saving = signal(false);
  error = signal<string | null>(null);
  labels = PROSPECT_STATUS_LABELS;
  statusKeys = Object.keys(PROSPECT_STATUS_LABELS);

  form = this.fb.group({
    name: [this.data?.name ?? '', Validators.required],
    company: [this.data?.company ?? ''],
    email: [this.data?.email ?? '', Validators.email],
    phone: [this.data?.phone ?? ''],
    status: [(this.data?.status ?? 'lead') as ProspectStatus, Validators.required],
    notes: [this.data?.notes ?? ''],
  });

  save(): void {
    this.saving.set(true);
    const v = this.form.getRawValue() as Partial<Prospect>;
    const req = this.data ? this.api.update(this.data.id, v) : this.api.create(v);
    req.subscribe({
      next: () => this.ref.close(true),
      error: (e) => {
        this.saving.set(false);
        this.error.set(errorMessage(e));
      },
    });
  }
}
