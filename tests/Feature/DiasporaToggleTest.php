<?php

use App\Filament\Pages\ManageGeneralSettings;
use App\Models\User;
use App\Settings\GeneralSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

function setDiasporaEnabled(bool $enabled): void
{
    $settings = app(GeneralSettings::class);
    $settings->diaspora_payments_enabled = $enabled;
    $settings->save();
}

it('shows the diaspora page and nav links by default', function () {
    $this->get('/diaspora')->assertOk();
    $this->get('/')->assertSee('Diaspora');
});

it('hides the diaspora nav links and takes the page offline when turned off', function () {
    setDiasporaEnabled(false);

    $this->get('/diaspora')->assertNotFound();
    $this->get('/')->assertDontSee('Diaspora');
});

it('does not affect the ability to apply and pay by bank transfer through the normal join flow', function () {
    setDiasporaEnabled(false);

    $this->get('/join')->assertOk();
});

it('lets an admin toggle diaspora payments off from site settings', function () {
    Role::findOrCreate('admin');
    $admin = User::factory()->create();
    $admin->assignRole('admin');

    Livewire::actingAs($admin)
        ->test(ManageGeneralSettings::class)
        ->fillForm(['diaspora_payments_enabled' => false])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(app(GeneralSettings::class)->diaspora_payments_enabled)->toBeFalse();
});
