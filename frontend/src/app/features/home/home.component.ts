import { Component, inject } from '@angular/core';
import { AuthService } from '../../core/auth.service';

@Component({
  selector: 'app-home',
  standalone: true,
  template: `<h1>Hola, {{ auth.user()?.name }}</h1><p>Bienvenido a Auditor Web.</p>`,
})
export class HomeComponent {
  auth = inject(AuthService);
}
