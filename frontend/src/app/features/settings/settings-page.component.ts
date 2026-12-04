import { Component } from '@angular/core';
import { MatTabsModule } from '@angular/material/tabs';
import { AgencySettingsComponent } from './agency-settings.component';
import { UsersSettingsComponent } from './users-settings.component';
import { CatalogSettingsComponent } from './catalog-settings.component';

@Component({
  selector: 'app-settings-page',
  standalone: true,
  imports: [MatTabsModule, AgencySettingsComponent, UsersSettingsComponent, CatalogSettingsComponent],
  template: `
    <div class="page-title"><h1>Configuración</h1></div>
    <mat-tab-group animationDuration="0ms">
      <mat-tab label="Agencia y marca"><div class="tab"><app-agency-settings /></div></mat-tab>
      <mat-tab label="Usuarios"><ng-template matTabContent><div class="tab"><app-users-settings /></div></ng-template></mat-tab>
      <mat-tab label="Catálogo de hallazgos"><ng-template matTabContent><div class="tab"><app-catalog-settings /></div></ng-template></mat-tab>
    </mat-tab-group>
  `,
  styles: [`.tab { padding: 20px 2px; }`],
})
export class SettingsPageComponent {}
