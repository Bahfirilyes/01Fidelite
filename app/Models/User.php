<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'role'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'password_chosen_at' => 'datetime',
        ];
    }

    /**
     * Mot de passe choisi par le commerçant : à l'inscription sur le site, ou plus tard (compte créé par le robot
     * WhatsApp avec un mot de passe aléatoire). Dès lors, plus de lien de connexion directe.
     */
    protected static function booted(): void
    {
        static::creating(function (User $user) {
            if (! \App\Services\WhatsApp\Onboarding::hasPlaceholderEmail($user)) {
                $user->password_chosen_at ??= now();
            }
        });
        static::updating(function (User $user) {
            if ($user->isDirty('password')) {
                $user->password_chosen_at = now();
            }
        });
    }

    public function hasChosenPassword(): bool
    {
        return $this->password_chosen_at !== null;
    }

    public function shop(): HasOne
    {
        return $this->hasOne(Shop::class);
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }
}
