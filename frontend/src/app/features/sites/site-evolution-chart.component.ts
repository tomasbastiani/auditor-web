import { Component, computed, input } from '@angular/core';
import { formatDate } from '@angular/common';
import { NgChartsModule } from 'ng2-charts';
import { CategoryScale, Chart, ChartConfiguration, Legend, LineController, LineElement, LinearScale, PointElement, Tooltip } from 'chart.js';
import { AuditSummary } from '../../core/models';
import { DIMENSION_LABELS } from '../../shared/score';

Chart.register(LineController, LineElement, PointElement, LinearScale, CategoryScale, Tooltip, Legend);

const SERIES: { key: string; color: string; width: number }[] = [
  { key: 'overall', color: '#4338ca', width: 3 },
  { key: 'performance', color: '#0891b2', width: 1.5 },
  { key: 'seo', color: '#65a30d', width: 1.5 },
  { key: 'accessibility', color: '#d97706', width: 1.5 },
  { key: 'security', color: '#dc2626', width: 1.5 },
  { key: 'ux', color: '#9333ea', width: 1.5 },
  { key: 'content', color: '#db2777', width: 1.5 },
];

/** Gráfico de evolución del puntaje general y por dimensión de las auditorías completas de un sitio. */
@Component({
  selector: 'app-site-evolution-chart',
  standalone: true,
  imports: [NgChartsModule],
  template: `
    @if (points().length < 2) {
      <p class="muted">El gráfico de evolución aparece cuando el sitio tiene al menos dos auditorías completas.</p>
    } @else {
      <div class="chart-box">
        <canvas baseChart type="line" [data]="chartData()" [options]="options" aria-label="Evolución de los puntajes del sitio"></canvas>
      </div>
    }
  `,
  styles: [`.chart-box { position: relative; height: 300px; }`],
})
export class SiteEvolutionChartComponent {
  history = input.required<AuditSummary[]>();

  points = computed(() =>
    this.history()
      .filter((a) => a.status === 'completed' && a.scores)
      .sort((a, b) => (a.finished_at ?? a.created_at).localeCompare(b.finished_at ?? b.created_at)),
  );

  chartData = computed<ChartConfiguration<'line'>['data']>(() => {
    const pts = this.points();
    const days = pts.map((a) => (a.finished_at ?? a.created_at).slice(0, 10));
    // Si hay dos auditorías el mismo día, se agrega la hora para distinguirlas
    const sameDay = new Set(days).size < days.length;
    const scores = pts.map((a) => (a.scores ?? {}) as Record<string, number | null | undefined>);
    return {
      labels: pts.map((a) => formatDate(a.finished_at ?? a.created_at, sameDay ? 'd MMM yy HH:mm' : 'd MMM yy', 'es-AR')),
      datasets: SERIES.filter((s) => scores.some((sc) => sc[s.key] != null)).map((s) => ({
        label: DIMENSION_LABELS[s.key] ?? s.key,
        data: scores.map((sc) => sc[s.key] ?? null),
        borderColor: s.color,
        backgroundColor: s.color,
        borderWidth: s.width,
        pointRadius: s.key === 'overall' ? 4 : 2,
        tension: 0.25,
        spanGaps: true,
        hidden: !['overall', 'performance', 'seo', 'accessibility', 'security'].includes(s.key),
      })),
    };
  });

  options: ChartConfiguration<'line'>['options'] = {
    responsive: true,
    maintainAspectRatio: false,
    scales: { y: { min: 0, max: 100, ticks: { stepSize: 25 } } },
    plugins: { legend: { position: 'bottom', labels: { boxWidth: 12 } } },
  };
}
