import { Component, computed, inject, input, output, signal } from '@angular/core';
import { DatePipe, JsonPipe, KeyValuePipe, LowerCasePipe } from '@angular/common';
import { Router } from '@angular/router';
import { MatButtonModule } from '@angular/material/button';
import { MatIconModule } from '@angular/material/icon';
import { MatExpansionModule } from '@angular/material/expansion';
import { MatTooltipModule } from '@angular/material/tooltip';
import { MatDialog } from '@angular/material/dialog';
import { AuditDetail, FindingsService, SitesService } from '../../core/api.services';
import { Finding, FindingStatus, ReportData, Scores, Tech } from '../../core/models';
import { NotifyService } from '../../core/notify.service';
import { DIMENSION_LABELS, SEVERITY_LABELS, ScoreComponent, scoreClass } from '../../shared/score';
import { EFFORT_LABELS, FINDING_STATUS_LABELS, HoursPipe, IMPACT_LABELS, MoneyRangePipe, formatMoneyRange } from '../../shared/format';
import { FindingEditDialogComponent } from './finding-edit-dialog.component';
import { ReportActionsComponent } from '../reports/report-actions.component';
import { ComparisonViewComponent } from '../reports/comparison-view.component';

/**
 * Informe (sección 8.3 del SPEC): mismo orden que el PDF y el link público.
 * Vista interna con [audit]; vista pública de solo lectura con [data] y [publicView].
 */
