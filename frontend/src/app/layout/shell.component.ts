import { Component, computed, inject } from '@angular/core';
import { RouterLink, RouterLinkActive, RouterOutlet } from '@angular/router';
import { BreakpointObserver } from '@angular/cdk/layout';
import { toSignal } from '@angular/core/rxjs-interop';
import { map } from 'rxjs';
import { MatSidenavModule } from '@angular/material/sidenav';
import { MatToolbarModule } from '@angular/material/toolbar';
import { MatListModule } from '@angular/material/list';
import { MatIconModule } from '@angular/material/icon';
import { MatButtonModule } from '@angular/material/button';
import { MatMenuModule } from '@angular/material/menu';
import { AuthService } from '../core/auth.service';

interface NavItem {
  path: string;
  label: string;
  icon: string;
  ownerOnly?: boolean;
  exact?: boolean;
}

@Component({
  selector: 'app-shell',
  standalone: true,
  imports: [RouterOutlet, RouterLink, RouterLinkActive, MatSidenavModule, MatToolbarModule, MatListModule, MatIconModule, MatButtonModule, MatMenuModule],
  template: `
    <mat-sidenav-container class="shell">
      <mat-sidenav #nav [mode]="isMobile() ? 'over' : 'side'" [opened]="!isMobile()" class="shell-nav">
        <div class="brand" [style.borderColor]="auth.agency()?.primary_color">
          @if (auth.agency()?.logo_url) {
            <img [src]="auth.agency()!.logo_url" alt="" class="brand-logo" />
          }
          <div>
            <div class="brand-app">Auditor Web</div>
            <div class="brand-agency">{{ auth.agency()?.name }}</div>
          </div>
        </div>
        <mat-nav-list>
          @for (item of items(); track item.path) {
            <a mat-list-item [routerLink]="item.path" routerLinkActive="active-link" [routerLinkActiveOptions]="{ exact: !!item.exact }" (click)="isMobile() && nav.close()">
              <mat-icon matListItemIcon>{{ item.icon }}</mat-icon>
              <span matListItemTitle>{{ item.label }}</span>
            </a>
          }
        </mat-nav-list>
      </mat-sidenav>
      <mat-sidenav-content>
        <mat-toolbar class="shell-toolbar">
          @if (isMobile()) {
            <button mat-icon-button (click)="nav.toggle()" aria-label="Abrir menú"><mat-icon>menu</mat-icon></button>
          }
          <span class="spacer"></span>
          <button mat-button [matMenuTriggerFor]="userMenu">
            <mat-icon>account_circle</mat-icon>
            {{ auth.user()?.name }}
          </button>
          <mat-menu #userMenu="matMenu">
            <div class="menu-info">{{ auth.user()?.email }} · {{ auth.isOwner() ? 'Responsable' : 'Miembro' }}</div>
            <button mat-menu-item (click)="auth.logout()"><mat-icon>logout</mat-icon>Cerrar sesión</button>
          </mat-menu>
        </mat-toolbar>
        <main class="shell-main">
          <router-outlet />
        </main>
      </mat-sidenav-content>
    </mat-sidenav-container>
  `,
  styles: [
    `
      .shell { height: 100vh; }
      .shell-nav { width: 240px; border-right: 1px solid var(--line); }
      .brand { display: flex; gap: 10px; align-items: center; padding: 18px 16px; border-left: 4px solid; margin: 8px 8px 4px; }
      .brand-logo { width: 36px; height: 36px; object-fit: contain; }
      .brand-app { font-weight: 700; font-size: 16px; }
      .brand-agency { font-size: 13px; color: var(--muted); }
      .shell-toolbar { background: var(--surface); border-bottom: 1px solid var(--line); position: sticky; top: 0; z-index: 5; }
      .spacer { flex: 1; }
      .shell-main { padding: 24px; max-width: 1200px; margin: 0 auto; }
      .active-link { background: var(--accent-soft) !important; }
      .menu-info { padding: 8px 16px; font-size: 12px; color: var(--muted); }
      @media (max-width: 700px) { .shell-main { padding: 16px; } }
    `,
  ],
})
export class ShellComponent {
  auth = inject(AuthService);
  private bp = inject(BreakpointObserver);
  isMobile = toSignal(this.bp.observe('(max-width: 900px)').pipe(map((r) => r.matches)), { initialValue: false });

  private all: NavItem[] = [
    { path: '/', label: 'Nueva auditoría', icon: 'travel_explore', exact: true },
    { path: '/panel', label: 'Panel', icon: 'dashboard' },
    { path: '/sitios', label: 'Sitios', icon: 'language' },
    { path: '/prospectos', label: 'Prospectos', icon: 'groups' },
    { path: '/configuracion', label: 'Configuración', icon: 'settings', ownerOnly: true },
  ];
  items = computed(() => this.all.filter((i) => !i.ownerOnly || this.auth.isOwner()));
}
