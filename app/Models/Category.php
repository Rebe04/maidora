<?php

namespace App\Models;

use Database\Factories\CategoryFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A blog category (`/blog/category/{slug}`). */
class Category extends Model
{
    /** @use HasFactory<CategoryFactory> */
    use HasFactory;

    protected $fillable = ['name', 'slug', 'description', 'sort_order'];

    protected static function booted(): void
    {
        // After the row is saved, so a failed update (e.g. a duplicate slug) leaves redirects untouched.
        static::updated(function (Category $category) {
            if ($category->wasChanged('slug')) {
                Redirect::record(self::pathFor($category->getOriginal('slug')), $category->path());
            }
        });
        // A live page wins over an old redirect to the same address; a deleted one leaves none behind.
        static::created(fn (Category $category) => Redirect::query()->where('from_path', $category->path())->delete());
        static::deleted(fn (Category $category) => Redirect::query()->where('to_path', $category->path())->delete());
    }

    public function posts(): HasMany
    {
        return $this->hasMany(Post::class);
    }

    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('sort_order')->orderBy('name');
    }

    public static function pathFor(string $slug): string
    {
        return '/blog/category/'.$slug;
    }

    public function path(): string
    {
        return self::pathFor($this->slug);
    }

    /** @return array{id: int, name: string, slug: string, path: string} */
    public function toLink(): array
    {
        return ['id' => $this->id, 'name' => $this->name, 'slug' => $this->slug, 'path' => $this->path()];
    }
}
