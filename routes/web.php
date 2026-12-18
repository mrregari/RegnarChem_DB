<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CommentController;
use App\Http\Controllers\EquipmentLoadoutController;
use App\Http\Controllers\FavoriteController;
use App\Http\Controllers\MyItemsController;
use App\Http\Controllers\ReactionController;
use App\Http\Controllers\ReagentController;
use App\Http\Controllers\SourceController;
use App\Http\Controllers\ToolsController;
use App\Http\Controllers\MixtureBuilderController;
use App\Http\Controllers\OrdnanceRecipeController;
use Illuminate\Support\Facades\Route;

Route::get('/', [ReagentController::class, 'index'])->name('home');
Route::get('/reagents', [ReagentController::class, 'index'])->name('reagents.index');
Route::get('/loadouts', [EquipmentLoadoutController::class, 'index'])->name('loadouts.index');
Route::get('/equipment-items', [EquipmentLoadoutController::class, 'catalog'])->name('equipment-items.index');
Route::get('/equipment-items/search', [EquipmentLoadoutController::class, 'searchItems'])->name('equipment-items.search');
Route::get('/reactions', [ReactionController::class, 'index'])->name('reactions.index');
Route::get('/mixture-builder', [MixtureBuilderController::class, 'index'])->name('tools.mixture');
Route::post('/mixture-builder/plan', [MixtureBuilderController::class, 'plan'])->middleware('throttle:30,1')->name('tools.mixture.plan');
Route::post('/source', [SourceController::class, 'update'])->name('source.update');
Route::get('/botany', [ToolsController::class, 'botany'])->name('tools.botany');
Route::get('/medbay', [ToolsController::class, 'medbay'])->name('tools.medbay');
Route::get('/craft-trees', [ToolsController::class, 'trees'])->name('tools.trees');
Route::get('/maps', [ToolsController::class, 'maps'])->name('tools.maps');
Route::get('/ordnance', [ToolsController::class, 'ordnance'])->name('tools.ordnance');
Route::get('/ordnance/recipes', [OrdnanceRecipeController::class, 'index'])->name('tools.ordnance.recipes');
Route::get('/ordnance/recipes/{recipe}/payload', [OrdnanceRecipeController::class, 'payload'])->whereNumber('recipe')->name('tools.ordnance.recipes.payload');
Route::get('/ordnance/data', [ToolsController::class, 'ordnanceData'])->name('tools.ordnance.data');
Route::post('/ordnance/popularity', [ToolsController::class, 'trackOrdnanceReagent'])->middleware('throttle:60,1')->name('tools.ordnance.popularity');
Route::get('/antag', [ToolsController::class, 'antag'])->name('tools.antag');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'loginForm'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1');
    Route::get('/register', [AuthController::class, 'registerForm'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:5,1');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
});

Route::middleware(['auth', 'role:user,admin'])->group(function () {
    Route::post('/ordnance/recipes', [OrdnanceRecipeController::class, 'store'])->middleware('throttle:10,1')->name('tools.ordnance.recipes.store');
    Route::put('/ordnance/recipes/{recipe}', [OrdnanceRecipeController::class, 'update'])->whereNumber('recipe')->middleware('throttle:20,1')->name('tools.ordnance.recipes.update');
    Route::delete('/ordnance/recipes/{recipe}', [OrdnanceRecipeController::class, 'destroy'])->whereNumber('recipe')->name('tools.ordnance.recipes.destroy');
    Route::post('/ordnance/recipes/{recipe}/rating', [OrdnanceRecipeController::class, 'rate'])->whereNumber('recipe')->middleware('throttle:30,1')->name('tools.ordnance.recipes.rate');
    Route::post('/ordnance/recipes/{recipe}/favorite', [OrdnanceRecipeController::class, 'favorite'])->whereNumber('recipe')->middleware('throttle:60,1')->name('tools.ordnance.recipes.favorite');
    Route::resource('loadouts', EquipmentLoadoutController::class)->only(['create', 'store']);
    Route::post('/comments', [CommentController::class, 'store'])->name('comments.store');
    // Личный кабинет: свои записи, редактирование и удаление
    Route::get('/my', [MyItemsController::class, 'index'])->name('my.index');
    Route::get('/my/loadouts/{loadout}/edit', [MyItemsController::class, 'editLoadout'])->name('my.loadouts.edit')->whereNumber('loadout');
    Route::put('/my/loadouts/{loadout}', [MyItemsController::class, 'updateLoadout'])->name('my.loadouts.update')->whereNumber('loadout');
    Route::delete('/my/loadouts/{loadout}', [MyItemsController::class, 'destroyLoadout'])->name('my.loadouts.destroy')->whereNumber('loadout');
    Route::get('/favorites', [FavoriteController::class, 'index'])->name('favorites.index');
    Route::post('/favorites/{type}/{id}', [FavoriteController::class, 'toggle'])->name('favorites.toggle');
});

Route::get('/reagents/{reagent}', [ReagentController::class, 'show'])->name('reagents.show')->whereNumber('reagent');
Route::get('/loadouts/{loadout}', [EquipmentLoadoutController::class, 'show'])->name('loadouts.show')->whereNumber('loadout');

Route::middleware(['auth', 'role:admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', [AdminController::class, 'index'])->name('index');
    Route::post('/loadouts/{loadout}/approve', [AdminController::class, 'approveLoadout'])->name('loadouts.approve');
    Route::post('/loadouts/{loadout}/reject', [AdminController::class, 'rejectLoadout'])->name('loadouts.reject');
    Route::post('/users/{user}/role', [AdminController::class, 'changeRole'])->name('users.role');
    Route::post('/ordnance-reagents/{upstreamId}/priority', [AdminController::class, 'setOrdnancePriority'])->where('upstreamId', '[A-Za-z0-9_]+')->name('ordnance-reagents.priority');
});
