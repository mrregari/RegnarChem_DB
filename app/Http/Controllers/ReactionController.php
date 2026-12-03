<?php

namespace App\Http\Controllers;

use App\Support\ForkContext;

use App\Models\Reaction;
use App\Models\Reagent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ReactionController extends Controller
{
    public function index(Request $request): View
    {
        $data = $request->validate([
            'reagent' => ['nullable', 'integer', 'exists:reagents,id'],
            'quantity' => ['nullable', 'numeric', 'min:0.01', 'max:10000'],
        ]);
        $source = ForkContext::selected($request);
        $sourceLabels = [];
        foreach (config('game_sources', []) as $key => $definition) {
            $label = is_array($definition) && is_string($definition['name'] ?? null)
                ? $definition['name']
                : ucfirst((string) $key);
            $sourceLabels[(string) $key] = $label;
            $sourceLabels[$label] = $label;
        }
        $selectedSourceLabel = $source ? ($sourceLabels[$source] ?? $source) : null;
        $reagents = Reagent::where('status', 'published')->visibleInFork($source)->orderBy('name')->get();
        $selected = isset($data['reagent']) ? $reagents->firstWhere('id', (int) $data['reagent']) : null;
        abort_if(isset($data['reagent']) && ! $selected, 404);
        $reaction = $selected?->reactions()->where('status', 'published')->visibleInFork($source)->orderByRaw('CASE WHEN source_fork = ? THEN 0 WHEN source_fork = ? THEN 1 ELSE 2 END', [$source ?? '', 'vanilla'])->first();
        $quantity = (float) ($data['quantity'] ?? 1);
        $ingredientAmounts = is_array($reaction?->ingredients) ? $reaction->ingredients : [];
        $productAmount = (float) ($reaction?->product_amount ?? 0);
        if ($reaction && $productAmount <= 0) {
            $reaction = null;
            $ingredientAmounts = [];
        }
        $ingredients = $reaction ? Reagent::where('status', 'published')->visibleInFork($source)->whereIn('id', array_keys($ingredientAmounts))
            ->get()->map(fn ($ingredient) => [
                'name' => $ingredient->name,
                'quantity' => round((float) ($ingredientAmounts[$ingredient->id] ?? 0) * $quantity / $productAmount, 4),
            ]) : collect();
        if ($reaction && $ingredients->count() !== count($ingredientAmounts)) {
            $reaction = null;
            $ingredients = collect();
        }

        return view('reactions.index', compact('reagents', 'selected', 'reaction', 'quantity', 'ingredients', 'selectedSourceLabel'));
    }
}
