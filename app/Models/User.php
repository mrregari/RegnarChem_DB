<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $fillable = ['name', 'email', 'password', 'role'];

    protected $hidden = ['password', 'remember_token'];

    protected $casts = ['email_verified_at' => 'datetime'];

    public function reagents()
    {
        return $this->hasMany(Reagent::class);
    }

    public function equipmentLoadouts()
    {
        return $this->hasMany(EquipmentLoadout::class);
    }

    public function comments()
    {
        return $this->hasMany(Comment::class);
    }

    public function ordnanceRecipes()
    {
        return $this->hasMany(OrdnanceRecipe::class);
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }
}
