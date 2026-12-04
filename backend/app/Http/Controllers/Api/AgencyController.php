<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\AgencyResource;
use App\Models\Agency;
use App\Services\Report\ReportPlanner;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Datos, marca, tarifa y capacidad de la agencia (solo owner). */
class AgencyController extends Controller
{
    public function show(Request $request)
    {
        return new AgencyResource($this->agency($request));
    }

    public function update(Request $request, ReportPlanner $planner)
    {
        $agency = $this->agency($request);
        $limits = config('auditor.agency_limits');

        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'primary_color' => ['sometimes', 'required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'contact_email' => ['sometimes', 'nullable', 'email', 'max:150'],
            'contact_phone' => ['sometimes', 'nullable', 'string', 'max:50'],
            'website' => ['sometimes', 'nullable', 'url', 'max:255'],
            'timezone' => ['sometimes', 'required', 'timezone'],
            'currency' => ['sometimes', 'required', Rule::in($limits['currencies'])],
            'hourly_rate' => ['sometimes', 'required', 'numeric', 'min:0', 'max:'.$limits['max_hourly_rate']],
            'weekly_capacity_hours' => ['sometimes', 'required', 'integer', 'min:1', 'max:'.$limits['max_weekly_capacity_hours']],
        ], [
            'primary_color.regex' => 'El color tiene que tener el formato #RRGGBB.',
        ], [
            'name' => 'nombre', 'primary_color' => 'color', 'contact_email' => 'email de contacto',
            'contact_phone' => 'teléfono', 'website' => 'sitio web', 'timezone' => 'zona horaria',
            'currency' => 'moneda', 'hourly_rate' => 'tarifa por hora', 'weekly_capacity_hours' => 'capacidad semanal',
        ]);

        if (isset($data['primary_color'])) {
            $data['primary_color'] = strtoupper($data['primary_color']);
        }
        $agency->fill($data);
        $recalc = $agency->isDirty(['hourly_rate', 'weekly_capacity_hours']);
        $agency->save();

        // Costos y roadmap dependen de la tarifa y la capacidad: se recalculan los informes
        if ($recalc) {
            $planner->recalculateAgency($agency);
        }

        return new AgencyResource($agency->fresh());
    }

    public function uploadLogo(Request $request)
    {
        $agency = $this->agency($request);
        $cfg = config('auditor.logo');
        $request->validate([
            'logo' => ['required', 'file', 'mimes:'.implode(',', $cfg['mimes']), 'max:'.$cfg['max_kb']],
        ], [], ['logo' => 'logo']);

        $file = $request->file('logo');
        $ext = strtolower($file->getClientOriginalExtension() ?: $file->extension());
        if ($ext === 'svg' && ! self::svgIsSafe((string) file_get_contents($file->getRealPath()))) {
            throw ValidationException::withMessages(['logo' => 'El SVG tiene scripts o contenido externo. Subí un PNG o JPG, o un SVG simple.']);
        }

        $disk = Storage::disk(config('auditor.disk'));
        if ($agency->logo_path) {
            $disk->delete($agency->logo_path);
        }
        $path = 'logos/'.$agency->id.'-'.bin2hex(random_bytes(6)).'.'.($ext === 'jpeg' ? 'jpg' : $ext);
        $disk->put($path, (string) file_get_contents($file->getRealPath()));
        $agency->forceFill(['logo_path' => $path])->save();

        return new AgencyResource($agency->fresh());
    }

    public function deleteLogo(Request $request)
    {
        $agency = $this->agency($request);
        if ($agency->logo_path) {
            Storage::disk(config('auditor.disk'))->delete($agency->logo_path);
            $agency->forceFill(['logo_path' => null])->save();
        }

        return new AgencyResource($agency->fresh());
    }

    /** Logo público (se usa en el informe y en el link compartido). */
    public function logo(string $slug)
    {
        $agency = Agency::where('slug', $slug)->firstOrFail();
        $disk = Storage::disk(config('auditor.disk'));
        abort_unless($agency->logo_path && $disk->exists($agency->logo_path), 404);

        $ext = strtolower(pathinfo($agency->logo_path, PATHINFO_EXTENSION));
        $type = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'svg' => 'image/svg+xml'][$ext] ?? 'application/octet-stream';

        return response($disk->get($agency->logo_path), 200, [
            'Content-Type' => $type,
            'Cache-Control' => 'public, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
            // Un SVG abierto directamente no puede ejecutar nada
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; sandbox",
        ]);
    }

    /** Rechaza SVG con scripts, manejadores de eventos o referencias externas. */
    public static function svgIsSafe(string $svg): bool
    {
        if (! str_contains($svg, '<svg')) {
            return false;
        }

        return ! preg_match('/<\s*(script|foreignObject|iframe|embed|object)\b|\son[a-z]+\s*=|javascript:|<!ENTITY|(href|src)\s*=\s*["\']\s*(https?:|\/\/|data:text)/i', $svg);
    }

    private function agency(Request $request): Agency
    {
        return Agency::findOrFail($request->user()->agency_id);
    }
}
