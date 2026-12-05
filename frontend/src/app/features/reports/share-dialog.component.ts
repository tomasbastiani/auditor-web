import { Component, inject, signal } from '@angular/core';
import { DatePipe } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { MAT_DIALOG_DATA, MatDialogModule, MatDialogRef } from '@angular/material/dialog';
import { MatButtonModule } from '@angular/material/button';
import { MatCheckboxModule } from '@angular/material/checkbox';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatIconModule } from '@angular/material/icon';
import { MatInputModule } from '@angular/material/input';
import { MatSelectModule } from '@angular/material/select';
import { MatTooltipModule } from '@angular/material/tooltip';
import { ReportsService, ShareOptions } from '../../core/api.services';
import { ReportMeta } from '../../core/models';
import { NotifyService } from '../../core/notify.service';

export interface ShareDialogData {
  auditId: number;
  meta: ReportMeta;
}

type Expiry = 'none' | '7' | '30' | '90' | 'custom';

/** Activa, configura o revoca el link público del informe. Al cerrar devuelve el estado actualizado. */
@Component({
  selector: 'app-share-dialog',
  standalone: true,
  imports: [DatePipe, FormsModule, MatDialogModule, MatButtonModule, MatCheckboxModule, MatFormFieldModule, MatIconModule, MatInputModule, MatSelectModule, MatTooltipModule],
  template: `
    <h2 mat-dialog-title>Compartir informe</h2>
    <mat-dialog-content>
      @if (meta().share_enabled && meta().share_url) {
        <div class="share-link">
          <mat-form-field class="grow" subscriptSizing="dynamic">
            <mat-label>Link público</mat-label>
            <input matInput [value]="meta().share_url" readonly (focus)="$any($event.target).select()" />
          </mat-form-field>
          <button mat-icon-button (click)="copy()" matTooltip="Copiar link" aria-label="Copiar link"><mat-icon>content_copy</mat-icon></button>
        </div>
        <p class="muted">
          @if (meta().share_active) { Activo } @else { Vencido }
          · {{ meta().view_count }} {{ meta().view_count === 1 ? 'visita' : 'visitas' }}
          @if (meta().share_expires_at) { · vence el {{ meta().share_expires_at | date: 'medium' }} } @else { · sin vencimiento }
        </p>
      } @else {
        <p>Generá un link de solo lectura para enviarle el informe al prospecto. Muestra la marca de tu agencia y no incluye notas ni hallazgos descartados.</p>
      }

      <div class="share-options">
        <mat-form-field subscriptSizing="dynamic">
          <mat-label>Vencimiento</mat-label>
          <mat-select [(ngModel)]="expiry">
            <mat-option value="none">Sin vencimiento</mat-option>
            <mat-option value="7">En 7 días</mat-option>
            <mat-option value="30">En 30 días</mat-option>
            <mat-option value="90">En 90 días</mat-option>
            <mat-option value="custom">Elegir fecha</mat-option>
          </mat-select>
        </mat-form-field>
        @if (expiry === 'custom') {
          <mat-form-field subscriptSizing="dynamic">
            <mat-label>Vence el</mat-label>
            <input matInput type="date" [(ngModel)]="customDate" [min]="tomorrow" required />
          </mat-form-field>
        }
      </div>
      <mat-checkbox [(ngModel)]="showCosts">Mostrar costos en el informe</mat-checkbox>
    </mat-dialog-content>
    <mat-dialog-actions>
      @if (meta().share_enabled) {
        <button mat-button color="warn" (click)="revoke()" [disabled]="busy()">Desactivar link</button>
        <button mat-button (click)="save(true)" [disabled]="busy()" matTooltip="El link anterior deja de funcionar">Generar link nuevo</button>
      }
      <span class="spacer"></span>
      <button mat-button (click)="close()" [disabled]="busy()">Cerrar</button>
      <button mat-flat-button color="primary" (click)="save(false)" [disabled]="busy() || (expiry === 'custom' && !customDate)">
        {{ meta().share_enabled ? 'Guardar cambios' : 'Crear link' }}
      </button>
    </mat-dialog-actions>
  `,
  styles: [
    `
      .share-link { display: flex; align-items: center; gap: 8px; }
      .grow { flex: 1; }
      .share-options { display: flex; gap: 12px; flex-wrap: wrap; margin: 16px 0 8px; }
      mat-dialog-actions { display: flex; }
    `,
  ],
})
export class ShareDialogComponent {
  private data = inject<ShareDialogData>(MAT_DIALOG_DATA);
  private ref = inject(MatDialogRef<ShareDialogComponent, ReportMeta>);
  private api = inject(ReportsService);
  private notify = inject(NotifyService);

  meta = signal<ReportMeta>(this.data.meta);
  busy = signal(false);
  expiry: Expiry = this.data.meta.share_expires_at ? 'custom' : 'none';
  customDate = this.data.meta.share_expires_at ? this.data.meta.share_expires_at.slice(0, 10) : '';
  showCosts = this.data.meta.show_costs;
  tomorrow = new Date(Date.now() + 86400000).toISOString().slice(0, 10);

  save(regenerate: boolean): void {
    const options: ShareOptions = { expires_at: this.expiresAt(), show_costs: this.showCosts, regenerate };
    this.run(this.api.share(this.data.auditId, options), regenerate ? 'Se generó un link nuevo. El anterior ya no funciona.' : 'Link guardado.');
  }

  revoke(): void {
    this.run(this.api.revoke(this.data.auditId), 'El link quedó desactivado.');
  }

  copy(): void {
    const url = this.meta().share_url;
    if (url) navigator.clipboard?.writeText(url).then(() => this.notify.ok('Link copiado.'));
  }

  close(): void {
    this.ref.close(this.meta());
  }

  private expiresAt(): string | null {
    if (this.expiry === 'none') return null;
    if (this.expiry === 'custom') return this.customDate ? new Date(`${this.customDate}T23:59:59`).toISOString() : null;
    return new Date(Date.now() + +this.expiry * 86400000).toISOString();
  }

  private run(obs: ReturnType<ReportsService['revoke']>, message: string): void {
    this.busy.set(true);
    obs.subscribe({
      next: (m) => {
        this.busy.set(false);
        this.meta.set(m);
        this.notify.ok(message);
      },
      error: (e) => {
        this.busy.set(false);
        this.notify.error(e);
      },
    });
  }
}
