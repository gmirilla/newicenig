<?php

namespace App\Filament\Imports;

use App\Enums\MembershipStatus;
use App\Models\MembershipTier;
use App\Models\User;
use App\Models\UserMembership;
use App\Notifications\SetPasswordInvite;
use Filament\Actions\Imports\Exceptions\RowImportFailedException;
use Filament\Actions\Imports\ImportColumn;
use Filament\Actions\Imports\Importer;
use Filament\Actions\Imports\Models\Import;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Number;
use Illuminate\Support\Str;

/**
 * Lets a superadmin bulk-add membership records that existed before this
 * system — a self-service, spreadsheet-driven complement to `legacy:migrate`
 * (which is a one-time, DB-to-DB cutover, not something an admin can run
 * again later for records found afterward).
 *
 * Deliberately lean: only the fields that matter for a *record* to exist
 * (identity, tier, status, dates) — not the full ~30-field application
 * form. A row with an email gets a linked, invitable User account, exactly
 * like a normal guest application does (see
 * HandleSuccessfulPayment::linkAccount()); without one, the membership is
 * created unclaimed, same as any other legacy membership already supported
 * elsewhere in this app.
 *
 * Re-uploading the same sheet is safe: rows are matched on
 * `membership_number` when given, so a correction updates the existing
 * record instead of duplicating it.
 */
class LegacyMembershipImporter extends Importer
{
    protected static ?string $model = UserMembership::class;

    /**
     * @return array<ImportColumn>
     */
    public static function getColumns(): array
    {
        return [
            ImportColumn::make('first_name')
                ->requiredMapping()
                ->rules(['required', 'string', 'max:255'])
                ->example('Jane'),
            ImportColumn::make('last_name')
                ->requiredMapping()
                ->rules(['required', 'string', 'max:255'])
                ->example('Doe'),
            ImportColumn::make('email')
                ->rules(['nullable', 'email'])
                ->ignoreBlankState()
                ->helperText('If given, an account is created (or matched) and invited to set a password. Leave blank for a record with no online account.')
                ->example('jane.doe@example.com'),
            ImportColumn::make('phone')
                ->rules(['nullable', 'string', 'max:50'])
                ->ignoreBlankState()
                ->example('08012345678'),
            ImportColumn::make('membership_number')
                ->rules(['nullable', 'string', 'max:255'])
                ->helperText('Used to match this row to an existing record on re-upload. Leave blank only if truly unknown.')
                ->example('ICEN/2015/00042'),
            ImportColumn::make('membership_tier')
                ->requiredMapping()
                ->rules(['required', 'string'])
                ->fillRecordUsing(function (UserMembership $record, string $state): void {
                    $tier = MembershipTier::query()
                        ->where('name', $state)
                        ->orWhere('abbreviation', $state)
                        ->first();

                    if (! $tier) {
                        throw new RowImportFailedException("Membership tier \"{$state}\" was not found by name or abbreviation — check Membership \u{2192} Tiers for the exact spelling.");
                    }

                    $record->membership_tier_id = $tier->id;
                })
                ->example('Full Member')
                ->exampleHeader('membership_tier (name or abbreviation)'),
            ImportColumn::make('status')
                ->requiredMapping()
                ->rules(['required', 'string'])
                ->castStateUsing(function (?string $state): string {
                    $normalized = Str::of((string) $state)->lower()->replace(' ', '_')->toString();
                    $match = MembershipStatus::tryFrom($normalized);

                    if (! $match) {
                        $labels = implode(', ', array_map(fn (MembershipStatus $case) => $case->label(), MembershipStatus::cases()));

                        throw new RowImportFailedException("Status \"{$state}\" was not recognized — use one of: {$labels}.");
                    }

                    return $match->value;
                })
                ->example('Active')
                ->exampleHeader('status (Active, Expired, Revoked, etc.)'),
            ImportColumn::make('expires_at')
                ->rules(['nullable', 'date'])
                ->ignoreBlankState()
                ->helperText('Needed for Active/Expired records — renewal reminders and dashboard access depend on it.')
                ->example('2027-01-01'),
            ImportColumn::make('year_of_induction')
                ->numeric()
                ->rules(['nullable', 'integer', 'min:1900'])
                ->ignoreBlankState()
                ->example('2015'),
        ];
    }

    public function resolveRecord(): ?Model
    {
        // Security: this runs without a policy check, same as the rest of
        // Filament's import pipeline — access to the import action itself is
        // what's gated (see UserMembershipsTable), not each row.
        $membershipNumber = trim((string) ($this->data['membership_number'] ?? ''));

        if ($membershipNumber !== '') {
            return UserMembership::firstOrNew(['membership_number' => $membershipNumber]);
        }

        return new UserMembership;
    }

    /**
     * Only runs for a brand-new row (see Importer::__invoke) — a re-upload
     * that merely corrects an existing record doesn't re-create or re-invite
     * its account. Linking/inviting a newly-added email on an *update* is a
     * known gap, left for a manual edit in the admin panel for now.
     */
    public function afterCreate(): void
    {
        $email = trim((string) ($this->data['email'] ?? ''));

        if ($email === '') {
            return;
        }

        $email = strtolower($email);
        $user = User::where('email', $email)->first();

        if (! $user) {
            $user = User::create([
                'name' => trim("{$this->data['first_name']} {$this->data['last_name']}") ?: $email,
                'email' => $email,
                'phone' => $this->data['phone'] ?? null,
                'password' => Hash::make(Str::random(40)),
            ]);

            $user->notify(new SetPasswordInvite);
        }

        $this->record->update(['user_id' => $user->id]);
    }

    public static function getCompletedNotificationBody(Import $import): string
    {
        $body = 'Your membership record import has completed and '.Number::format($import->successful_rows).' '.str('row')->plural($import->successful_rows).' imported.';

        if ($failedRowsCount = $import->getFailedRowsCount()) {
            $body .= ' '.Number::format($failedRowsCount).' '.str('row')->plural($failedRowsCount).' failed to import — download the failure report to see why.';
        }

        return $body;
    }
}
