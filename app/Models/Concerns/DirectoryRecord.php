<?php

namespace App\Models\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Shared behaviour for examination-directory records: bilingual display
 * name, active scope, EN/NE search scope and creator/updater relations.
 * Models using this trait also use SoftDeletes + HasFactory.
 */
trait DirectoryRecord
{
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where($this->getTable().'.is_active', true);
    }

    /** @param list<string> $columns */
    public function scopeSearch(Builder $query, ?string $term, array $columns): Builder
    {
        $term = trim((string) $term);
        if ($term === '') {
            return $query;
        }
        $like = '%'.$term.'%';

        return $query->where(function (Builder $q) use ($columns, $like) {
            foreach ($columns as $column) {
                $q->orWhere($column, 'like', $like);
            }
        });
    }

    /** English display name (name_en or title_en depending on the model). */
    public function displayNameEn(): string
    {
        return (string) ($this->name_en ?? $this->title_en ?? '');
    }

    public function displayNameNe(): string
    {
        return (string) ($this->name_ne ?? $this->title_ne ?? '');
    }

    public function isActive(): bool
    {
        return (bool) $this->is_active;
    }
}
