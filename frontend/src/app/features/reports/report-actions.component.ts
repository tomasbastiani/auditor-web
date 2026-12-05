import { Component, DestroyRef, OnInit, inject, input, output, signal } from '@angular/core';
import { MatButtonModule } from '@angular/material/button';
import { MatIconModule } from '@angular/material/icon';
import { MatProgressSpinnerModule } from '@angular/material/progress-spinner';
import { MatTooltipModule } from '@angular/material/tooltip';
import { MatDialog } from '@angular/material/dialog';
import { AuditDetail, AuditsService, ReportsService } from '../../core/api.services';
import { ReportMeta } from '../../core/models';
import { NotifyService } from '../../core/notify.service';
import { ShareDialogComponent, ShareDialogData } from './share-dialog.component';

/** Botones "Descargar PDF" y "Compartir link" del informe interno. */
@Component({
  selector: 'app-report-actions',
  standalone: true,
  imports: [MatButtonModule, MatIconModule, MatProgressSpinnerModule, MatTooltipModule],
  template: `
    @switch (meta()?.pdf_status) {
      @case ('pending') {
        <button mat-stroked-button disabled><mat-spinner diameter="16" class="inline-spinner" /> Generando PDF…</button>
      }
      @case ('ready') {
        <button mat-stroked-button (click)="download()" [disabled]="busy()"><mat-icon>download</mat-icon> Descargar PDF</button>
        <button
          mat-icon-button
          (click)="generate()"
          [disabled]="busy()"
          [class.stale]="meta()!.pdf_stale"
          [matTooltip]="meta()!.pdf_stale ? 'El informe cambió desde que se generó el PDF. Regeneralo.' : 'Regenerar PDF'"
          aria-label="Regenerar PDF"
        >
          <mat-icon>{{ meta()!.pdf_stale ? 'sync_problem' : 'sync' }}</mat-icon>
        </button>
      }
      @case ('failed') {
        <button mat-stroked-button color="warn" (click)="generate()" [disabled]="busy()" matTooltip="No se pudo generar el PDF"><mat-icon>refresh</mat-icon> Reintentar PDF</button>
      }
      @default {
        <button mat-stroked-button (click)="generate()" [disabled]="busy()"><mat-icon>picture_as_pdf</mat-icon> Generar PDF</button>
      }
    }
    <button mat-stroked-button (click)="share()" [disabled]="busy()">
      <mat-icon>{{ meta()?.share_active ? 'link' : 'share' }}</mat-icon>
      {{ meta()?.share_active ? 'Link activo' : 'Compartir link' }}
    </button>
  `,
  styles: [`:host { display: inline-flex; gap: 8px; align-items: center; flex-wrap: wrap; } .inline-spinner { display: inline-block; margin-right: 6px; vertical-align: middle; } .stale { color: #b45309; }`],
})
export class ReportActionsComponent implements OnInit {
  auditId = input.required<number>();
  meta = input<ReportMeta | null | undefined>(null);
  updated = output<AuditDetail>();

  private reports = inject(ReportsService);
  private audits = inject(AuditsService);
  private notify = inject(NotifyService);
  private dialog = inject(MatDialog);
  private timer: ReturnType<typeof setTimeout> | null = null;
  busy = signal(false);

  constructor() {
    inject(DestroyRef).onDestroy(() => this.timer && clearTimeout(this.timer));
  }

  ngOnInit(): void {
    // Si se abre el informe mientras el PDF se está generando, se sigue consultando
    if (this.meta()?.pdf_status === 'pending') this.poll();
  }

  generate(): void {
    this.busy.set(true);
    this.reports.generatePdf(this.auditId()).subscribe({
      next: () => {
        this.busy.set(false);
        this.refresh(true);
      },
      error: (e) => {
        this.busy.set(false);
        this.notify.error(e);
      },
    });
  }

  download(): void {
    this.busy.set(true);
    this.reports.downloadPdf(this.auditId()).subscribe({
      next: (res) => {
        this.busy.set(false);
        const name = /filename="([^"]+)"/.exec(res.headers.get('Content-Disposition') ?? '')?.[1] ?? 'informe.pdf';
        const url = URL.createObjectURL(res.body as Blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = name;
        a.click();
        setTimeout(() => URL.revokeObjectURL(url), 1000);
      },
      error: (e) => {
        this.busy.set(false);
        this.notify.error(e, 'No se pudo descargar el PDF.');
      },
    });
  }

  share(): void {
    const meta = this.meta() ?? emptyMeta();
    this.dialog
      .open<ShareDialogComponent, ShareDialogData, ReportMeta>(ShareDialogComponent, { width: '560px', disableClose: true, data: { auditId: this.auditId(), meta } })
      .afterClosed()
      .subscribe(() => this.refresh(false));
  }

  /** Recarga la auditoría y, si el PDF sigue generándose, vuelve a consultar cada 3 segundos. */
  private refresh(notifyWhenReady: boolean): void {
    this.audits.get(this.auditId()).subscribe({
      next: (a) => {
        this.updated.emit(a);
        const status = a.report?.report?.pdf_status;
        if (status === 'pending') {
          this.poll(notifyWhenReady);
        } else if (notifyWhenReady && status === 'ready') {
          this.notify.ok('El PDF está listo para descargar.');
        } else if (notifyWhenReady && status === 'failed') {
          this.notify.error(null, 'No se pudo generar el PDF. Probá de nuevo.');
        }
      },
    });
  }

  private poll(notifyWhenReady = true): void {
    if (this.timer) clearTimeout(this.timer);
    this.timer = setTimeout(() => this.refresh(notifyWhenReady), 3000);
  }
}

function emptyMeta(): ReportMeta {
  return { pdf_status: null, pdf_generated_at: null, pdf_stale: false, share_enabled: false, share_active: false, share_url: null, share_expires_at: null, show_costs: true, view_count: 0 };
}
