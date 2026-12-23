<?php

use App\Enums\MembershipStatus;
use App\Livewire\Portal\MembershipRegistrationWizard;
use App\Mail\MembershipPaymentNotification;
use App\Models\Exam;
use App\Models\ExamPrice;
use App\Models\ExamTier;
use App\Models\MembershipTier;
use App\Models\Payment;
use App\Models\PaymentGateway;
use App\Models\User;
use App\Models\UserMembership;
use App\Notifications\MembershipApproved;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function examTierWithExams(): ExamTier
{
    $tier = ExamTier::factory()->create(['name' => 'Foundation']);
    $first = Exam::factory()->create(['exam_tier_id' => $tier->id, 'name' => 'Law', 'cost' => 10000, 'sort_order' => 1]);
    Exam::factory()->create(['exam_tier_id' => $tier->id, 'name' => 'Ethics', 'cost' => 5000, 'sort_order' => 2]);
    Exam::factory()->create(['exam_tier_id' => $tier->id, 'name' => 'Retired', 'cost' => 99999, 'is_active' => false]);
    ExamPrice::create(['exam_id' => $first->id, 'currency' => 'USD', 'cost' => 25]);

    return $tier;
}

it('resolves exam costs per currency and totals active exams only', function () {
    $tier = examTierWithExams()->load('activeExams.prices');
    $law = $tier->activeExams->firstWhere('name', 'Law');

    expect($law->costFor('NGN'))->toBe(10000.0)
        ->and($law->costFor('USD'))->toBe(25.0)
        ->and($law->costFor('GBP'))->toBeNull()
        ->and($tier->totalFor('NGN'))->toBe(15000.0)
        ->and($tier->fullyPricedIn('USD'))->toBeFalse();
});

it('adds an exam tier step after the membership tier and records the selection', function () {
    $examTier = examTierWithExams();
    $tier = MembershipTier::factory()->create();

    Livewire::test(MembershipRegistrationWizard::class)
        ->call('selectTier', $tier->id)
        ->assertSet('step', 2)
        ->assertSee('Foundation')
        ->assertSee('Law')
        ->assertDontSee('Retired')
        ->call('selectExamTier', $examTier->id)
        ->assertSet('step', 3)
        ->assertSet('examTierId', $examTier->id)
        ->call('backFromPersonalDetails')
        ->assertSet('step', 2);
});

it('persists the exam tier and a price snapshot when the application is submitted', function () {
    $examTier = examTierWithExams();
    $tier = MembershipTier::factory()->create();

    Http::fake([
        '*/transaction/initialize' => Http::response([
            'status' => true,
            'data' => ['authorization_url' => 'https://checkout.paystack.com/abc', 'reference' => 'ICEN-EXAM'],
        ]),
    ]);

    Livewire::test(MembershipRegistrationWizard::class)
        ->call('selectTier', $tier->id)
        ->call('selectExamTier', $examTier->id)
        ->set('first_name', 'Jane')
        ->set('last_name', 'Doe')
        ->set('email', 'jane@example.com')
        ->call('submitAndPay')
        ->assertRedirect('https://checkout.paystack.com/abc');

    $membership = UserMembership::first();
    expect($membership)->not->toBeNull()
        ->and($membership->exam_tier_id)->toBe($examTier->id)
        ->and($membership->exam_selection['tier'])->toBe('Foundation')
        ->and($membership->exam_selection['exams'])->toHaveCount(2);

    // A later price change must not rewrite the recorded selection.
    Exam::where('name', 'Law')->update(['cost' => 99000]);

    expect($membership->fresh()->examSelectionIn()['total'])->toBe(15000.0)
        ->and($membership->fresh()->examSelectionIn('USD')['fell_back'])->toBeTrue();
});

it('requires an exam tier when active tiers exist', function () {
    examTierWithExams();
    $tier = MembershipTier::factory()->create();

    Livewire::test(MembershipRegistrationWizard::class)
        ->call('selectTier', $tier->id)
        ->set('step', 8)
        ->call('submitAndPay')
        ->assertSet('step', 2)
        ->assertHasErrors('examTierId');

    expect(UserMembership::count())->toBe(0);
});

it('skips the exam step when no exam tiers are available', function () {
    $tier = MembershipTier::factory()->create();

    Livewire::test(MembershipRegistrationWizard::class)
        ->call('selectTier', $tier->id)
        ->assertSet('step', 3)
        ->assertSet('examTierId', null)
        ->call('backFromPersonalDetails')
        ->assertSet('step', 1);
});

