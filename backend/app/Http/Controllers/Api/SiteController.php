<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\SiteRequest;
use App\Http\Resources\AuditResource;
use App\Http\Resources\SiteResource;
use App\Models\Site;
use App\Services\Security\UnsafeUrlException;
use App\Services\Security\UrlGuard;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class SiteController extends Controller
{
    public function index(Request $request)
    {
        $this->authorize('viewAny', Site::class);
        $q = Site::query()->with(['prospect', 'audits' => fn ($a) => $a->select('id', 'site_id', 'status', 'scores', 'finished_at')])
            ->withCount('audits')->latest('updated_at');
        if ($s = $request->query('search')) {
            $q->where(fn ($w) => $w->where('domain', 'like', "%{$s}%")->orWhere('label', 'like', "%{$s}%"));
        }
        if ($p = $request->query('prospect_id')) {
            $q->where('prospect_id', $p);
        }

        return SiteResource::collection($q->paginate($this->perPage($request)));
    }

    public function store(SiteRequest $request, UrlGuard $guard)
    {
        $this->authorize('create', Site::class);
        $url = $this->normalizedUrl($guard, $request->input('url'));
        $domain = Site::normalizeDomain(parse_url($url, PHP_URL_HOST));
        if (Site::where('domain', $domain)->exists()) {
            throw ValidationException::withMessages(['url' => 'Ese dominio ya está cargado como sitio.']);
        }
        $site = Site::create([
            'domain' => $domain,
            'start_url' => $url,
            'label' => $request->input('label'),
            'prospect_id' => $request->input('prospect_id'),
        ]);

        return (new SiteResource($site->load('prospect')))->response()->setStatusCode(201);
    }

    /** Incluye el historial resumido de auditorías. */
    public function show(Request $request, Site $site)
    {
        $this->authorize('view', $site);
        $site->load(['prospect', 'audits' => fn ($q) => $q->latest()])->loadCount('audits');

        return response()->json(array_merge(
            (new SiteResource($site))->resolve($request),
            ['history' => AuditResource::collection($site->audits)->resolve($request)]
        ));
    }

    public function update(SiteRequest $request, Site $site, UrlGuard $guard)
    {
        $this->authorize('update', $site);
        $data = $request->only(['label', 'prospect_id']);
        if ($request->filled('url')) {
            $url = $this->normalizedUrl($guard, $request->input('url'));
            if (Site::normalizeDomain(parse_url($url, PHP_URL_HOST)) !== $site->domain) {
                throw ValidationException::withMessages(['url' => 'La URL tiene que ser del dominio '.$site->domain.'.']);
            }
            $data['start_url'] = $url;
        }
        $site->update($data);

        return new SiteResource($site->load('prospect'));
    }

    public function destroy(Site $site)
    {
        $this->authorize('delete', $site);
        $site->delete();

        return response()->noContent();
    }

    private function normalizedUrl(UrlGuard $guard, string $raw): string
    {
        try {
            return $guard->validate($raw);
        } catch (UnsafeUrlException $e) {
            throw ValidationException::withMessages(['url' => $e->getMessage()]);
        }
    }
}
