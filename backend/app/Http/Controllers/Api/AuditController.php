<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreAuditRequest;
use App\Http\Resources\AuditResource;
use App\Models\Audit;
use App\Models\AuditScreenshot;
use App\Models\Site;
use App\Services\Audit\AuditRequester;
use App\Services\Report\ReportBuilder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class AuditController extends Controller
{
    public function index(Request $request)
    {
        $this->authorize('viewAny', Audit::class);
        $q = Audit::query()->with('site')->latest();
        if ($request->filled('site_id')) {
            $q->where('site_id', $request->integer('site_id'));
        }
        if ($request->filled('status')) {
            $q->where('status', $request->query('status'));
        }
        if ($request->filled('from')) {
            $q->whereDate('created_at', '>=', $request->query('from'));
        }
        if ($request->filled('to')) {
            $q->whereDate('created_at', '<=', $request->query('to'));
        }

        return AuditResource::collection($q->paginate($this->perPage($request)));
    }

    public function store(StoreAuditRequest $request, AuditRequester $requester)
    {
        $this->authorize('create', Audit::class);
        $audit = $requester->requestForUrl($request->user(), $request->input('url'), $request->input('prospect_id'));

        return (new AuditResource($audit->load('site', 'screenshots')))->response()->setStatusCode(201);
    }

    public function storeForSite(StoreAuditRequest $request, Site $site, AuditRequester $requester)
    {
        $this->authorize('update', $site);
        $audit = $requester->requestForSite($request->user(), $site, $request->input('url'));

        return (new AuditResource($audit->load('site', 'screenshots')))->response()->setStatusCode(201);
    }

    public function show(Audit $audit, ReportBuilder $reports)
    {
        $this->authorize('view', $audit);
        $audit->load('site', 'screenshots');

        return self::detail($audit, $reports);
    }

    /** Detalle de la auditoría; si está completa, incluye el informe. */
    public static function detail(Audit $audit, ReportBuilder $reports): AuditResource
    {
        $report = $audit->status === Audit::STATUS_COMPLETED ? $reports->build($audit) : null;

        return (new AuditResource($audit))->withReport($report);
    }

    public function retry(Audit $audit, AuditRequester $requester)
    {
        $this->authorize('update', $audit);
        $requester->retry($audit);

        return new AuditResource($audit->fresh(['site', 'screenshots']));
    }

    /** Sirve la captura sin exponer la ruta (URL firmada y temporal). */
    public function screenshot(int $audit, string $device)
    {
        $shot = AuditScreenshot::where('audit_id', $audit)->where('device', $device)->firstOrFail();
        $disk = Storage::disk(config('auditor.disk'));
        abort_unless($disk->exists($shot->path), 404);

        return response($disk->get($shot->path), 200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
