<?php

namespace App\Models;

use App\Support\ForkVisibility;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Reagent extends Model
{
    protected $fillable = ['name', 'description', 'color', 'effects', 'category_id', 'user_id', 'status', 'upstream_id', 'source_fork', 'fork_status', 'also_in', 'recipe_data', 'extra_data'];

    /**
     * Возвращает название реагента в формате заглавной буквы каждого слова.
     * Значение в базе данных при этом не изменяется.
     */
    public function getNameAttribute($value): string
    {
        $name = trim((string) $value);

        return mb_convert_case(mb_strtolower($name, 'UTF-8'), MB_CASE_TITLE, 'UTF-8');
    }

    protected $casts = [
        'fork_status' => 'array',
        'also_in' => 'array',
        'recipe_data' => 'array',
        'extra_data' => 'array',
    ];

    /**
     * Реагенты с практической ролью в каталоге.
     *
     * Отсутствие собственного эффекта не делает реагент бесполезным: он может
     * быть базовым ингредиентом, доступным из раздатчика, иметь источник
     * получения или собственный рецепт. Такие реагенты нужны для построения
     * цепочек синтеза и не должны исчезать из обычного каталога.
     */
    public function scopeUseful(Builder $query): Builder
    {
        return $query->where(function (Builder $q) {
            $q->whereRaw("TRIM(COALESCE(description, '')) <> ''")
                ->orWhereRaw("TRIM(COALESCE(effects, '')) <> ''")
                ->orWhereNotNull('recipe_data')
                // Структурированные эффекты и ботанические свойства.
                ->orWhereJsonLength('extra_data->verifiedMechanics', '>', 0)
                ->orWhereJsonLength('extra_data->plantEffects', '>', 0)
                ->orWhereJsonLength('extra_data->effectTags', '>', 0)
                // Роль в производстве важнее наличия собственного описания.
                ->orWhere('extra_data->isBase', true)
                ->orWhere('extra_data->isDispenser', true)
                ->orWhereJsonLength('extra_data->obtainSources', '>', 0);
        });
    }

    public function scopeVisibleInFork(Builder $query, ?string $source): Builder
    {
        return ForkVisibility::apply($query, $source, 'reagents');
    }

    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function comments()
    {
        return $this->morphMany(Comment::class, 'commentable');
    }

    public function reactions()
    {
        return $this->hasMany(Reaction::class, 'result_reagent_id');
    }
}
