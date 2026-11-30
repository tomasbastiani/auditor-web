import { Component, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { Router, RouterLink } from '@angular/router';
import { MatCardModule } from '@angular/material/card';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { MatButtonModule } from '@angular/material/button';
import { MatProgressBarModule } from '@angular/material/progress-bar';
import { AuthService } from '../../core/auth.service';
import { errorMessage, fieldErrors } from '../../core/notify.service';

@Component({
  selector: 'app-register',
  standalone: true,
  imports: [ReactiveFormsModule, RouterLink, MatCardModule, MatFormFieldModule, MatInputModule, MatButtonModule, MatProgressBarModule],
  template: `
    <div class="auth-page">
      <mat-card class="auth-card">
        @if (loading()) { <mat-progress-bar mode="indeterminate" /> }
        <mat-card-header>
          <mat-card-title>Crear cuenta de agencia</mat-card-title>
          <mat-card-subtitle>Auditá sitios de clientes y prospectos con tu marca</mat-card-subtitle>
        </mat-card-header>
        <mat-card-content>
          @if (error()) { <p class="error-box" role="alert">{{ error() }}</p> }
          <form [formGroup]="form" (ngSubmit)="submit()">
            <mat-form-field class="full">
              <mat-label>Nombre de la agencia</mat-label>
              <input matInput formControlName="agency_name" required />
              @if (errors()['agency_name']) { <mat-error>{{ errors()['agency_name'] }}</mat-error> }
            </mat-form-field>
            <mat-form-field class="full">
              <mat-label>Tu nombre</mat-label>
              <input matInput formControlName="name" required />
            </mat-form-field>
            <mat-form-field class="full">
              <mat-label>Email</mat-label>
              <input matInput type="email" formControlName="email" autocomplete="username" required />
              @if (errors()['email']) { <mat-hint class="hint-error">{{ errors()['email'] }}</mat-hint> }
            </mat-form-field>
            <mat-form-field class="full">
              <mat-label>Contraseña (mínimo 8 caracteres)</mat-label>
              <input matInput type="password" formControlName="password" autocomplete="new-password" required />
            </mat-form-field>
            <mat-form-field class="full">
              <mat-label>Repetí la contraseña</mat-label>
              <input matInput type="password" formControlName="password_confirmation" autocomplete="new-password" required />
            </mat-form-field>
            <button mat-flat-button color="primary" class="full" type="submit" [disabled]="form.invalid || loading()">Crear cuenta</button>
          </form>
        </mat-card-content>
        <mat-card-actions align="end">
          <a mat-button routerLink="/login">Ya tengo cuenta</a>
        </mat-card-actions>
      </mat-card>
    </div>
  `,
})
export class RegisterComponent {
  private fb = inject(FormBuilder);
  private auth = inject(AuthService);
  private router = inject(Router);
  loading = signal(false);
  error = signal<string | null>(null);
  errors = signal<Record<string, string>>({});

  form = this.fb.nonNullable.group({
    agency_name: ['', Validators.required],
    name: ['', Validators.required],
    email: ['', [Validators.required, Validators.email]],
    password: ['', [Validators.required, Validators.minLength(8)]],
    password_confirmation: ['', Validators.required],
  });

  submit(): void {
    if (this.form.invalid) return;
    const v = this.form.getRawValue();
    if (v.password !== v.password_confirmation) {
      this.error.set('Las contraseñas no coinciden.');
      return;
    }
    this.loading.set(true);
    this.error.set(null);
    this.auth.register(v).subscribe({
      next: () => this.router.navigate(['/']),
      error: (e) => {
        this.loading.set(false);
        this.errors.set(fieldErrors(e));
        this.error.set(errorMessage(e, 'No se pudo crear la cuenta.'));
      },
    });
  }
}
