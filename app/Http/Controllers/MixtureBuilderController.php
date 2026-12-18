<?php

namespace App\Http\Controllers;

use App\Models\Reagent;
use App\Services\Chemistry\MixturePlanner;
use App\Support\ForkContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class MixtureBuilderController extends Controller
{
    public function index(Request $request): View
    {
        $source = ForkContext::selected($request, 'chemistry');
        $reagents = Reagent::query()->where('status', 'published')->visibleInFork($source)
            ->with('category')->orderBy('name')->get(['id', 'name', 'upstream_id', 'category_id', 'source_fork', 'extra_data']);

        return view('tools.mixture-builder', compact('reagents'));
    }

    public function plan(Request $request, MixturePlanner $planner): JsonResponse
    {
        $data = $request->validate([
            'total_volume' => ['required', 'numeric', 'gt:0', 'max:100000'],
            'dose_volume' => ['sometimes', 'required', 'numeric', 'gte:0.0001', 'lte:total_volume'],
            'components' => ['required', 'array', 'min:1', 'max:20'],
            'components.*.reagent_id' => ['required', 'integer', 'distinct', 'exists:reagents,id'],
            'components.*.ratio' => ['required', 'numeric', 'gt:0', 'max:100000'],
        ]);

        return response()->json($planner->plan($request, $data['components'], (float) $data['total_volume'],
            isset($data['dose_volume']) ? (float) $data['dose_volume'] : null));
    }
}
