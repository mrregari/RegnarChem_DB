<?php

namespace App\Http\Controllers;

use App\Models\OrdnanceRecipe;
use App\Models\OrdnanceRecipeFavorite;
use App\Models\OrdnanceRecipeRating;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class OrdnanceRecipeController extends Controller
{
    public function index(Request $request): View
    {
        $requestedScope = (string) $request->query('scope', 'public');
        $scope = $request->user() && in_array($requestedScope, ['mine', 'favorites'], true) ? $requestedScope : 'public';
        $sort = $request->validate(['sort' => ['nullable', 'in:top,month,new']])['sort'] ?? 'top';
        $query = OrdnanceRecipe::query()->with('user:id,name')->withCount('ratings')->withAvg('ratings', 'rating');

        if ($scope === 'mine') {
            $query->where('user_id', $request->user()->id);
        } elseif ($scope === 'favorites') {
            $query->whereHas('favorites', fn ($favoriteQuery) => $favoriteQuery->where('user_id', $request->user()->id))
                ->where(fn ($visible) => $visible->where('visibility', 'public')->orWhere('user_id', $request->user()->id));
        } else {
            $query->where('visibility', 'public');
        }

        if ($sort === 'month' && $scope === 'public') {
            $since = now()->subDays(30);
            $recentRatings = fn ($ratingQuery) => $ratingQuery->where('created_at', '>=', $since);
            $query->whereHas('ratings', $recentRatings)
                ->withCount(['ratings as recent_ratings_count' => $recentRatings])
                ->withAvg(['ratings as recent_ratings_avg' => $recentRatings], 'rating')
                ->orderByRaw('((COALESCE(recent_ratings_avg, 0) * recent_ratings_count) + (3.5 * 5)) / (recent_ratings_count + 5) DESC')
                ->orderByDesc('recent_ratings_count');
        }

        if ($sort === 'top' && $scope === 'public') {
            // Bayesian average: a new recipe with one 5-star vote won't outrank an established one.
            $query->orderByRaw('((COALESCE((SELECT AVG(rr.rating) FROM ordnance_recipe_ratings rr WHERE rr.recipe_id = ordnance_recipes.id), 0) * (SELECT COUNT(*) FROM ordnance_recipe_ratings rc WHERE rc.recipe_id = ordnance_recipes.id)) + (3.5 * 5)) / ((SELECT COUNT(*) FROM ordnance_recipe_ratings rn WHERE rn.recipe_id = ordnance_recipes.id) + 5) DESC')
                ->orderByDesc('ratings_count');
        } elseif ($sort === 'new' || $scope !== 'public') {
            $query->latest();
        }

        $recipes = $query->paginate(12)->withQueryString();
        $userId = $request->user()?->id;
        $recipeIds = $recipes->getCollection()->pluck('id');
        $myRatings = $userId ? OrdnanceRecipeRating::query()->where('user_id', $userId)->whereIn('recipe_id', $recipeIds)->pluck('rating', 'recipe_id') : collect();
        $favoriteIds = $userId ? OrdnanceRecipeFavorite::query()->where('user_id', $userId)->whereIn('recipe_id', $recipeIds)->pluck('recipe_id')->all() : [];

        $names = json_decode(file_get_contents(resource_path('data/ordnance/names_ru.json')), true, 512, JSON_THROW_ON_ERROR)['reagents'] ?? [];
        return view('tools.recipes.index', compact('recipes', 'scope', 'sort', 'myRatings', 'favoriteIds', 'names'));
    }

    public function store(Request $request): JsonResponse
    {
        [$validated, $payload] = $this->validatedRecipe($request);
        $hash = $this->compositionHash($payload);
        $existing = OrdnanceRecipe::query()->where('composition_hash', $hash)->first();

        if ($existing) {
            if ($existing->user_id === $request->user()->id) {
                return response()->json([
                    'ok' => true,
                    'duplicate' => true,
                    'id' => $existing->id,
                    'message' => 'Такой состав уже сохранён. Открываю существующую запись.',
                    'url' => route('tools.ordnance.recipes', ['scope' => 'mine'], false),
                ]);
            }

            return response()->json([
                'ok' => false,
                'message' => $existing->visibility === 'public'
                    ? 'Такой состав уже опубликован в общем каталоге. Повторно сохранять его не нужно.'
                    : 'Такой состав уже сохранён. Создание дубликата невозможно.',
            ], 409);
        }

        $recipe = $request->user()->ordnanceRecipes()->create([
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'visibility' => $validated['visibility'],
            'payload' => $payload,
            'composition_hash' => $hash,
        ]);

        return response()->json(['ok' => true, 'id' => $recipe->id, 'url' => route('tools.ordnance.recipes', ['scope' => 'mine'], false)], 201);
    }

    public function update(Request $request, OrdnanceRecipe $recipe): JsonResponse
    {
        abort_unless($recipe->user_id === $request->user()->id, 404);
        [$validated, $payload] = $this->validatedRecipe($request);
        $hash = $this->compositionHash($payload);
        $duplicate = OrdnanceRecipe::query()
            ->where('composition_hash', $hash)
            ->where('id', '<>', $recipe->id)
            ->first();

        if ($duplicate) {
            return response()->json([
                'ok' => false,
                'message' => $duplicate->visibility === 'public'
                    ? 'Такой состав уже опубликован в общем каталоге.'
                    : 'Такой состав уже сохранён. Создание дубликата невозможно.',
            ], 409);
        }

        $recipe->update([
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'visibility' => $validated['visibility'],
            'payload' => $payload,
            'composition_hash' => $hash,
        ]);

        return response()->json(['ok' => true, 'id' => $recipe->id]);
    }

    public function destroy(Request $request, OrdnanceRecipe $recipe): RedirectResponse
    {
        abort_unless($recipe->user_id === $request->user()->id || $request->user()->isAdmin(), 404);
        $recipe->delete();
        return back()->with('success', 'Рецепт удалён.');
    }

    public function rate(Request $request, OrdnanceRecipe $recipe): RedirectResponse
    {
        abort_unless($recipe->visibility === 'public', 404);
        abort_if($recipe->user_id === $request->user()->id, 403, 'Нельзя оценивать собственный рецепт.');
        $validated = $request->validate(['rating' => ['required', 'integer', 'between:1,5']]);
        OrdnanceRecipeRating::updateOrCreate(
            ['recipe_id' => $recipe->id, 'user_id' => $request->user()->id],
            ['rating' => $validated['rating']]
        );
        return back()->with('success', 'Оценка сохранена.');
    }

    public function favorite(Request $request, OrdnanceRecipe $recipe): RedirectResponse
    {
        abort_unless($recipe->visibility === 'public' || $recipe->user_id === $request->user()->id, 404);
        $favorite = OrdnanceRecipeFavorite::where('recipe_id', $recipe->id)->where('user_id', $request->user()->id)->first();
        $favorite ? $favorite->delete() : OrdnanceRecipeFavorite::create(['recipe_id' => $recipe->id, 'user_id' => $request->user()->id]);
        return back();
    }

    public function payload(Request $request, OrdnanceRecipe $recipe): JsonResponse
    {
        abort_unless($recipe->visibility === 'public' || $recipe->user_id === $request->user()->id, 404);
        return response()->json(['id' => $recipe->id, 'title' => $recipe->title, 'payload' => $recipe->payload]);
    }

    private function compositionHash(array $payload): string
    {
        $mix = $payload['mix'] ?? [];
        ksort($mix, SORT_STRING);
        foreach ($mix as $id => $amount) {
            $mix[$id] = round((float) $amount, 3);
        }

        $canonical = [
            'casing' => (string) ($payload['casing'] ?? ''),
            'damp' => (bool) ($payload['damp'] ?? false),
            'mix' => $mix,
        ];

        return hash('sha256', json_encode($canonical, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }

    /** @return array{0: array, 1: array} */
    private function validatedRecipe(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'min:2', 'max:100'],
            'description' => ['nullable', 'string', 'max:1200'],
            'visibility' => ['required', 'in:public,private'],
            'payload' => ['required', 'array'],
            'payload.casing' => ['required', 'string', 'max:128'],
            'payload.damp' => ['required', 'boolean'],
            'payload.mix' => ['required', 'array', 'min:1', 'max:30'],
        ]);

        $gameData = json_decode(file_get_contents(resource_path('data/ordnance/stories_cm.json')), true, 512, JSON_THROW_ON_ERROR);
        $casingId = $data['payload']['casing'];
        if (!isset($gameData['casings'][$casingId])) {
            throw ValidationException::withMessages(['payload.casing' => 'Неизвестный тип корпуса.']);
        }

        $mix = $data['payload']['mix'];
        $volume = 0.0;
        foreach ($mix as $reagentId => $amount) {
            if (!is_string($reagentId) || !array_key_exists($reagentId, $gameData['reagents']) || !is_numeric($amount) || (float) $amount <= 0) {
                throw ValidationException::withMessages(['payload.mix' => 'Состав содержит неизвестный реагент или некорректное количество.']);
            }
            $mix[$reagentId] = round((float) $amount, 3);
            $volume += $mix[$reagentId];
        }

        $capacity = (float) ($gameData['casings'][$casingId]['vol'] ?? 0);
        if ($capacity <= 0 || $volume > $capacity + 0.0001) {
            throw ValidationException::withMessages(['payload.mix' => 'Объём смеси превышает вместимость выбранного корпуса.']);
        }

        return [$data, [
            'version' => 1,
            'casing' => $casingId,
            'damp' => (bool) $data['payload']['damp'],
            'mix' => $mix,
        ]];
    }
}
