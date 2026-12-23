<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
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

    /** Membership tiers this exam tier is offered to. None selected = offered to every tier. */
    public function membershipTiers(): BelongsToMany
    {
        return $this->belongsToMany(MembershipTier::class);
    }

    /** Whether this exam tier may be chosen by applicants for the given membership tier. */
    public function isAvailableFor(?int $membershipTierId): bool
    {
        $linked = $this->membershipTiers->pluck('id');

        return $linked->isEmpty() || ($membershipTierId !== null && $linked->contains($membershipTierId));
    }

    /**
     * Active tiers with their active exams (and prices) loaded, in display
     * order. With a membership tier id, only exam tiers offered to it (or to
     * all tiers) are returned.
     */
    public static function forSelection(?int $membershipTierId = null): \Illuminate\Database\Eloquent\Collection
    {
        return static::where('is_active', true)
            ->when($membershipTierId, fn ($query) => $query->where(fn ($q) => $q
                ->whereDoesntHave('membershipTiers')
                ->orWhereHas('membershipTiers', fn ($t) => $t->whereKey($membershipTierId))))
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
            'tier_id' => $this->id,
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
