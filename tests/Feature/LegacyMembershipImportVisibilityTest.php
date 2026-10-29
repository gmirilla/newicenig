<?php

use App\Filament\Resources\UserMemberships\Pages\ListUserMemberships;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

it('only shows the legacy records import action to a super-admin', function () {
    Role::findOrCreate('super-admin');
    Role::findOrCreate('admin');

    $superAdmin = User::factory()->create();
    $superAdmin->assignRole('super-admin');

    $admin = User::factory()->create();
    $admin->assignRole('admin');

    Livewire::actingAs($superAdmin)->test(ListUserMemberships::class)->assertSee('Import legacy records');
    Livewire::actingAs($admin)->test(ListUserMemberships::class)->assertDontSee('Import legacy records');
});
