<?php

namespace App\Http\Controllers;

use App\Http\Requests\ResourceSettingsRequest;
use App\Models\Resource;
use App\Services\ResourceSettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class ResourceSettingsController extends Controller
{
    public function index(): View
    {
        return view('admin.resources.index', ['resources' => Resource::orderBy('name')->orderBy('id')->simplePaginate(20)]);
    }

    public function create(): View
    {
        return $this->form(new Resource);
    }

    public function store(ResourceSettingsRequest $request, ResourceSettingsService $settings): RedirectResponse
    {
        $settings->create($request->attributesForResource(), $request->openingHours());

        return redirect()->route('admin.resources.index')->with('status', '資源已新增。');
    }

    public function edit(Resource $resource): View
    {
        $hours = $resource->openingHours()->orderBy('weekday')->orderBy('opens_at')->get()
            ->map->only(['weekday', 'opens_at', 'closes_at'])->all();

        return $this->form($resource, $resource->only(['name', 'type', 'max_duration_minutes']), $hours);
    }

    public function update(
        ResourceSettingsRequest $request,
        Resource $resource,
        ResourceSettingsService $settings,
    ): View|RedirectResponse {
        $attributes = $request->attributesForResource();
        $hours = $request->openingHours();
        $preview = $settings->update($resource, $attributes, $hours, $request->validated('confirmation'));

        if ($preview !== null) {
            return $this->form($resource, $attributes, $hours, $preview);
        }

        return redirect()->route('admin.resources.index')->with('status', '資源設定已更新。');
    }

    private function form(Resource $resource, array $attributes = [], array $hours = [], ?array $preview = null): View
    {
        return view('admin.resources.form', compact('resource', 'attributes', 'hours', 'preview'));
    }
}
