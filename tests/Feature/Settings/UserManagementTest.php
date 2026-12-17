<?php

use App\Models\User;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Str;

describe('user management', function () {
    test('owner can view users page', function () {
        $owner = User::factory()->owner()->create();

        $this->actingAs($owner)
            ->get(route('settings.users.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('settings/Users'));
    });

    test('admin can view users page', function () {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get(route('settings.users.index'))
            ->assertOk();
    });

    test('users are listed ten per page, by name', function () {
        $owner = User::factory()->owner()->create(['name' => 'Aaron Owner']);
        User::factory()->count(11)->sequence(fn ($sequence) => ['name' => 'Member '.str_pad((string) $sequence->index, 2, '0', STR_PAD_LEFT)])->create();

        $this->actingAs($owner)
            ->get(route('settings.users.index'))
            ->assertInertia(fn ($page) => $page
                ->where('users.total', 12)
                ->where('users.last_page', 2)
                ->has('users.data', 10)
                ->where('users.data.0.name', 'Aaron Owner')
                ->has('users.data.0', fn ($user) => $user->hasAll(['id', 'name', 'email', 'role']))
                ->where('filters.search', ''));

        $this->get(route('settings.users.index', ['page' => 2]))
            ->assertInertia(fn ($page) => $page
                ->has('users.data', 2)
                ->where('users.data.1.name', 'Member 10'));
    });

    test('users can be searched by name or email, and the search stays in the page links', function () {
        $owner = User::factory()->owner()->create();
        $byName = User::factory()->create(['name' => 'Qzxfind Person']);
        $byEmail = User::factory()->create(['email' => 'qzxfind@example.test']);
        User::factory()->count(12)->sequence(fn ($sequence) => ['name' => "Qzxfind {$sequence->index}"])->create();
        User::factory()->create(['name' => 'Someone Else', 'email' => 'else@example.test']);

        $this->actingAs($owner)
            ->get(route('settings.users.index', ['search' => 'qzxfind']))
            ->assertInertia(fn ($page) => $page
                ->where('users.total', 14)
                ->where('filters.search', 'qzxfind')
                ->where('users.next_page_url', fn (string $url) => str_contains($url, 'search=qzxfind')));

        $ids = collect([1, 2])->flatMap(fn (int $page) => $this->get(route('settings.users.index', ['search' => 'qzxfind', 'page' => $page]))
            ->viewData('page')['props']['users']['data'])->pluck('id');

        expect($ids)->toHaveCount(14)->toContain($byName->id, $byEmail->id);
    });

    test('a page past the last one goes to the last page, keeping the search', function () {
        $owner = User::factory()->owner()->create();
        User::factory()->count(11)->sequence(fn ($sequence) => ['name' => "Qzxpage {$sequence->index}"])->create();

        $this->actingAs($owner)
            ->get(route('settings.users.index', ['search' => 'qzxpage', 'page' => 3]))
            ->assertRedirect(route('settings.users.index', ['search' => 'qzxpage', 'page' => 2]));

        $this->get(route('settings.users.index', ['search' => 'nobody-matches', 'page' => 2]))
            ->assertRedirect(route('settings.users.index', ['search' => 'nobody-matches']));
    });

    test('the user search is validated', function () {
        $owner = User::factory()->owner()->create();

        $this->actingAs($owner)
            ->get(route('settings.users.index', ['search' => str_repeat('a', 256)]))
            ->assertSessionHasErrors('search');
    });

    test('deleting a user goes back to the page it was done from', function () {
        $owner = User::factory()->owner()->create();
        $target = User::factory()->member()->create();
        $from = route('settings.users.index', ['search' => 'a', 'page' => 2]);

        $this->actingAs($owner)
            ->from($from)
            ->delete(route('settings.users.destroy', $target))
            ->assertRedirect($from);
    });

    test('member cannot view users page', function () {
        $member = User::factory()->member()->create();

        $this->actingAs($member)
            ->get(route('settings.users.index'))
            ->assertForbidden();
    });

    test('owner can create a member', function () {
        $owner = User::factory()->owner()->create();

        $this->actingAs($owner)
            ->post(route('settings.users.store'), [
                'name' => 'New User',
                'email' => 'newuser@example.com',
                'password' => 'password123',
                'password_confirmation' => 'password123',
                'role' => 'member',
            ])
            ->assertRedirect(route('settings.users.index'));

        $this->assertDatabaseHas('users', [
            'email' => 'newuser@example.com',
            'role' => 'member',
        ]);
    });

    test('owner can create an admin', function () {
        $owner = User::factory()->owner()->create();

        $this->actingAs($owner)
            ->post(route('settings.users.store'), [
                'name' => 'New Admin',
                'email' => 'newadmin@example.com',
                'password' => 'password123',
                'password_confirmation' => 'password123',
                'role' => 'admin',
            ])
            ->assertRedirect(route('settings.users.index'));

        $this->assertDatabaseHas('users', [
            'email' => 'newadmin@example.com',
            'role' => 'admin',
        ]);
    });

    test('admin can create a member', function () {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->post(route('settings.users.store'), [
                'name' => 'New Member',
                'email' => 'newmember@example.com',
                'password' => 'password123',
                'password_confirmation' => 'password123',
                'role' => 'member',
            ])
            ->assertRedirect(route('settings.users.index'));

        $this->assertDatabaseHas('users', [
            'email' => 'newmember@example.com',
            'role' => 'member',
        ]);
    });

    test('admin attempting to create an admin gets downgraded to member', function () {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->post(route('settings.users.store'), [
                'name' => 'Sneaky Admin',
                'email' => 'sneaky@example.com',
                'password' => 'password123',
                'password_confirmation' => 'password123',
                'role' => 'admin', // Admins can't create admins
            ])
            ->assertRedirect(route('settings.users.index'));

        $this->assertDatabaseHas('users', [
            'email' => 'sneaky@example.com',
            'role' => 'member', // Should be downgraded
        ]);
    });

    test('member cannot create a user', function () {
        $member = User::factory()->member()->create();

        $this->actingAs($member)
            ->post(route('settings.users.store'), [
                'name' => 'Hacker',
                'email' => 'hacker@example.com',
                'password' => 'password123',
                'password_confirmation' => 'password123',
                'role' => 'member',
            ])
            ->assertForbidden();
    });

    test('owner can delete a user', function () {
        $owner = User::factory()->owner()->create();
        $target = User::factory()->member()->create();

        $this->actingAs($owner)
            ->delete(route('settings.users.destroy', $target))
            ->assertRedirect(route('settings.users.index'));

        $this->assertDatabaseMissing('users', [
            'id' => $target->id,
        ]);
    });

    test('deleting a user removes their notifications only', function () {
        $owner = User::factory()->owner()->create();
        $target = User::factory()->member()->create();

        foreach ([$target, $owner] as $notifiable) {
            $notifiable->notifications()->create([
                'id' => (string) Str::uuid(),
                'type' => 'test',
                'data' => [],
            ]);
        }

        $this->actingAs($owner)
            ->delete(route('settings.users.destroy', $target))
            ->assertRedirect();

        expect(DatabaseNotification::query()->where('notifiable_id', $target->id)->exists())->toBeFalse()
            ->and($owner->notifications()->count())->toBe(1);
    });

    test('owner cannot delete themselves', function () {
        $owner = User::factory()->owner()->create();

        $this->actingAs($owner)
            ->delete(route('settings.users.destroy', $owner))
            ->assertForbidden();
    });

    test('owner cannot delete another owner', function () {
        $owner1 = User::factory()->owner()->create();
        $owner2 = User::factory()->owner()->create();

        $this->actingAs($owner1)
            ->delete(route('settings.users.destroy', $owner2))
            ->assertForbidden();
    });

    test('admin cannot delete a user', function () {
        $admin = User::factory()->admin()->create();
        $target = User::factory()->member()->create();

        $this->actingAs($admin)
            ->delete(route('settings.users.destroy', $target))
            ->assertForbidden();
    });

    test('owner can transfer ownership', function () {
        $owner = User::factory()->owner()->create();
        $target = User::factory()->admin()->create();

        $this->actingAs($owner)
            ->post(route('settings.users.transfer-ownership'), [
                'user_id' => $target->id,
            ])
            ->assertRedirect(route('settings.users.index'));

        expect($owner->fresh()->role)->toBe('admin');
        expect($target->fresh()->role)->toBe('owner');
    });

    test('admin cannot transfer ownership', function () {
        $admin = User::factory()->admin()->create();
        $target = User::factory()->member()->create();

        $this->actingAs($admin)
            ->post(route('settings.users.transfer-ownership'), [
                'user_id' => $target->id,
            ])
            ->assertForbidden();
    });

    test('owner cannot transfer ownership to themselves', function () {
        $owner = User::factory()->owner()->create();

        $this->actingAs($owner)
            ->post(route('settings.users.transfer-ownership'), [
                'user_id' => $owner->id,
            ])
            ->assertSessionHasErrors(['user_id']);
    });
});
