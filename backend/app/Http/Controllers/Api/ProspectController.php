<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ProspectRequest;
use App\Http\Resources\ProspectResource;
use App\Models\Prospect;
use Illuminate\Http\Request;

class ProspectController extends Controller
{
    public function index(Request $request)
    {
        $this->authorize('viewAny', Prospect::class);
        $q = Prospect::query()->withCount('sites')->latest();
        if ($s = $request->query('search')) {
            $q->where(fn ($w) => $w->where('name', 'like', "%{$s}%")->orWhere('company', 'like', "%{$s}%"));
        }
        if ($status = $request->query('status')) {
            $q->where('status', $status);
        }

        return ProspectResource::collection($q->paginate($this->perPage($request)));
    }

    public function store(ProspectRequest $request)
    {
        $this->authorize('create', Prospect::class);
        $prospect = Prospect::create($request->validated());

        return (new ProspectResource($prospect))->response()->setStatusCode(201);
    }

    public function show(Prospect $prospect)
    {
        $this->authorize('view', $prospect);

        return new ProspectResource($prospect->load(['sites.audits'])->loadCount('sites'));
    }

    public function update(ProspectRequest $request, Prospect $prospect)
    {
        $this->authorize('update', $prospect);
        $prospect->update($request->validated());

        return new ProspectResource($prospect->loadCount('sites'));
    }

    public function destroy(Prospect $prospect)
    {
        $this->authorize('delete', $prospect);
        $prospect->delete();

        return response()->noContent();
    }
}
