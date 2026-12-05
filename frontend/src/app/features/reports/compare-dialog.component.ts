import { Component, OnInit, inject, signal } from '@angular/core';
import { MAT_DIALOG_DATA, MatDialogModule } from '@angular/material/dialog';
import { MatButtonModule } from '@angular/material/button';
import { MatProgressBarModule } from '@angular/material/progress-bar';
import { AuditsService } from '../../core/api.services';
import { Comparison } from '../../core/models';
import { errorMessage } from '../../core/notify.service';
import { ComparisonViewComponent } from './comparison-view.component';

/** Compara dos auditorías elegidas: data.baseId (la más nueva) contra data.otherId. */
@Component({
  selector: 'app-compare-dialog',
  standalone: true,
  imports: [MatDialogModule, MatButtonModule, MatProgressBarModule, ComparisonViewComponent],
  template: `
    <h2 mat-dialog-title>Comparar auditorías</h2>
    <mat-dialog-content>
      @if (comparison(); as c) {
        <app-comparison-view [comparison]="c" />
      } @else if (error()) {
        <p class="error-box">{{ error() }}</p>
      } @else {
        <mat-progress-bar mode="indeterminate" />
      }
    </mat-dialog-content>
    <mat-dialog-actions align="end"><button mat-button mat-dialog-close>Cerrar</button></mat-dialog-actions>
  `,
})
export class CompareDialogComponent implements OnInit {
  private data = inject<{ baseId: number; otherId: number }>(MAT_DIALOG_DATA);
  private api = inject(AuditsService);
  comparison = signal<Comparison | null>(null);
  error = signal<string | null>(null);

  ngOnInit(): void {
    this.api.compare(this.data.baseId, this.data.otherId).subscribe({
      next: (c) => this.comparison.set(c),
      error: (e) => this.error.set(errorMessage(e, 'No se pudo comparar las auditorías.')),
    });
  }
}
