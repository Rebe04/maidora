<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\UserRole;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            // A cleaner's first password or sign-in (see MarkCleanerActive).
            'activated_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
        ];
    }

    /** Owners and editors can use the admin; cleaners and accounts without a role cannot. */
    public function isStaff(): bool
    {
        return in_array($this->role, UserRole::staff(), true);
    }

    public function isCleaner(): bool
    {
        return $this->role === UserRole::Cleaner;
    }

    /** A cleaner's teams. */
    public function crews(): BelongsToMany
    {
        return $this->belongsToMany(Crew::class)->withTimestamps();
    }

    public function isOwner(): bool
    {
        return $this->role === UserRole::Owner;
    }

    /** The only owner left: without them nobody could reach the business settings. */
    public function isLastOwner(): bool
    {
        return $this->isOwner() && ! self::query()->where('role', UserRole::Owner)->whereKeyNot($this->getKey())->exists();
    }
}
