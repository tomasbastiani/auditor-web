import { Component, OnInit, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { MAT_DIALOG_DATA, MatDialog, MatDialogModule, MatDialogRef } from '@angular/material/dialog';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { MatButtonModule } from '@angular/material/button';
import { MatIconModule } from '@angular/material/icon';
import { MatSlideToggleModule } from '@angular/material/slide-toggle';
import { UsersService } from '../../core/api.services';
import { User } from '../../core/models';
import { NotifyService, errorMessage, fieldErrors } from '../../core/notify.service';

@Component({
  selector: 'app-users-settings',
  standalone: true,
  imports: [MatButtonModule, MatIconModule, MatSlideToggleModule],
  template: `
    <div class="row head">
      <p class="muted">Los miembros pueden auditar, editar hallazgos y compartir informes. No pueden cambiar la marca, la tarifa ni los usuarios.</p>
      <span class="spacer"></span>
      <button mat-flat-button color="primary" (click)="open()"><mat-icon>person_add</mat-icon> Agregar miembro</button>
    </div>
    @if (error()) { <p class="error-box">{{ error() }}</p> }
    <div class="table-wrap">
      <table class="simple">
        <thead><tr><th>Nombre</th><th>Email</th><th>Rol</th><th>Activo</th><th></th></tr></thead>
        <tbody>
          @for (u of users(); track u.id) {
            <tr [class.inactive]="!u.is_active">
              <td>{{ u.name }}</td>
              <td>{{ u.email }}</td>
              <td>{{ u.role === 'owner' ? 'Responsable' : 'Miembro' }}</td>
              <td>
                @if (u.role !== 'owner') {
                  <mat-slide-toggle [checked]="u.is_active" (change)="toggle(u, $event.checked)" [attr.aria-label]="'Activar a ' + u.name" />
                } @else { — }
              </td>
              <td class="actions">
                @if (u.role !== 'owner') {
                  <button mat-icon-button (click)="open(u)" aria-label="Editar"><mat-icon>edit</mat-icon></button>
                  <button mat-icon-button (click)="remove(u)" aria-label="Eliminar"><mat-icon>delete</mat-icon></button>
                }
              </td>
            </tr>
          }
        </tbody>
      </table>
    </div>
  `,
  styles: [
    `
      .head { margin-bottom: 12px; }
      .head p { margin: 0; flex: 1 1 320px; }
      table.simple { width: 100%; border-collapse: collapse; font-size: 14px; }
      table.simple th, table.simple td { padding: 8px 12px; border-bottom: 1px solid var(--line); text-align: left; }
      table.simple th { font-size: 12px; color: var(--muted); font-weight: 500; }
      .inactive td { color: var(--muted); }
      .actions { text-align: right; white-space: nowrap; }
    `,
  ],
})
export class UsersSettingsComponent implements OnInit {
  private api = inject(UsersService);
  private dialog = inject(MatDialog);
  private notify = inject(NotifyService);
  users = signal<User[]>([]);
  error = signal<string | null>(null);

  ngOnInit(): void {
    this.load();
  }

  load(): void {
    this.api.list().subscribe({ next: (r) => this.users.set(r.data), error: (e) => this.error.set(errorMessage(e)) });
  }

  open(user?: User): void {
    this.dialog.open(UserDialogComponent, { width: '460px', data: user ?? null }).afterClosed().subscribe((ok) => ok && this.load());
  }

  toggle(u: User, active: boolean): void {
    this.api.update(u.id, { is_active: active }).subscribe({
      next: () => {
        this.notify.ok(active ? 'Usuario activado.' : 'Usuario desactivado: se cerraron sus sesiones.');
        this.load();
      },
      error: (e) => {
        this.notify.error(e);
        this.load();
      },
    });
  }

  remove(u: User): void {
    if (!confirm(`¿Eliminar a ${u.name}? No se puede deshacer. Si solo querés quitarle el acceso, desactivalo.`)) return;
    this.api.remove(u.id).subscribe({ next: () => this.load(), error: (e) => this.notify.error(e) });
  }
}

@Component({
  selector: 'app-user-dialog',
  standalone: true,
  imports: [FormsModule, MatDialogModule, MatFormFieldModule, MatInputModule, MatButtonModule],
  template: `
    <h2 mat-dialog-title>{{ data ? 'Editar miembro' : 'Nuevo miembro' }}</h2>
    <mat-dialog-content>
      @if (error()) { <p class="error-box">{{ error() }}</p> }
      <mat-form-field class="full"><mat-label>Nombre</mat-label><input matInput [(ngModel)]="name" maxlength="120" /></mat-form-field>
      <mat-form-field class="full"><mat-label>Email</mat-label><input matInput type="email" [(ngModel)]="email" />
        @if (errors()['email']) { <mat-hint class="hint-error">{{ errors()['email'] }}</mat-hint> }</mat-form-field>
      <mat-form-field class="full">
        <mat-label>{{ data ? 'Nueva contraseña (opcional)' : 'Contraseña' }}</mat-label>
        <input matInput type="password" [(ngModel)]="password" autocomplete="new-password" />
        <mat-hint>Mínimo 8 caracteres.</mat-hint>
        @if (errors()['password']) { <mat-hint class="hint-error">{{ errors()['password'] }}</mat-hint> }
      </mat-form-field>
    </mat-dialog-content>
    <mat-dialog-actions align="end">
      <button mat-button mat-dialog-close>Cancelar</button>
      <button mat-flat-button color="primary" (click)="save()" [disabled]="saving() || !name.trim() || !email.trim() || (!data && !password)">Guardar</button>
    </mat-dialog-actions>
  `,
})
export class UserDialogComponent {
  data = inject<User | null>(MAT_DIALOG_DATA);
  private ref = inject(MatDialogRef<UserDialogComponent>);
  private api = inject(UsersService);
  saving = signal(false);
  error = signal<string | null>(null);
  errors = signal<Record<string, string>>({});
  name = this.data?.name ?? '';
  email = this.data?.email ?? '';
  password = '';

  save(): void {
    this.saving.set(true);
    const body = { name: this.name.trim(), email: this.email.trim(), password: this.password || null };
    const req = this.data ? this.api.update(this.data.id, body) : this.api.create({ ...body, password: this.password });
    req.subscribe({
      next: () => this.ref.close(true),
      error: (e) => {
        this.saving.set(false);
        this.errors.set(fieldErrors(e));
        this.error.set(errorMessage(e));
      },
    });
  }
}