@Component({
  selector: 'app-audit-result',
  standalone: true,
  imports: [DatePipe, JsonPipe, KeyValuePipe, LowerCasePipe, MatButtonModule, MatIconModule, MatExpansionModule, MatTooltipModule, ScoreComponent, MoneyRangePipe, HoursPipe, ReportActionsComponent, ComparisonViewComponent],
  template: `
    @if (report(); as r) {
      <!-- 1. Encabezado con la marca de la agencia -->
      <header class="report-header" [style.borderColor]="r.agency.primary_color">
        <div class="agency">
          @if (r.agency.logo_url) { <img [src]="r.agency.logo_url" alt="" class="agency-logo" /> }
          <div>
            <div class="agency-name" [style.color]="r.agency.primary_color">{{ r.agency.name }}</div>
            <div class="muted">Auditoría web</div>
          </div>
        </div>
        <span class="spacer"></span>
        @if (publicView()) {
          @if (contactUrl(); as url) {
            <a mat-flat-button color="primary" [href]="url" target="_blank" rel="noopener noreferrer"><mat-icon>mail</mat-icon> Contactar a {{ r.agency.name }}</a>
          }
        } @else if (audit()) {
          <app-report-actions [auditId]="audit()!.id" [meta]="r.report" (updated)="updated.emit($event)" />
          <button mat-stroked-button (click)="reaudit()" [disabled]="busy()"><mat-icon>refresh</mat-icon> Volver a auditar</button>
        }
      </header>

      <div class="page-title">
        <div>
          <h1>{{ r.site.domain }}</h1>
          <div class="muted">
            <a [href]="r.audit.url" target="_blank" rel="noopener noreferrer">{{ r.audit.url }}</a>
            · {{ r.audit.finished_at | date: 'longDate' }}
          </div>
        </div>
      </div>

      @if (r.screenshots.length) {
        <div class="shots">
          @for (s of r.screenshots; track s.device) {
            <figure [class]="'shot shot-' + s.device">
              <img [src]="s.url" [alt]="'Captura ' + (s.device === 'mobile' ? 'en celular' : 'en computadora')" loading="lazy" />
              <figcaption>{{ s.device === 'mobile' ? 'Celular' : 'Computadora' }}</figcaption>
            </figure>
          }
        </div>
      }

      <!-- 2. Puntajes -->
      <section class="section scores">
        <div class="overall" [class]="'overall ' + overallClass()">
          <div class="overall-value">{{ r.audit.scores?.overall ?? '—' }}</div>
          <div>Puntaje general</div>
        </div>
        <div class="dims">
          @for (d of dimensions(); track d.key) {
            <div class="dim"><app-score [value]="d.value" /> <span>{{ d.label }}</span></div>
          }
        </div>
      </section>
      @if (r.ai.ux_justification || r.ai.content_justification) {
        <div class="ai-notes">
          <span class="badge badge-ai">Evaluado con IA</span>
          @if (r.ai.ux_justification) { <p><strong>Experiencia de uso:</strong> {{ r.ai.ux_justification }}</p> }
          @if (r.ai.content_justification) { <p><strong>Contenido:</strong> {{ r.ai.content_justification }}</p> }
        </div>
      } @else if (!r.ai.used) {
        <p class="muted text-small">Experiencia de uso y contenido se evalúan con IA, que no está activada: no forman parte del puntaje general.</p>
      }

      <!-- 3. Resumen ejecutivo (lo redacta la IA o, sin IA, una plantilla con los datos) -->
      @if (r.audit.executive_summary) {
        <section class="section">
          <h2>
            Resumen ejecutivo
            @if (r.ai.summary_by_ai) {
              <span class="badge badge-ai" matTooltip="Redactado por IA a partir de los puntajes y los problemas detectados. Revisalo antes de enviarlo.">Redactado con IA</span>
            } @else {
              <span class="badge status" matTooltip="Armado automáticamente con los puntajes y los problemas detectados, sin IA.">Automático</span>
            }
          </h2>
          <p class="summary">{{ r.audit.executive_summary }}</p>
        </section>
      }

      <!-- 4. Resolvé esto primero -->
      <section class="section">
        <h2>Resolvé esto primero</h2>
        @if (r.top_first.length === 0) {
          <div class="empty"><mat-icon>task_alt</mat-icon><p>No hay problemas pendientes en esta auditoría.</p></div>
        } @else {
          <div class="first-grid">
            @for (f of r.top_first; track f.id) {
              <article class="first-card">
                <div class="first-rank" [style.background]="r.agency.primary_color">{{ f.priority_rank }}</div>
                <h3>{{ f.title }}</h3>
                <p>{{ f.business_explanation }}</p>
                @if (f.ai_written) { <span class="badge badge-ai ai-card-badge">Redactado con IA</span> }
                @if (moveFor(f.id); as m) { <p class="ai-move"><mat-icon inline>swap_vert</mat-icon> {{ moveText(m) }}</p> }
                <dl>
                  <div><dt>Impacto</dt><dd>{{ impactLabels[f.impact] }}</dd></div>
                  <div><dt>Dificultad</dt><dd>{{ effortLabels[f.effort] }}</dd></div>
                  <div><dt>Horas</dt><dd>{{ f.hours_min | hours: f.hours_max }}</dd></div>
                  @if (r.show_costs) { <div><dt>Costo</dt><dd>{{ f.cost_min | moneyRange: f.cost_max : r.agency.currency }}</dd></div> }
                </dl>
              </article>
            }
          </div>
        }
      </section>

      <!-- 5. Top 10 -->
      @if (r.top_table.length) {
        <section class="section">
          <h2>Los {{ r.top_table.length }} problemas más importantes</h2>
          <div class="table-wrap">
            <table class="simple">
              <thead>
                <tr><th>#</th><th>Problema</th><th>Área</th><th>Gravedad</th><th>Dificultad</th><th>Horas</th>@if (r.show_costs) { <th>Costo</th> }</tr>
              </thead>
              <tbody>
                @for (f of r.top_table; track f.id) {
                  <tr>
                    <td class="nowrap">
                      {{ f.priority_rank }}
                      @if (moveFor(f.id); as m) {
                        <mat-icon inline class="ai-move-icon" [matTooltip]="moveText(m)" [attr.aria-label]="moveText(m)">{{ m.delta < 0 ? 'arrow_upward' : 'arrow_downward' }}</mat-icon>
                      }
                    </td>
                    <td>
                      {{ f.title }}
                      @if (f.ai_written) { <span class="badge badge-ai" matTooltip="Título y explicación redactados por IA">IA</span> }
                    </td>
                    <td>{{ dimLabel(f.dimension) }}</td>
                    <td><span [class]="'badge sev-' + f.severity">{{ severityLabels[f.severity] }}</span></td>
                    <td>{{ effortLabels[f.effort] }}</td>
                    <td class="nowrap">{{ f.hours_min | hours: f.hours_max }}</td>
                    @if (r.show_costs) { <td class="nowrap">{{ f.cost_min | moneyRange: f.cost_max : r.agency.currency }}</td> }
                  </tr>
                }
              </tbody>
              <tfoot>
                <tr>
                  <td></td>
                  <td colspan="4">Total de los {{ r.totals.count }} problemas pendientes</td>
                  <td class="nowrap">{{ r.totals.hours_min | hours: r.totals.hours_max }}</td>
                  @if (r.show_costs) { <td class="nowrap">{{ r.totals.cost_min | moneyRange: r.totals.cost_max : r.agency.currency }}</td> }
                </tr>
              </tfoot>
            </table>
          </div>
        </section>
      }

      <!-- 6. Roadmap -->
      @if (r.roadmap.length) {
        <section class="section">
          <h2>Roadmap sugerido</h2>
          <p class="muted">Ordenado por prioridad, con una capacidad de {{ r.roadmap_capacity }} horas por semana.</p>
          <div class="roadmap">
            @for (w of r.roadmap; track w.week) {
              <div class="week" [class.later]="w.week === 0">
                <div class="week-head"><strong>{{ w.label }}</strong><span class="muted">{{ w.hours }} h</span></div>
                <ol>
                  @for (i of w.items; track i.finding_id) { <li><span class="muted">#{{ i.priority_rank }}</span> {{ i.title }}</li> }
                </ol>
              </div>
            }
          </div>
        </section>
      }

      <!-- 7. Detalle por dimensión -->
      <section class="section">
        <h2>Detalle por área</h2>
        @for (group of r.findings_by_dimension | keyvalue: keepOrder; track group.key) {
          <h3 class="dim-title">{{ dimLabel(group.key) }} <span class="muted">({{ group.value.length }})</span></h3>
          <mat-accordion multi>
            @for (f of group.value; track f.id) {
              <mat-expansion-panel [class.dismissed]="f.status === 'dismissed'">
                <mat-expansion-panel-header>
                  <mat-panel-title>
                    <span [class]="'badge sev-' + f.severity">{{ severityLabels[f.severity] }}</span>
                    <span class="f-title">{{ f.title }}</span>
                  </mat-panel-title>
                  <mat-panel-description>
                    @if (f.status !== 'open') { <span class="badge status">{{ statusLabels[f.status] }}</span> }
                    @if (f.is_suggestion) { <span class="badge badge-ai">Sugerencia de IA</span> }
                    @if (f.priority_rank) { <span class="muted">#{{ f.priority_rank }}</span> }
                  </mat-panel-description>
                </mat-expansion-panel-header>
                <p>{{ f.business_explanation }}</p>
                @if (f.fix_suggestion) { <p><strong>Cómo resolverlo:</strong> {{ f.fix_suggestion }}</p> }
                @if (f.is_suggestion && f.evidence?.['zone']) {
                  <p class="muted">Dónde se ve: {{ f.evidence?.['screenshot'] === 'mobile' ? 'captura en celular' : 'captura en computadora' }}, {{ f.evidence?.['zone'] }}.</p>
                }
                <p class="muted">
                  Impacto {{ impactLabels[f.impact] | lowercase }} · Dificultad {{ effortLabels[f.effort] | lowercase }} · {{ f.hours_min | hours: f.hours_max }}
                  @if (r.show_costs) { · {{ money(f) }} }
                  @if (f.edited) { · editado }
                  @if (f.ai_written) { · redactado con IA }
                </p>
                @if (f.technical_detail || hasEvidence(f)) {
                  <details>
                    <summary>Detalle técnico</summary>
                    @if (f.technical_detail) { <p>{{ f.technical_detail }}</p> }
                    @if (hasEvidence(f)) { <pre class="evidence">{{ f.evidence | json }}</pre> }
                  </details>
                }
                @if (!publicView()) {
                <mat-action-row>
                  @if (f.status === 'dismissed') {
                    <button mat-button (click)="setStatus(f, 'open')" [disabled]="busy()"><mat-icon>undo</mat-icon> Restaurar</button>
                  } @else {
                    <button mat-button (click)="setStatus(f, 'dismissed')" [disabled]="busy()"><mat-icon>block</mat-icon> Descartar</button>
                  }
                  <button mat-button color="primary" (click)="edit(f)" [disabled]="busy()"><mat-icon>edit</mat-icon> Editar</button>
                </mat-action-row>
                }
              </mat-expansion-panel>
            }
          </mat-accordion>
        } @empty {
          <p class="muted">No se encontraron problemas.</p>
        }
      </section>

      <!-- 8. Tecnologías y marketing -->
      <section class="section">
        <h2>Tecnologías y marketing detectados</h2>
        @if (techGroups().length === 0) {
          <p class="muted">No se detectaron tecnologías conocidas.</p>
        } @else {
          <div class="tech-grid">
            @for (g of techGroups(); track g.category) {
              <div class="tech-group">
                <div class="muted">{{ g.category }}</div>
                @for (t of g.items; track t.name) {
                  <span class="chip" [matTooltip]="'Detectado por ' + t.evidence">{{ t.name }}@if (t.version) { {{ ' ' + t.version }} }</span>
                }
              </div>
            }
          </div>
        }
      </section>

      <!-- 9. Comparación con la auditoría anterior -->
      @if (r.comparison) {
        <section class="section">
          <h2>Comparación con la auditoría anterior</h2>
          <app-comparison-view [comparison]="r.comparison" />
        </section>
      }

      @if (r.ai.used && r.ai.tokens_in !== undefined) {
        <p class="muted text-small ai-usage">
          Uso de IA (interno): {{ r.ai.model ?? 'modelo sin informar' }} · {{ r.ai.tokens_in }} tokens de entrada y {{ r.ai.tokens_out }} de salida · costo estimado US$ {{ r.ai.cost_usd }}
          @if (r.ai.fallbacks) { · {{ r.ai.fallbacks }} tarea(s) resueltas sin IA por respuestas inválidas }
        </p>
      }

      <!-- 10. Aviso legal -->
      <footer class="disclaimer">{{ r.disclaimer }}</footer>
    } @else {
      <p class="error-box">El informe no está disponible para esta auditoría.</p>
    }
  `,
  styles: [
    `
      .report-header { display: flex; align-items: center; gap: 12px; border-left: 6px solid; background: var(--surface); padding: 14px 18px; border-radius: 8px; margin-bottom: 20px; flex-wrap: wrap; }
      .agency { display: flex; align-items: center; gap: 12px; }
      .agency-logo { max-height: 44px; max-width: 140px; object-fit: contain; }
      .agency-name { font-size: 18px; font-weight: 700; }
      .shots { display: flex; gap: 16px; align-items: flex-start; margin-bottom: 8px; }
      .shot { margin: 0; background: var(--surface); border: 1px solid var(--line); border-radius: 8px; padding: 8px; }
      .shot img { display: block; width: 100%; max-height: 360px; object-fit: cover; object-position: top; border-radius: 4px; }
      .shot-desktop { flex: 3; }
      .shot-mobile { flex: 1; max-width: 200px; }
      figcaption { font-size: 12px; color: var(--muted); margin-top: 6px; text-align: center; }
      .scores { display: flex; gap: 24px; align-items: center; flex-wrap: wrap; }
      .overall { width: 150px; height: 150px; border-radius: 50%; display: grid; place-content: center; text-align: center; font-size: 14px; }
      .overall-value { font-size: 52px; font-weight: 700; line-height: 1; }
      .dims { display: grid; grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); gap: 12px; flex: 1; }
      .dim { display: flex; align-items: center; gap: 10px; background: var(--surface); border: 1px solid var(--line); border-radius: 8px; padding: 10px 12px; }
      .summary { white-space: pre-line; background: var(--surface); border: 1px solid var(--line); border-radius: 8px; padding: 16px; }
      .first-grid { display: grid; gap: 16px; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); }
      .first-card { position: relative; background: var(--surface); border: 1px solid var(--line); border-radius: 10px; padding: 18px 18px 12px; }
      .first-card h3 { margin: 4px 0 8px 40px; font-size: 16px; }
      .first-card p { margin: 0 0 12px; color: var(--muted); font-size: 14px; }
      .first-rank { position: absolute; top: 16px; left: 16px; width: 30px; height: 30px; border-radius: 50%; color: #fff; font-weight: 700; display: grid; place-items: center; }
      dl { display: grid; grid-template-columns: 1fr 1fr; gap: 6px 12px; margin: 0; }
      dt { font-size: 11px; text-transform: uppercase; color: var(--muted); }
      dd { margin: 0; font-weight: 500; }
      .nowrap { white-space: nowrap; }
      .roadmap { display: grid; gap: 12px; grid-template-columns: repeat(auto-fill, minmax(230px, 1fr)); }
      .week { background: var(--surface); border: 1px solid var(--line); border-radius: 8px; padding: 12px; }
      .week.later { border-style: dashed; }
      .week-head { display: flex; justify-content: space-between; margin-bottom: 6px; }
      .week ol { margin: 0; padding-left: 18px; font-size: 14px; }
      .week li { margin: 4px 0; list-style: none; text-indent: -18px; }
      .dim-title { font-size: 16px; font-weight: 500; margin: 20px 0 8px; }
      mat-panel-title { gap: 10px; align-items: center; }
      .f-title { overflow: hidden; text-overflow: ellipsis; }
      mat-panel-description { justify-content: flex-end; gap: 8px; flex-grow: 0; }
      .dismissed .f-title { text-decoration: line-through; color: var(--muted); }
      .badge.status { background: #eceff3; color: var(--muted); }
      details summary { cursor: pointer; color: var(--muted); }
      .evidence { background: #f3f4f7; padding: 10px; border-radius: 6px; font-size: 12px; overflow-x: auto; white-space: pre-wrap; word-break: break-word; }
      .tech-grid { display: grid; gap: 14px; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); }
      .tech-group { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; }
      .tech-group .muted { width: 100%; font-size: 12px; }
      .chip { background: var(--accent-soft); border-radius: 999px; padding: 4px 10px; font-size: 13px; }
      .disclaimer { margin: 36px 0 12px; padding-top: 14px; border-top: 1px solid var(--line); font-size: 12px; color: var(--muted); }
      @media (max-width: 700px) { .shots { flex-direction: column; } .shot-mobile { max-width: none; } .overall { width: 120px; height: 120px; } .overall-value { font-size: 40px; } }
    `,
  ],
})
export class AuditResultComponent {
  audit = input<AuditDetail | null>(null);
  /** Datos del informe sin auditoría (link público). */
  data = input<ReportData | null>(null);
  publicView = input(false);
  updated = output<AuditDetail>();

