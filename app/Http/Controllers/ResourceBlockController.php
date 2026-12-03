<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreResourceBlockRequest;
use App\Models\Resource;
use App\Services\BlockResourceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Date;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ResourceBlockController extends Controller
{
    public function create(Resource $resource): View
    {
        return $this->form($resource);
    }

    public function store(
        StoreResourceBlockRequest $request,
        Resource $resource,
        BlockResourceService $blockResource,
    ): View|RedirectResponse {
        [$start, $end] = $request->selectedTimes();

        try {
            $preview = $blockResource->handle(
                $request->user(),
                $resource,
                $start,
                $end,
                $request->validated('reason'),
                $request->validated('confirmation'),
            );
        } catch (ValidationException $exception) {
            return redirect()->route('admin.resources.blocks.create', $resource)
                ->withErrors($exception->errors())->withInput($request->safe()->except('confirmation'));
        }

        if ($preview !== null) {
            return $this->form($resource, $request->safe()->except('confirmation'), $preview);
        }

        return redirect()->route('admin.resources.blocks.create', $resource)->with('status', '臨時停用已生效。');
    }

    private function form(Resource $resource, array $input = [], ?array $preview = null): View
    {
        $now = Date::now(Resource::TIMEZONE)->toImmutable();
        $start = $now->floorMinutes(Resource::SLOT_MINUTES);
        $end = $start->addMinutes(Resource::SLOT_MINUTES);
        $fields = $input + [
            'start_date' => $start->toDateString(),
            'start_time' => $start->format('H:i'),
            'end_date' => $end->toDateString(),
            'end_time' => $end->format('H:i'),
            'reason' => '',
        ];
        $blocks = $resource->blocks()->where('ends_at', '>', $now->utc())
            ->orderBy('starts_at')->orderBy('id')->simplePaginate(10);

        return view('admin.resources.blocks', compact('resource', 'fields', 'preview', 'blocks'));
    }
}
