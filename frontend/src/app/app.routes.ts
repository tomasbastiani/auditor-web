import { Routes } from '@angular/router';
import { authGuard, guestGuard, ownerGuard } from './core/guards';

export const routes: Routes = [
  { path: 'login', canActivate: [guestGuard], loadComponent: () => import('./features/auth/login.component').then((m) => m.LoginComponent), title: 'Ingresar · Auditor Web' },
  { path: 'registro', canActivate: [guestGuard], loadComponent: () => import('./features/auth/register.component').then((m) => m.RegisterComponent), title: 'Crear cuenta · Auditor Web' },
  // Informe compartido: público, sin sesión ni menú
  { path: 'informe/:token', loadComponent: () => import('./features/reports/public-report.component').then((m) => m.PublicReportComponent), title: 'Informe de auditoría' },
  {
    path: '',
    canActivate: [authGuard],
    loadComponent: () => import('./layout/shell.component').then((m) => m.ShellComponent),
    children: [
      { path: '', loadComponent: () => import('./features/audits/new-audit.component').then((m) => m.NewAuditComponent), title: 'Nueva auditoría · Auditor Web' },
      { path: 'panel', loadComponent: () => import('./features/dashboard/dashboard.component').then((m) => m.DashboardComponent), title: 'Panel · Auditor Web' },
      { path: 'auditorias/:id', loadComponent: () => import('./features/audits/audit-page.component').then((m) => m.AuditPageComponent), title: 'Auditoría · Auditor Web' },
      { path: 'sitios', loadComponent: () => import('./features/sites/sites-list.component').then((m) => m.SitesListComponent), title: 'Sitios · Auditor Web' },
      { path: 'sitios/:id', loadComponent: () => import('./features/sites/site-detail.component').then((m) => m.SiteDetailComponent), title: 'Sitio · Auditor Web' },
      { path: 'configuracion', canActivate: [ownerGuard], loadComponent: () => import('./features/settings/settings-page.component').then((m) => m.SettingsPageComponent), title: 'Configuración · Auditor Web' },
      { path: 'prospectos', loadComponent: () => import('./features/prospects/prospects-list.component').then((m) => m.ProspectsListComponent), title: 'Prospectos · Auditor Web' },
    ],
  },
  { path: '**', redirectTo: '' },
];
