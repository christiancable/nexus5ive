<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/**
 * @property-read Theme $theme
 */
class Mode extends Model
{
    use HasFactory;

    /** @var list<string> */
    protected $fillable = ['name', 'welcome', 'theme_id', 'active', 'override'];

    protected $casts = [
        'active' => 'bool',
        'override' => 'bool',
    ];

    /**
     * @return BelongsTo<Theme, $this>
     */
    public function theme(): BelongsTo
    {
        return $this->belongsTo(Theme::class);
    }

    /**
     * Makes this the one active BBS mode, deactivating any other in the same transaction.
     */
    public function activate(): void
    {
        DB::transaction(function (): void {
            Mode::where('active', true)->whereKeyNot($this->getKey())->update(['active' => false]);
            $this->active = true;
            $this->save();
        });
    }

    /**
     * Scope a query to only include active mode
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('active', true);
    }
}