  private dialog = inject(MatDialog);
  private findings = inject(FindingsService);
  private sites = inject(SitesService);
  private notify = inject(NotifyService);
  private router = inject(Router);

  busy = signal(false);
  impactLabels = IMPACT_LABELS;
  effortLabels = EFFORT_LABELS;
  severityLabels = SEVERITY_LABELS;
  statusLabels = FINDING_STATUS_LABELS;

  report = computed<ReportData | null>(() => this.data() ?? this.audit()?.report ?? null);
  contactUrl = computed(() => {
    const ag = this.report()?.agency;
    if (ag?.contact_email) return 'mailto:' + ag.contact_email;
    if (ag?.website && /^https?:\/\//i.test(ag.website)) return ag.website;
    return null;
  });
  overallClass = computed(() => scoreClass(this.report()?.audit.scores?.overall));
  dimensions = computed(() => {
    const scores: Scores = this.report()?.audit.scores ?? {};
    return (Object.keys(scores) as (keyof Scores)[])
      .filter((k) => k !== 'overall')
      .map((k) => ({ key: k, label: DIMENSION_LABELS[k] ?? k, value: scores[k] }));
  });
  techGroups = computed(() => {
    const groups = new Map<string, Tech[]>();
    for (const t of this.report()?.audit.tech_stack ?? []) {
      groups.set(t.category, [...(groups.get(t.category) ?? []), t]);
    }
    return [...groups.entries()].map(([category, items]) => ({ category, items }));
  });

  keepOrder = (): number => 0;

  private moves = computed(() => new Map((this.report()?.ai?.reorder ?? []).map((m) => [m.finding_id, m])));

  moveFor(id: number): { delta: number; reason: string } | undefined {
    return this.moves().get(id);
  }

  moveText(m: { delta: number; reason: string }): string {
    const n = Math.abs(m.delta);
    const dir = m.delta < 0 ? 'Subió' : 'Bajó';
    return `${dir} ${n} ${n === 1 ? 'posición' : 'posiciones'} por sugerencia de IA: ${m.reason}`;
  }

  dimLabel(key: string): string {
    return DIMENSION_LABELS[key] ?? (key === 'tech' ? 'Tecnologías' : key);
  }

  money(f: Finding): string {
    return formatMoneyRange(f.cost_min, f.cost_max, this.report()?.agency.currency ?? 'USD');
  }

  hasEvidence(f: Finding): boolean {
    return !!f.evidence && Object.keys(f.evidence).length > 0;
  }

  edit(f: Finding): void {
    this.dialog
      .open(FindingEditDialogComponent, { width: '640px', data: f })
      .afterClosed()
      .subscribe((a?: AuditDetail) => {
        if (a) {
          this.updated.emit(a);
          this.notify.ok('Hallazgo guardado. Se recalcularon el ranking, los costos y el roadmap.');
        }
      });
  }

  setStatus(f: Finding, status: FindingStatus): void {
    this.busy.set(true);
    this.findings.update(f.id, { status }).subscribe({
      next: (a) => {
        this.busy.set(false);
        this.updated.emit(a);
        this.notify.ok(status === 'dismissed' ? 'Hallazgo descartado.' : 'Hallazgo restaurado.');
      },
      error: (e) => {
        this.busy.set(false);
        this.notify.error(e);
      },
    });
  }

  reaudit(): void {
    this.busy.set(true);
    const a = this.audit();
    if (!a) return;
    this.sites.audit(a.site_id).subscribe({
      next: (a) => this.router.navigate(['/auditorias', a.id]),
      error: (e) => {
        this.busy.set(false);
        this.notify.error(e);
      },
    });
  }
}