it('includes the exam selection in the admin payment email and approval notification', function () {
    $examTier = examTierWithExams();
    $tier = MembershipTier::factory()->create();
    $gateway = PaymentGateway::create(['name' => 'Paystack', 'slug' => 'paystack', 'is_active' => true]);

    $membership = UserMembership::create([
        'membership_tier_id' => $tier->id,
        'exam_tier_id' => $examTier->id,
        'exam_selection' => $examTier->load('activeExams.prices')->snapshot(),
        'status' => MembershipStatus::Active,
        'first_name' => 'Jane',
        'last_name' => 'Doe',
        'email' => 'jane@example.com',
        'membership_number' => 'ICEN/2026/00001',
    ]);
    $payment = Payment::create([
        'payment_gateway_id' => $gateway->id,
        'payable_id' => $membership->id,
        'payable_type' => UserMembership::class,
        'amount' => 35000,
        'currency' => 'NGN',
        'reference' => 'ICEN-EXAMTEST',
    ]);

    $html = (new MembershipPaymentNotification($membership, $payment, 'registration'))->render();
    expect($html)->toContain('Foundation')->toContain('Law')->toContain('15,000.00');

    $user = User::factory()->create();
    $mail = (new MembershipApproved($membership))->toMail($user)->render();
    expect((string) $mail)->toContain('Foundation')->toContain('Ethics')->toContain('15,000.00');
});

it('shows members their exam tier and exams in the portal', function () {
    $examTier = examTierWithExams();
    $other = ExamTier::factory()->create(['name' => 'Final Level']);
    Exam::factory()->create(['exam_tier_id' => $other->id, 'name' => 'Advanced Audit']);
    $tier = MembershipTier::factory()->create();
    $user = User::factory()->create();

    UserMembership::create([
        'user_id' => $user->id,
        'membership_tier_id' => $tier->id,
        'exam_tier_id' => $examTier->id,
        'exam_selection' => $examTier->load('activeExams.prices')->snapshot(),
        'status' => MembershipStatus::Active,
    ]);

    $this->actingAs($user)->get(route('member.exams'))
        ->assertOk()
        ->assertSee('Foundation')
        ->assertSee('Law')
        ->assertSee('Final Level')
        ->assertSee('Advanced Audit');
});

it('blocks revoked members from the exams page', function () {
    $tier = MembershipTier::factory()->create();
    $user = User::factory()->create();
    UserMembership::create(['user_id' => $user->id, 'membership_tier_id' => $tier->id, 'status' => MembershipStatus::Revoked]);

    $this->actingAs($user)->get(route('member.exams'))->assertForbidden();
});

it('lets an admin create an exam tier with exams and extra-currency prices', function () {
    \Spatie\Permission\Models\Role::findOrCreate('super-admin');
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');

    $this->actingAs($admin)->get('/admin/exam-tiers')->assertOk();
    $this->actingAs($admin)->get('/admin/exam-tiers/create')->assertOk();

    $tier = examTierWithExams();
    $this->actingAs($admin)->get("/admin/exam-tiers/{$tier->id}/edit")->assertOk()->assertSee('Law');
});

it('only offers exam tiers linked to the chosen membership tier, or unrestricted ones', function () {
    $associate = MembershipTier::factory()->create();
    $fellow = MembershipTier::factory()->create();

    $foundation = examTierWithExams();               // unrestricted
    $intermediate = ExamTier::factory()->create(['name' => 'Intermediate']);
    $final = ExamTier::factory()->create(['name' => 'Final']);
    foreach ([$intermediate, $final] as $t) {
        Exam::factory()->create(['exam_tier_id' => $t->id]);
    }
    // A membership tier can have several applicable exam tiers.
    $associate->examTiers()->attach([$intermediate->id]);
    $fellow->examTiers()->attach([$intermediate->id, $final->id]);

    Livewire::test(MembershipRegistrationWizard::class)
        ->call('selectTier', $associate->id)
        ->assertSee('Foundation')->assertSee('Intermediate')->assertDontSee('Final')
        ->call('selectExamTier', $final->id)
        ->assertStatus(404);

    Livewire::test(MembershipRegistrationWizard::class)
        ->call('selectTier', $fellow->id)
        ->assertSee('Intermediate')->assertSee('Final')
        ->call('selectExamTier', $final->id)
        ->assertSet('step', 3);
});

it('lets an admin change the exam tier applied for and refreshes the recorded exams', function () {
    \Spatie\Permission\Models\Role::findOrCreate('super-admin');
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');

    $old = examTierWithExams();
    $new = ExamTier::factory()->create(['name' => 'Final']);
    Exam::factory()->create(['exam_tier_id' => $new->id, 'name' => 'Audit', 'cost' => 40000]);

    $membership = UserMembership::create([
        'membership_tier_id' => MembershipTier::factory()->create()->id,
        'exam_tier_id' => $old->id,
        'exam_selection' => $old->load('activeExams.prices')->snapshot(),
        'status' => MembershipStatus::Active,
        'first_name' => 'Jane',
        'last_name' => 'Doe',
        'email' => 'jane@example.com',
    ]);

    Livewire::actingAs($admin)
        ->test(\App\Filament\Resources\UserMemberships\Pages\EditUserMembership::class, ['record' => $membership->getKey()])
        ->fillForm(['exam_tier_id' => $new->id])
        ->call('save')
        ->assertHasNoFormErrors();

    $membership->refresh();
    expect($membership->exam_tier_id)->toBe($new->id)
        ->and($membership->exam_selection['tier'])->toBe('Final')
        ->and($membership->examSelectionIn()['total'])->toBe(40000.0);
});
