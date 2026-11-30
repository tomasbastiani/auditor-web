import { Component, OnInit, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { MAT_DIALOG_DATA, MatDialogModule, MatDialogRef } from '@angular/material/dialog';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { MatSelectModule } from '@angular/material/select';
import { MatButtonModule } from '@angular/material/button';
import { ProspectsService, SitesService } from '../../core/api.services';
import { Prospect, SiteSummary } from '../../core/models';
import { errorMessage } from '../../core/notify.service';

@Component({
  selector: 'app-site-form-dialog',
  standalone: true,
  imports: [FormsModule, MatDialogModule, MatFormFieldModule, MatInputModule, MatSelectModule, MatButtonModule],
  template: `
    <h2 mat-dialog-title>{{ data ? 'Editar sitio' : 'Nuevo sitio' }}</h2>
    <mat-dialog-content>
      @if (error()) { <p class="error-box">{{ error() }}</p> }
      <mat-form-field class="full">
        <mat-label>URL de inicio</mat-label>
        <input matInput [(ngModel)]="url" placeholder="https://ejemplo.com" />
      </mat-form-field>
      <mat-form-field class="full">
        <mat-label>Nombre (opcional)</mat-label>
        <input matInput [(ngModel)]="label" />
      </mat-form-field>
      <mat-form-field class="full">
        <mat-label>Prospecto</mat-label>
        <mat-select [(ngModel)]="prospectId">
          <mat-option [value]="null">Sin prospecto</mat-option>
          @for (p of prospects(); track p.id) { <mat-option [value]="p.id">{{ p.name }}{{ p.company ? ' · ' + p.company : '' }}</mat-option> }
        </mat-select>
      </mat-form-field>
    </mat-dialog-content>
    <mat-dialog-actions align="end">
      <button mat-button mat-dialog-close>Cancelar</button>
      <button mat-flat-button color="primary" (click)="save()" [disabled]="saving() || !url.trim()">Guardar</button>
    </mat-dialog-actions>
  `,
})
export class SiteFormDialogComponent implements OnInit {
  data = inject<SiteSummary | null>(MAT_DIALOG_DATA);
  private ref = inject(MatDialogRef<SiteFormDialogComponent>);
  private api = inject(SitesService);
  private prospectsApi = inject(ProspectsService);
  prospects = signal<Prospect[]>([]);
  saving = signal(false);
  error = signal<string | null>(null);
  url = this.data?.start_url ?? '';
  label = this.data?.label ?? '';
  prospectId: number | null = this.data?.prospect_id ?? null;

  ngOnInit(): void {
    this.prospectsApi.list({ per_page: 100 }).subscribe({ next: (r) => this.prospects.set(r.data), error: () => undefined });
  }

  save(): void {
    this.saving.set(true);
    const body = { url: this.url.trim(), label: this.label || null, prospect_id: this.prospectId };
    const req = this.data ? this.api.update(this.data.id, body) : this.api.create(body);
    req.subscribe({
      next: () => this.ref.close(true),
      error: (e) => {
        this.saving.set(false);
        this.error.set(errorMessage(e));
      },
    });
  }
}
