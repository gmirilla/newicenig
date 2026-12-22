<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Exam extends Model
{
    use HasFactory;

    protected $fillable = ['exam_tier_id', 'name', 'code', 'description', 'cost', 'currency', 'is_active', 'sort_order'];

    protected function casts(): array
    {
        return [
            'cost' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function examTier(): BelongsTo
    {
        return $this->belongsTo(ExamTier::class);
    }

    public function prices(): HasMany
    {
        return $this->hasMany(ExamPrice::class);
    }

    /** Cost in the given currency, or null if the exam isn't priced in it. */
    public function costFor(string $currency): ?float
    {
        $currency = strtoupper($currency);

        if ($currency === strtoupper($this->currency)) {
            return (float) $this->cost;
        }

        $cost = $this->prices->firstWhere('currency', $currency)?->cost;

        return $cost !== null ? (float) $cost : null;
    }
}
