<?php

use App\Enums\MembershipStatus;
use App\Filament\Imports\LegacyMembershipImporter;
use App\Models\MembershipTier;
use App\Models\User;
use App\Models\UserMembership;
use App\Notifications\SetPasswordInvite;
use Filament\Actions\Imports\Exceptions\RowImportFailedException;
use Filament\Actions\Imports\Models\Import;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

/**
 * Bypasses the Livewire upload UI and the queued CSV-chunking job entirely —
 * both just hand each row to the Importer the same way this does — so these
 * tests exercise the actual business logic (resolveRecord, tier/status
 * resolution, account linking) directly and fast.
 */
function importLegacyRow(array $row): void
{
    $import = Import::create([
        'file_name' => 'legacy.csv',
        'file_path' => 'legacy.csv',
        'importer' => LegacyMembershipImporter::class,
        'total_rows' => 1,
        'user_id' => User::factory()->create()->id,
    ]);

    $columnMap = array_combine(array_keys($row), array_keys($row));

    (new LegacyMembershipImporter($import, $columnMap, []))($row);
}

it('creates a membership and an invitable user account for a new row with an email', function () {
    Notification::fake();

    $tier = MembershipTier::factory()->create(['name' => 'Full Member', 'abbreviation' => 'FM']);

    importLegacyRow([
        'first_name' => 'Jane',
        'last_name' => 'Doe',
        'email' => 'jane@example.com',
        'phone' => '08012345678',
        'membership_number' => 'ICEN/2015/00042',
        'membership_tier' => 'Full Member',
        'status' => 'Active',
        'expires_at' => '2027-01-01',
        'year_of_induction' => '2015',
    ]);

    $membership = UserMembership::where('membership_number', 'ICEN/2015/00042')->first();

    expect($membership)->not->toBeNull();
    expect($membership->first_name)->toBe('Jane');
    expect($membership->membership_tier_id)->toBe($tier->id);
    expect($membership->status)->toBe(MembershipStatus::Active);
    expect((int) $membership->year_of_induction)->toBe(2015);

    $user = User::where('email', 'jane@example.com')->first();
    expect($user)->not->toBeNull();
    expect($membership->user_id)->toBe($user->id);

    Notification::assertSentTo($user, SetPasswordInvite::class);
});

it('creates an unclaimed membership with no account when no email is given', function () {
    Notification::fake();

    MembershipTier::factory()->create(['name' => 'Full Member']);

    importLegacyRow([
        'first_name' => 'No',
        'last_name' => 'Email',
        'membership_number' => 'ICEN/2010/00007',
        'membership_tier' => 'Full Member',
        'status' => 'Expired',
    ]);

    $membership = UserMembership::where('membership_number', 'ICEN/2010/00007')->first();

    expect($membership)->not->toBeNull();
    expect($membership->user_id)->toBeNull();

    Notification::assertNothingSent();
});

it('matches an existing membership by membership_number on re-upload instead of duplicating it', function () {
    Notification::fake();

    MembershipTier::factory()->create(['name' => 'Full Member']);

    $row = [
        'first_name' => 'Jane',
        'last_name' => 'Doe',
        'email' => 'jane@example.com',
        'membership_number' => 'ICEN/2015/00042',
        'membership_tier' => 'Full Member',
        'status' => 'Active',
    ];

    importLegacyRow($row);
    $user = User::where('email', 'jane@example.com')->first();

    // Re-upload with a correction — same membership number, status fixed.
    importLegacyRow([...$row, 'status' => 'Expired']);

    expect(UserMembership::where('membership_number', 'ICEN/2015/00042')->count())->toBe(1);
    $membership = UserMembership::where('membership_number', 'ICEN/2015/00042')->first();
    expect($membership->status)->toBe(MembershipStatus::Expired);

    // Only invited once, on the original creation — not re-invited on update.
    Notification::assertSentToTimes($user, SetPasswordInvite::class, 1);
});

it('reuses an existing user account matched by email instead of creating a duplicate', function () {
    Notification::fake();

    $existingUser = User::factory()->create(['email' => 'jane@example.com']);
    MembershipTier::factory()->create(['name' => 'Full Member']);

    importLegacyRow([
        'first_name' => 'Jane',
        'last_name' => 'Doe',
        'email' => 'jane@example.com',
        'membership_number' => 'ICEN/2015/00042',
        'membership_tier' => 'Full Member',
        'status' => 'Active',
    ]);

    expect(User::where('email', 'jane@example.com')->count())->toBe(1);
    $membership = UserMembership::where('membership_number', 'ICEN/2015/00042')->first();
    expect($membership->user_id)->toBe($existingUser->id);

    // Already has an account — not a fresh invite-worthy signup.
    Notification::assertNothingSent();
});

it('fails the row with a clear message when the membership tier cannot be resolved', function () {
    importLegacyRow([
        'first_name' => 'Jane',
        'last_name' => 'Doe',
        'membership_tier' => 'Nonexistent Tier',
        'status' => 'Active',
    ]);
})->throws(RowImportFailedException::class, 'Membership tier "Nonexistent Tier" was not found');

it('resolves a membership tier by its abbreviation as well as its full name', function () {
    $tier = MembershipTier::factory()->create(['name' => 'Full Member', 'abbreviation' => 'FM']);

    importLegacyRow([
        'first_name' => 'Jane',
        'last_name' => 'Doe',
        'membership_tier' => 'FM',
        'status' => 'Active',
    ]);

    expect(UserMembership::first()->membership_tier_id)->toBe($tier->id);
});

it('fails the row with a clear message when the status is not recognized', function () {
    MembershipTier::factory()->create(['name' => 'Full Member']);

    importLegacyRow([
        'first_name' => 'Jane',
        'last_name' => 'Doe',
        'membership_tier' => 'Full Member',
        'status' => 'Not A Real Status',
    ]);
})->throws(RowImportFailedException::class, 'Status "Not A Real Status" was not recognized');

it('accepts a friendly status label with spaces', function () {
    MembershipTier::factory()->create(['name' => 'Full Member']);

    importLegacyRow([
        'first_name' => 'Jane',
        'last_name' => 'Doe',
        'membership_tier' => 'Full Member',
        'status' => 'Pending Review',
    ]);

    expect(UserMembership::first()->status)->toBe(MembershipStatus::PendingReview);
});
