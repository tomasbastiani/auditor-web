import { Component, OnInit, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { MatSelectModule } from '@angular/material/select';
import { MatButtonModule } from '@angular/material/button';
import { MatIconModule } from '@angular/material/icon';
import { MatProgressBarModule } from '@angular/material/progress-bar';
import { AgencyService } from '../../core/api.services';
import { AuthService } from '../../core/auth.service';
import { Agency } from '../../core/models';
import { NotifyService, errorMessage, fieldErrors } from '../../core/notify.service';
import { formatMoney } from '../../shared/format';

const CURRENCIES = ['USD', 'ARS', 'EUR', 'BRL', 'CLP', 'MXN', 'UYU', 'COP', 'PEN'];

@Component({
  selector: 'app-agency-settings',
  standalone: true,
  imports: [FormsModule, MatFormFieldModule, MatInputModule, MatSelectModule, MatButtonModule, MatIconModule, MatProgressBarModule],
  template: `
    @if (!agency()) {
      @if (error()) { <p class="error-box">{{ error() }}</p> } @else { <mat-progress-bar mode="indeterminate" /> }
    } @else {
      <h3>Vista previa del encabezado del informe</h3>
      <div class="preview" [style.borderColor]="form.primary_color">
        @if (agency()!.logo_url) { <img [src]="agency()!.logo_url" alt="" /> }
        <div>
          <div class="preview-name" [style.color]="form.primary_color">{{ form.name || 'Tu agencia' }}</div>
          <div class="muted">{{ contactLine() }}</div>
        </div>
      </div>

      <div class="row logo-row">
        <input #file type="file" accept=".png,.jpg,.jpeg,.svg" hidden (change)="upload(file)" />
        <button mat-stroked-button (click)="file.click()" [disabled]="busy()"><mat-icon>upload</mat-icon> {{ agency()!.logo_url ? 'Cambiar logo' : 'Subir logo' }}</button>
        @if (agency()!.logo_url) { <button mat-button (click)="removeLogo()" [disabled]="busy()">Quitar logo</button> }
        <span class="muted small">PNG, JPG o SVG de hasta 1 MB.</span>
      </div>

      <h3>Marca y contacto</h3>
      <div class="grid">
        <mat-form-field><mat-label>Nombre de la agencia</mat-label><input matInput [(ngModel)]="form.name" maxlength="150" />
          @if (errors()['name']) { <mat-hint class="hint-error">{{ errors()['name'] }}</mat-hint> }</mat-form-field>
        <mat-form-field>
          <mat-label>Color principal</mat-label>
          <input matInput [(ngModel)]="form.primary_color" maxlength="7" placeholder="#1E40AF" />
          <input matSuffix type="color" class="color" [(ngModel)]="form.primary_color" aria-label="Elegir color" />
          @if (errors()['primary_color']) { <mat-hint class="hint-error">{{ errors()['primary_color'] }}</mat-hint> }
        </mat-form-field>
        <mat-form-field><mat-label>Email de contacto</mat-label><input matInput type="email" [(ngModel)]="form.contact_email" />
          @if (errors()['contact_email']) { <mat-hint class="hint-error">{{ errors()['contact_email'] }}</mat-hint> }</mat-form-field>
        <mat-form-field><mat-label>Teléfono</mat-label><input matInput [(ngModel)]="form.contact_phone" maxlength="50" /></mat-form-field>
        <mat-form-field><mat-label>Sitio web</mat-label><input matInput [(ngModel)]="form.website" placeholder="https://" />
          @if (errors()['website']) { <mat-hint class="hint-error">{{ errors()['website'] }}</mat-hint> }</mat-form-field>
      </div>

      <h3>Tarifa y capacidad</h3>
      <p class="muted small">Los costos de los informes se calculan con la tarifa y el roadmap con la capacidad semanal. Al cambiarlas se recalculan todas las auditorías.</p>
      <div class="grid">
        <mat-form-field>
          <mat-label>Moneda</mat-label>
          <mat-select [(ngModel)]="form.currency">@for (c of currencies; track c) { <mat-option [value]="c">{{ c }}</mat-option> }</mat-select>
        </mat-form-field>
        <mat-form-field>
          <mat-label>Tarifa por hora</mat-label>
          <input matInput type="number" min="0" [(ngModel)]="form.hourly_rate" />
          <mat-hint>{{ rateHint() }}</mat-hint>
          @if (errors()['hourly_rate']) { <mat-hint class="hint-error">{{ errors()['hourly_rate'] }}</mat-hint> }
        </mat-form-field>
        <mat-form-field>
          <mat-label>Horas por semana para el roadmap</mat-label>
          <input matInput type="number" min="1" max="168" [(ngModel)]="form.weekly_capacity_hours" />
          @if (errors()['weekly_capacity_hours']) { <mat-hint class="hint-error">{{ errors()['weekly_capacity_hours'] }}</mat-hint> }
        </mat-form-field>
      </div>
      <p class="muted small">Límite de auditorías por mes: {{ agency()!.monthly_audit_limit }}.</p>

      <div class="row">
        <span class="spacer"></span>
        <button mat-flat-button color="primary" (click)="save()" [disabled]="busy()">Guardar cambios</button>
      </div>
    }
  `,
  styles: [
    `
      h3 { font-size: 16px; font-weight: 500; margin: 24px 0 10px; }
      h3:first-child { margin-top: 0; }
      .grid { display: grid; gap: 4px 16px; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); }
      .preview { display: flex; align-items: center; gap: 12px; border-left: 6px solid; background: var(--surface); padding: 14px 18px; border-radius: 8px; max-width: 560px; }
      .preview img { max-height: 44px; max-width: 140px; object-fit: contain; }
      .preview-name { font-size: 18px; font-weight: 700; }
      .logo-row { margin: 12px 0 4px; }
      .small { font-size: 12px; }
      .color { width: 32px; height: 28px; border: 0; padding: 0; background: none; cursor: pointer; margin-right: 8px; }
    `,
  ],
})
export class AgencySettingsComponent implements OnInit {
  private api = inject(AgencyService);
  private auth = inject(AuthService);
  private notify = inject(NotifyService);

  agency = signal<Agency | null>(null);
  error = signal<string | null>(null);
  errors = signal<Record<string, string>>({});
  busy = signal(false);
  currencies = CURRENCIES;
  form = {
    name: '',
    primary_color: '#1E40AF',
    contact_email: '' as string | null,
    contact_phone: '' as string | null,
    website: '' as string | null,
    currency: 'USD',
    hourly_rate: 0,
    weekly_capacity_hours: 10,
  };

  contactLine = computed(() => {
    const a = this.agency();
    return a ? [a.contact_email, a.contact_phone, a.website].filter(Boolean).join(' · ') : '';
  });

  ngOnInit(): void {
    this.api.get().subscribe({ next: (a) => this.apply(a), error: (e) => this.error.set(errorMessage(e)) });
  }

  rateHint(): string {
    const rate = Number(this.form.hourly_rate) || 0;
    return `Un trabajo de 2 a 4 horas: ${formatMoney(rate * 2, this.form.currency)} – ${formatMoney(rate * 4, this.form.currency)}`;
  }

  save(): void {
    this.busy.set(true);
    this.errors.set({});
    this.api
      .update({
        ...this.form,
        contact_email: this.form.contact_email || null,
        contact_phone: this.form.contact_phone || null,
        website: this.form.website || null,
        hourly_rate: Number(this.form.hourly_rate),
        weekly_capacity_hours: Number(this.form.weekly_capacity_hours),
      })
      .subscribe({
        next: (a) => {
          this.apply(a);
          this.busy.set(false);
          this.notify.ok('Configuración guardada.');
        },
        error: (e) => {
          this.busy.set(false);
          this.errors.set(fieldErrors(e));
          this.notify.error(e);
        },
      });
  }

  upload(input: HTMLInputElement): void {
    const file = input.files?.[0];
    input.value = '';
    if (!file) return;
    if (file.size > 1024 * 1024) {
      this.notify.error(null, 'El logo no puede pesar más de 1 MB.');
      return;
    }
    this.busy.set(true);
    this.api.uploadLogo(file).subscribe({
      next: (a) => {
        this.busy.set(false);
        this.agency.set(a);
        this.auth.updateAgency(a);
        this.notify.ok('Logo actualizado.');
      },
      error: (e) => {
        this.busy.set(false);
        this.notify.error(e, 'No se pudo subir el logo.');
      },
    });
  }

  removeLogo(): void {
    this.busy.set(true);
    this.api.deleteLogo().subscribe({
      next: (a) => {
        this.busy.set(false);
        this.agency.set(a);
        this.auth.updateAgency(a);
      },
      error: (e) => {
        this.busy.set(false);
        this.notify.error(e);
      },
    });
  }

  private apply(a: Agency): void {
    this.agency.set(a);
    this.auth.updateAgency(a);
    this.form = {
      name: a.name,
      primary_color: a.primary_color,
      contact_email: a.contact_email,
      contact_phone: a.contact_phone,
      website: a.website,
      currency: a.currency,
      hourly_rate: a.hourly_rate,
      weekly_capacity_hours: a.weekly_capacity_hours,
    };
  }
}
