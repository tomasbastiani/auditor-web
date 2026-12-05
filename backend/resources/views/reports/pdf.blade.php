@php
    /** @var array $r datos de ReportBuilder::build() */
    $cur = $r['agency']['currency'] ?? 'USD';
    $dims = $labels['dimensions'];
    $scores = $r['audit']['scores'] ?? [];
    $date = $r['audit']['finished_at'] ? \Illuminate\Support\Carbon::parse($r['audit']['finished_at'])->locale('es')->translatedFormat('j \d\e F \d\e Y') : '';
    $shots = collect($r['screenshots'])->filter(fn ($s) => $s['url'] !== '')->keyBy('device');
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<title>Informe de auditoría · {{ $r['site']['domain'] }}</title>
<style>
    * { box-sizing: border-box; }
    body { font-family: "Segoe UI", Roboto, Arial, sans-serif; color: #1f2937; font-size: 11px; line-height: 1.45; margin: 0; }
    h1 { font-size: 22px; margin: 0; }
    h2 { font-size: 15px; margin: 22px 0 8px; padding-bottom: 4px; border-bottom: 2px solid {{ $color }}; color: #111827; }
    h3 { font-size: 12px; margin: 12px 0 4px; }
    p { margin: 4px 0; }
    .muted { color: #6b7280; }
    .head { display: flex; align-items: center; gap: 14px; padding-bottom: 10px; border-bottom: 4px solid {{ $color }}; }
    .head img.logo { max-height: 44px; max-width: 160px; }
    .head .agency { font-weight: 700; font-size: 14px; color: {{ $color }}; }
    .head .spacer { flex: 1; }
    .title { margin: 14px 0 10px; }
    .shots { display: flex; gap: 12px; align-items: flex-start; }
    .shots figure { margin: 0; border: 1px solid #e5e7eb; border-radius: 6px; overflow: hidden; }
    .shots .desktop { flex: 3; }
    .shots .mobile { flex: 1; }
    .shots img { width: 100%; display: block; }
    .shots figcaption { font-size: 9px; color: #6b7280; padding: 3px 6px; }
    .scores { display: flex; gap: 16px; align-items: center; page-break-inside: avoid; }
    .overall { width: 110px; height: 110px; border-radius: 50%; border: 8px solid; display: flex; flex-direction: column; align-items: center; justify-content: center; }
    .overall b { font-size: 32px; }
    .dims { display: grid; grid-template-columns: repeat(3, 1fr); gap: 6px 16px; flex: 1; }
    .dim { display: flex; align-items: center; gap: 8px; }
    .pill { display: inline-block; min-width: 30px; text-align: center; padding: 2px 6px; border-radius: 10px; color: #fff; font-weight: 700; }
    .badge { display: inline-block; padding: 1px 6px; border-radius: 8px; font-size: 9px; font-weight: 600; text-transform: uppercase; background: #f3f4f6; color: #374151; }
    .sev-critical { background: #fee2e2; color: #991b1b; } .sev-high { background: #ffedd5; color: #9a3412; }
    .sev-medium { background: #fef3c7; color: #92400e; } .sev-low { background: #e0f2fe; color: #075985; }
    .ai { background: #f3e8ff; color: #6b21a8; }
    .cards { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; }
    .card { border: 1px solid #e5e7eb; border-radius: 6px; padding: 8px 10px; page-break-inside: avoid; }
    .card .rank { display: inline-block; width: 20px; height: 20px; border-radius: 50%; color: #fff; text-align: center; line-height: 20px; font-weight: 700; margin-right: 6px; background: {{ $color }}; }
    .card dl { display: grid; grid-template-columns: 1fr 1fr; gap: 2px 10px; margin: 6px 0 0; }
    .card dt { font-size: 8px; text-transform: uppercase; color: #6b7280; } .card dd { margin: 0; font-weight: 600; }
    table { width: 100%; border-collapse: collapse; }
    th, td { text-align: left; padding: 4px 6px; border-bottom: 1px solid #e5e7eb; vertical-align: top; }
    th { font-size: 9px; text-transform: uppercase; color: #6b7280; }
    tr { page-break-inside: avoid; }
    tfoot td { font-weight: 700; }
    .nowrap { white-space: nowrap; }
    .weeks { display: grid; grid-template-columns: repeat(2, 1fr); gap: 8px; }
    .week { border: 1px solid #e5e7eb; border-radius: 6px; padding: 6px 10px; page-break-inside: avoid; }
    .week ol { margin: 4px 0 0; padding-left: 16px; }
    .finding { border-left: 3px solid #e5e7eb; padding: 4px 10px; margin: 6px 0; page-break-inside: avoid; }
    .chips span { display: inline-block; border: 1px solid #e5e7eb; border-radius: 10px; padding: 1px 8px; margin: 2px; }
    .up { color: #15803d; } .down { color: #b91c1c; }
    .disclaimer { margin-top: 24px; padding-top: 8px; border-top: 1px solid #e5e7eb; font-size: 9px; color: #6b7280; }
    .contact { margin-top: 6px; font-size: 10px; }
</style>
</head>
<body>

{{-- 1. Encabezado --}}
<div class="head">
    @if ($logo)<img class="logo" src="{{ $logo }}" alt="">@endif
    <div class="agency">{{ $r['agency']['name'] }}</div>
    <div class="spacer"></div>
    <div class="muted">Informe de auditoría web</div>
</div>
<div class="title">
    <h1>{{ $r['site']['domain'] }}</h1>
    <div class="muted">{{ $r['audit']['url'] }} · {{ $date }}</div>
</div>
@if ($shots->isNotEmpty())
    <div class="shots">
        @foreach (['desktop' => 'Computadora', 'mobile' => 'Celular'] as $device => $label)
            @if ($shots->has($device))
                <figure class="{{ $device }}"><img src="{{ $shots[$device]['url'] }}" alt=""><figcaption>{{ $label }}</figcaption></figure>
            @endif
        @endforeach
    </div>
@endif

{{-- 2. Puntajes --}}
<h2>Puntajes</h2>
<div class="scores">
    <div class="overall" style="border-color: {{ $fmt->scoreColor($scores['overall'] ?? null) }}">
        <b>{{ $scores['overall'] ?? '—' }}</b><span class="muted">General</span>
    </div>
    <div class="dims">
        @foreach ($scores as $key => $value)
            @continue($key === 'overall')
            <div class="dim"><span class="pill" style="background: {{ $fmt->scoreColor($value) }}">{{ $value }}</span> {{ $dims[$key] ?? $key }}</div>
        @endforeach
    </div>
</div>
@if ($r['ai']['ux_justification'] || $r['ai']['content_justification'])
    <p class="muted" style="margin-top:8px"><span class="badge ai">Evaluado con IA</span>
        @if ($r['ai']['ux_justification']) <b>Experiencia de uso:</b> {{ $r['ai']['ux_justification'] }} @endif
        @if ($r['ai']['content_justification']) <b>Contenido:</b> {{ $r['ai']['content_justification'] }} @endif
    </p>
@endif

{{-- 3. Resumen ejecutivo --}}
@if ($r['audit']['executive_summary'])
    <h2>Resumen ejecutivo @if ($r['ai']['summary_by_ai'])<span class="badge ai">Redactado con IA</span>@endif</h2>
    <p>{{ $r['audit']['executive_summary'] }}</p>
@endif

{{-- 4. Resolvé esto primero --}}
<h2>Resolvé esto primero</h2>
@if (empty($r['top_first']))
    <p class="muted">No hay problemas pendientes en esta auditoría.</p>
@else
    <div class="cards">
        @foreach ($r['top_first'] as $f)
            <div class="card">
                <h3><span class="rank">{{ $f['priority_rank'] }}</span>{{ $f['title'] }}</h3>
                <p>{{ $f['business_explanation'] }}</p>
                @if ($f['is_suggestion'])<span class="badge ai">Sugerencia de IA</span>@endif
                <dl>
                    <div><dt>Impacto</dt><dd>{{ $labels['impact'][$f['impact']] ?? $f['impact'] }}</dd></div>
                    <div><dt>Dificultad</dt><dd>{{ $labels['effort'][$f['effort']] ?? $f['effort'] }}</dd></div>
                    <div><dt>Horas</dt><dd>{{ $fmt->hours($f['hours_min'], $f['hours_max']) }}</dd></div>
                    @if ($r['show_costs'])<div><dt>Costo</dt><dd>{{ $fmt->money($f['cost_min'], $f['cost_max'], $cur) }}</dd></div>@endif
                </dl>
            </div>
        @endforeach
    </div>
@endif

{{-- 5. Top 10 --}}
@if (! empty($r['top_table']))
    <h2>Los {{ count($r['top_table']) }} problemas más importantes</h2>
    <table>
        <thead><tr><th>#</th><th>Problema</th><th>Área</th><th>Gravedad</th><th>Dificultad</th><th>Horas</th>@if ($r['show_costs'])<th>Costo</th>@endif</tr></thead>
        <tbody>
        @foreach ($r['top_table'] as $f)
            <tr>
                <td>{{ $f['priority_rank'] }}</td>
                <td>{{ $f['title'] }} @if ($f['is_suggestion'])<span class="badge ai">IA</span>@endif</td>
                <td>{{ $dims[$f['dimension']] ?? $f['dimension'] }}</td>
                <td><span class="badge sev-{{ $f['severity'] }}">{{ $labels['severity'][$f['severity']] ?? $f['severity'] }}</span></td>
                <td>{{ $labels['effort'][$f['effort']] ?? $f['effort'] }}</td>
                <td class="nowrap">{{ $fmt->hours($f['hours_min'], $f['hours_max']) }}</td>
                @if ($r['show_costs'])<td class="nowrap">{{ $fmt->money($f['cost_min'], $f['cost_max'], $cur) }}</td>@endif
            </tr>
        @endforeach
        </tbody>
        <tfoot><tr>
            <td></td><td colspan="4">Total de los {{ $r['totals']['count'] }} problemas pendientes</td>
            <td class="nowrap">{{ $fmt->hours($r['totals']['hours_min'], $r['totals']['hours_max']) }}</td>
            @if ($r['show_costs'])<td class="nowrap">{{ $fmt->money($r['totals']['cost_min'], $r['totals']['cost_max'], $cur) }}</td>@endif
        </tr></tfoot>
    </table>
@endif

{{-- 6. Roadmap --}}
@if (! empty($r['roadmap']))
    <h2>Roadmap sugerido</h2>
    <p class="muted">Ordenado por prioridad, con una capacidad de {{ $r['roadmap_capacity'] }} horas por semana.</p>
    <div class="weeks">
        @foreach ($r['roadmap'] as $w)
            <div class="week">
                <b>{{ $w['label'] }}</b> <span class="muted">· {{ $fmt->number($w['hours']) }} h</span>
                <ol>@foreach ($w['items'] as $i)<li>{{ $i['title'] }}</li>@endforeach</ol>
            </div>
        @endforeach
    </div>
@endif

{{-- 7. Detalle por área --}}
<h2>Detalle por área</h2>
@forelse ($r['findings_by_dimension'] as $dim => $items)
    <h3>{{ $dims[$dim] ?? $dim }} <span class="muted">({{ count($items) }})</span></h3>
    @foreach ($items as $f)
        <div class="finding">
            <b>{{ $f['title'] }}</b>
            <span class="badge sev-{{ $f['severity'] }}">{{ $labels['severity'][$f['severity']] ?? $f['severity'] }}</span>
            @if ($f['is_suggestion'])<span class="badge ai">Sugerencia de IA</span>@endif
            <p>{{ $f['business_explanation'] }}</p>
            @if ($f['fix_suggestion'])<p><b>Cómo resolverlo:</b> {{ $f['fix_suggestion'] }}</p>@endif
            @if ($f['technical_detail'])<p class="muted">Detalle técnico: {{ $f['technical_detail'] }}</p>@endif
            <p class="muted">{{ $fmt->hours($f['hours_min'], $f['hours_max']) }}@if ($r['show_costs']) · {{ $fmt->money($f['cost_min'], $f['cost_max'], $cur) }}@endif</p>
        </div>
    @endforeach
@empty
    <p class="muted">No se encontraron problemas.</p>
@endforelse

{{-- 8. Tecnologías y marketing --}}
<h2>Tecnologías y marketing detectados</h2>
@if (empty($r['audit']['tech_stack']))
    <p class="muted">No se detectaron tecnologías conocidas.</p>
@else
    @foreach (collect($r['audit']['tech_stack'])->groupBy('category') as $category => $techs)
        <p class="chips"><span class="muted" style="border:0">{{ $category }}:</span>@foreach ($techs as $t)<span>{{ $t['name'] }}@if (! empty($t['version'])) {{ $t['version'] }}@endif</span>@endforeach</p>
    @endforeach
@endif

{{-- 9. Comparación con la auditoría anterior --}}
@if ($r['comparison'])
    @php $c = $r['comparison']; @endphp
    <h2>Comparación con la auditoría anterior</h2>
    <p class="muted">Respecto de la auditoría del {{ \Illuminate\Support\Carbon::parse($c['other']['finished_at'] ?? $c['other']['created_at'])->format('d/m/Y') }}.</p>
    <table>
        <thead><tr><th>Puntaje</th><th>Antes</th><th>Ahora</th><th>Diferencia</th></tr></thead>
        <tbody>
        @foreach ($c['score_diff'] as $key => $d)
            <tr>
                <td>{{ $dims[$key] ?? $key }}</td>
                <td>{{ $c['other']['scores'][$key] ?? '—' }}</td>
                <td>{{ $c['base']['scores'][$key] ?? '—' }}</td>
                <td class="{{ $d > 0 ? 'up' : ($d < 0 ? 'down' : '') }}">{{ $d === null ? '—' : ($d > 0 ? '+'.$d : $d) }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
    <p><b>Resueltos ({{ count($c['resolved']) }}):</b> {{ collect($c['resolved'])->pluck('title')->implode(' · ') ?: 'ninguno' }}</p>
    <p><b>Nuevos ({{ count($c['new']) }}):</b> {{ collect($c['new'])->pluck('title')->implode(' · ') ?: 'ninguno' }}</p>
    <p><b>Siguen pendientes:</b> {{ count($c['persistent']) }}</p>
@endif

{{-- 10. Aviso legal --}}
<div class="disclaimer">
    {{ $r['disclaimer'] }}
    @if ($r['agency']['contact_email'] || $r['agency']['contact_phone'] || $r['agency']['website'])
        <div class="contact">
            {{ $r['agency']['name'] }}
            @if ($r['agency']['contact_email']) · {{ $r['agency']['contact_email'] }} @endif
            @if ($r['agency']['contact_phone']) · {{ $r['agency']['contact_phone'] }} @endif
            @if ($r['agency']['website']) · {{ $r['agency']['website'] }} @endif
        </div>
    @endif
</div>
</body>
</html>
