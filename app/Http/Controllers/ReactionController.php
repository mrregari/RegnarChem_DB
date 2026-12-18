<?php

namespace App\Http\Controllers;

use App\Support\ForkContext;
use App\Support\GameReactionGraph;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;

class ReactionController extends Controller
{
    public function index(Request $request): View
    {
        $data = $request->validate([
            'reagent' => ['nullable', 'integer', 'min:1'],
            'recipe' => ['nullable', 'integer', 'min:1'],
            'quantity' => ['nullable', 'numeric', 'min:0.01', 'max:10000'],
            'q' => ['nullable', 'string', 'max:100'],
            'by' => ['nullable', 'in:all,product,ingredient'],
        ]);
        $source = ForkContext::selected($request, 'chemistry');
        $sourceLabels = [];
        foreach (config('game_sources', []) as $key => $definition) {
            $sourceLabels[$key] = $definition['name'] ?? $key;
        }
        $selectedSourceLabel = $source ? ($sourceLabels[$source] ?? $source) : null;
        $graph = GameReactionGraph::load($source);
        $reagents = collect($graph->reagents())->values();
        $selected = isset($data['reagent']) ? $graph->reagent((int) $data['reagent']) : null;
        abort_if(isset($data['reagent']) && ! $selected, 404);
        $recipeId = isset($data['recipe']) ? (int) $data['recipe'] : null;
        $requested = $selected && $recipeId ? $graph->recipe($recipeId, (int) $selected->id) : null;
        $calculationSource = $source ?: ($requested['source'] ?? $selected?->source_fork);
        $calculationGraph = $calculationSource && $calculationSource !== $source ? GameReactionGraph::load($calculationSource) : $graph;
        $alternatives = $selected ? $calculationGraph->recipesFor((int) $selected->id) : [];
        $reaction = $selected && $recipeId ? $calculationGraph->recipe($recipeId, (int) $selected->id) : null;
        $recipeUnavailable = $recipeId !== null && $reaction === null;
        $reaction ??= $alternatives[0] ?? null;
        $quantity = (float) ($data['quantity'] ?? 1);
        $ingredients = [];
        if ($reaction && $reaction['state'] === 'available') {
            foreach ($reaction['inputs'] as $input) {
                $ingredients[] = $input + ['quantity' => $input['role'] === 'catalyst'
                    ? $input['amount'] : round($input['amount'] * $quantity / $reaction['yield'], 4)];
            }
        }
        $q = trim((string) ($data['q'] ?? ''));
        $by = $data['by'] ?? 'all';
        $rows = $graph->search($q, $by);
        $perPage = 24;
        $page = max(1, $request->integer('page', 1));
        // Ограничиваем номер страницы последней страницей, чтобы избежать переполнения.
        $page = min($page, max(1, (int) ceil(count($rows) / $perPage)));
        $directory = new LengthAwarePaginator(array_slice($rows, ($page - 1) * $perPage, $perPage), count($rows), $perPage, $page, ['path' => $request->url()]);
        $directory->withQueryString();
        return view('reactions.index', compact('reagents', 'selected', 'reaction', 'quantity', 'ingredients', 'selectedSourceLabel', 'calculationSource', 'alternatives', 'recipeUnavailable', 'directory', 'q', 'by'));
    }
}
