<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\EquipmentLoadout;
use App\Models\EquipmentItem;
use App\Support\GameDataPresenter;
use App\Support\ForkContext;
use App\Support\EquipmentCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class EquipmentLoadoutController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate(['q' => ['nullable', 'string', 'max:100']]);
        $loadouts = EquipmentLoadout::where('status', 'published')->with('category')
            ->when($filters['q'] ?? null, fn ($query, $search) => $query->where('name', 'like', '%'.$search.'%'))
            ->orderBy('name')->paginate(12)->withQueryString();

        return view('loadouts.index', compact('loadouts'));
    }

    public function create(): View
    {
        $categories = Category::where('type', 'equipment')->orderBy('name')->get();
        $equipmentCount = EquipmentCatalog::query(ForkContext::selected(request(), 'equipment'))->count();

        return view('loadouts.create', compact('categories', 'equipmentCount'));
    }

    public function catalog(Request $request): View
    {
        $source = ForkContext::selected($request, 'equipment');
        $base = EquipmentCatalog::query($source);
        $totalItems = (clone $base)->count();
        $categoryCounts = (clone $base)->select('category', DB::raw('COUNT(*) as total'))->groupBy('category')->orderBy('category')->pluck('total', 'category');
        $forkCounts = EquipmentItem::query()->select('source_fork', DB::raw('COUNT(*) as total'))->groupBy('source_fork')->orderBy('source_fork')->pluck('total', 'source_fork');
        return view('loadouts.catalog', compact('totalItems', 'categoryCounts', 'forkCounts', 'source'));
    }

    public function searchItems(Request $request)
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'string', 'max:50'],
            'sort' => ['nullable', 'in:name,category,prototype_id'],
            'direction' => ['nullable', 'in:asc,desc'],
            'unique_only' => ['nullable', 'boolean'],
            'grouped' => ['nullable', 'boolean'],
        ]);
        $source = ForkContext::selected($request, 'equipment');
        if (trim((string) ($filters['q'] ?? '')) === '' && ($filters['category'] ?? '') === '') {
            return response()->json(['items' => [], 'total' => 0, 'shown' => 0, 'source' => $source]);
        }
        $query = EquipmentCatalog::filter(EquipmentCatalog::query($source), $filters, $source);
        if (! empty($filters['grouped'])) {
            return response()->json($this->groupedItems($query, $filters, $source));
        }
        $total = (clone $query)->count();
        $sort = $filters['sort'] ?? 'name';
        $direction = $filters['direction'] ?? 'asc';
        $items = $query->orderBy($sort, $direction)
            ->orderByRaw('CASE WHEN source_fork = ? THEN 0 ELSE 1 END', [$source ?? 'vanilla'])
            ->orderBy('id')->limit(60)->get([
                'id', 'source_fork', 'source_name', 'prototype_id', 'name', 'name_en', 'lang', 'description', 'category', 'sprite_path', 'slots', 'tags', 'components', 'source_file', 'source_url'
            ])->map(function (EquipmentItem $item): EquipmentItem {
                $item->humanized_stats = GameDataPresenter::componentLines(is_array($item->components) ? $item->components : []);
                $item->sprite_views = ['item' => $this->spriteCandidatesFor($item, is_string($item->sprite_path) ? $item->sprite_path : '', is_array($item->components['Sprite'] ?? null) ? $item->components['Sprite'] : [])];
                return $item;
            });

        return response()->json(['items' => $items, 'total' => $total, 'shown' => $items->count(), 'source' => $source, 'unique_only' => (bool) ($filters['unique_only'] ?? false)]);
    }


    private const ITEM_COLUMNS = [
        'id', 'source_fork', 'source_name', 'prototype_id', 'name', 'name_en', 'lang', 'description', 'category',
        'sprite_path', 'slots', 'tags', 'components', 'source_file', 'source_url', 'content_hash',
    ];

    /**
     * Каталог: один предмет (prototype_id) = одна карточка, версии из форков — вкладки.
     * Лимит 60 считается по предметам, а не по строкам, чтобы вкладки не обрезались.
     */
    private function groupedItems($query, array $filters, ?string $source): array
    {
        $sort = $filters['sort'] ?? 'name';
        $direction = ($filters['direction'] ?? 'asc') === 'desc' ? 'desc' : 'asc';
        $total = (clone $query)->distinct()->count('prototype_id');
        $ids = (clone $query)->reorder()->selectRaw('prototype_id, MIN(name) as sort_name, MIN(category) as sort_category')
            ->groupBy('prototype_id')
            ->orderBy($sort === 'prototype_id' ? 'prototype_id' : ($sort === 'category' ? 'sort_category' : 'sort_name'), $direction)
            ->orderBy('prototype_id')->limit(60)->pluck('prototype_id')->all();

        $registry = config('game_sources', []);
        $order = EquipmentCatalog::forks($source, $registry) ?? array_keys($registry);
        $rank = array_flip($order);
        $rows = $ids === [] ? collect() : EquipmentCatalog::query($source, false)->whereIn('prototype_id', $ids)->get(self::ITEM_COLUMNS);

        $groups = [];
        foreach ($rows->groupBy('prototype_id') as $protoId => $variants) {
            // Версии с одинаковым содержимым объединяются в одну вкладку: «RMC14 +2».
            $tabs = [];
            $also = [];
            foreach ($variants->sortBy(fn ($v) => [$rank[$v->source_fork] ?? 999, $v->id]) as $item) {
                $key = $item->content_hash ?: 'id:'.$item->id;
                if (isset($tabs[$key])) {
                    $also[$key][] = ['fork' => $item->source_fork, 'name' => $item->source_name ?: $item->source_fork];
                    continue;
                }
                $item->humanized_stats = GameDataPresenter::componentLines(is_array($item->components) ? $item->components : []);
                $item->sprite_views = ['item' => $this->spriteCandidatesFor($item, is_string($item->sprite_path) ? $item->sprite_path : '', is_array($item->components['Sprite'] ?? null) ? $item->components['Sprite'] : [])];
                $item->makeHidden(['components', 'content_hash']);
                $tabs[$key] = $item;
            }
            foreach ($tabs as $key => $tab) $tab->also_in = $also[$key] ?? [];
            $first = reset($tabs);
            $groups[$protoId] = ['prototype_id' => $protoId, 'category' => $first->category, 'variants' => array_values($tabs)];
        }
        // Порядок карточек соответствует выбранной сортировке.
        $ordered = array_values(array_filter(array_map(fn ($id) => $groups[$id] ?? null, $ids)));

        return ['groups' => $ordered, 'items' => [], 'total' => $total, 'shown' => count($ordered), 'source' => $source, 'unique_only' => (bool) ($filters['unique_only'] ?? false)];
    }

    private function spriteCandidatesFor(EquipmentItem $item, string $spritePath, array $spriteComponent): array
    {
        $sourceUrl = (string) $item->source_url;
        $spritePath = ltrim($spritePath, '/');
        if ($sourceUrl === '' || $spritePath === '' || !str_starts_with($sourceUrl, 'https://raw.githubusercontent.com/')) return [];
        if (!preg_match('#^https://raw\.githubusercontent\.com/([^/]+)/([^/]+)/([^/]+)/#', $sourceUrl, $match)) return [];
        $base = 'https://raw.githubusercontent.com/'.$match[1].'/'.$match[2].'/'.$match[3].'/Resources/Textures/';
        $texturePath = preg_replace('#^Textures/#i', '', $spritePath);
        $texturePath = str_replace('..', '', (string) $texturePath);
        if (preg_match('/\.(png|webp|jpg)$/i', $texturePath)) return [$base.$texturePath];
        if (!str_ends_with(strtolower($texturePath), '.rsi')) return [];

        $states = [];
        $state = $spriteComponent['state'] ?? null;
        if (is_array($state)) $state = $state['state'] ?? $state['name'] ?? null;
        if (is_string($state)) $states[] = $state;
        foreach (($spriteComponent['layers'] ?? []) as $layer) {
            if (is_array($layer) && is_string($layer['state'] ?? null)) $states[] = $layer['state'];
        }
        $states = array_values(array_unique(array_filter($states, fn ($v) => is_string($v) && preg_match('/^[a-zA-Z0-9_.-]{1,100}$/', $v))));
        $candidates = [$base.$texturePath.'/meta.json'];
        foreach ($states as $state) $candidates[] = $base.$texturePath.'/'.$state.'.png';
        return array_slice(array_values(array_unique($candidates)), 0, 10);
    }

    public function store(Request $request): RedirectResponse
    {
        if (is_array($request->input('items'))) {
            $request->merge(['items' => array_values(array_filter($request->input('items'), fn ($item) => ! is_array($item) || filled($item['equipment_item_id'] ?? null) || filled($item['item_name'] ?? null)))]);
        }
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'role' => ['required', 'string', 'max:100'],
            'category_id' => ['required', Rule::exists('categories', 'id')->where('type', 'equipment')],
            'items' => ['required', 'array', 'min:1', 'max:20'],
            'items.*.equipment_item_id' => ['required', 'integer', 'exists:equipment_items,id'],
            'items.*.item_name' => ['required', 'string', 'max:255'],
            'items.*.slot' => ['required', 'string', 'max:100'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:100'],
            'items.*.notes' => ['nullable', 'string', 'max:1000'],
        ]);

        DB::transaction(function () use ($data): void {
            $loadout = EquipmentLoadout::create([
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'role' => $data['role'],
                'category_id' => $data['category_id'],
                'user_id' => Auth::id(),
                'status' => 'draft',
            ]);
            foreach ($data['items'] as $itemData) {
                if (! empty($itemData['equipment_item_id'])) {
                    // Применяем те же правила видимости, что в каталоге и конструкторе.
                    $selectedSource = ForkContext::selected(request(), 'equipment');
                    $catalogItem = EquipmentCatalog::query($selectedSource)->find($itemData['equipment_item_id']);
                    if (! $catalogItem) {
                        throw ValidationException::withMessages(['items' => 'Предмет не относится к выбранному игровому форку. Обнови страницу и выбери предмет заново.']);
                    }
                    $itemData['item_name'] = mb_substr($catalogItem->name.' ['.$catalogItem->prototype_id.']', 0, 255);
                }
                $loadout->items()->create($itemData);
            }
        });

        return redirect()->route('loadouts.index')->with('success', 'Билд отправлен на модерацию.');
    }

    public function show(EquipmentLoadout $loadout): View
    {
        abort_unless($loadout->status === 'published' || Auth::user()?->isAdmin() || Auth::id() === $loadout->user_id, 404);
        $loadout->load(['category', 'user', 'items.equipmentItem', 'comments.user']);

        return view('loadouts.show', compact('loadout'));
    }
}
