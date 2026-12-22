<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Sluggable\HasSlug;
use Spatie\Sluggable\SlugOptions;

class ExamTier extends Model
{
    use HasFactory, HasSlug;

    protected $fillable = ['name', 'slug', 'description', 'is_active', 'sort_order'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function getSlugOptions(): SlugOptions
    {
        return SlugOptions::create()
            ->generateSlugsFrom('name')
            ->saveSlugsTo('slug')
            ->doNotGenerateSlugsOnUpdate();
    }

    public function exams(): HasMany
    {
        return $this->hasMany(Exam::class)->orderBy('sort_order')->orderBy('id');
    }

    public function activeExams(): HasMany
    {
        return $this->exams()->where('is_active', true);
    }

    /** Active tiers with their active exams (and prices) loaded, in display order. */
    public static function forSelection(): \Illuminate\Database\Eloquent\Collection
    {
        return static::where('is_active', true)
            ->with(['activeExams.prices'])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    /**
     * Sum of the active exams in the given currency. Exams that have no
     * price in it fall back to their base cost, mirroring Exam::costFor().
     */
    public function totalFor(string $currency): float
    {
        return (float) $this->activeExams->sum(fn (Exam $exam) => $exam->costFor($currency) ?? (float) $exam->cost);
    }

    /** True when every active exam is priced in the currency. */
    public function fullyPricedIn(string $currency): bool
    {
        return $this->activeExams->every(fn (Exam $exam) => $exam->costFor($currency) !== null);
    }

    /**
     * Point-in-time copy of this tier, its active exams and every price,
     * stored on the application (see UserMembership::examSelectionIn()).
     *
     * @return array<string, mixed>
     */
    public function snapshot(): array
    {
        $exams = $this->relationLoaded('activeExams') ? $this->activeExams : $this->activeExams()->with('prices')->get();

        return [
            'tier' => $this->name,
            'currency' => 'NGN',
            'exams' => $exams->map(fn (Exam $exam) => [
                'name' => $exam->name,
                'code' => $exam->code,
                'cost' => (float) $exam->cost,
                'currency' => $exam->currency,
                'prices' => $exam->prices->pluck('cost', 'currency')->map(fn ($c) => (float) $c)->all(),
            ])->values()->all(),
        ];
    }
}
