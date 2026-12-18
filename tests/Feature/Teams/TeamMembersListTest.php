<?php

use App\Models\Team;
use App\Models\TeamMembership;
use App\Models\User;
use App\Services\TeamService;

beforeEach(function () {
    $this->team = Team::factory()->create();
    $this->owner = User::factory()->owner()->create(['name' => 'Aaron Owner', 'team_id' => $this->team->id]);

    $this->addMember = function (array $attributes = []): User {
        $member = User::factory()->member()->create(['team_id' => $this->team->id, ...$attributes]);
        TeamMembership::create(['team_id' => $this->team->id, 'user_id' => $member->id]);

        return $member;
    };
});

test('members are listed ten per page, owners and admins included', function () {
    $admin = User::factory()->admin()->create(['name' => 'Abby Admin']);
    collect(range(0, 10))->each(fn (int $index) => ($this->addMember)(['name' => 'Member '.str_pad((string) $index, 2, '0', STR_PAD_LEFT)]));
    $outsider = User::factory()->member()->create(['name' => 'Aardvark Outsider']);

    $this->actingAs($this->owner)
        ->get(route('teams.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('settings/Teams')
            ->where('members.total', 13)
            ->has('members.data', TeamService::MEMBERS_PER_PAGE)
            ->where('members.data.0.name', 'Aaron Owner')
            ->where('members.data.1.id', $admin->id)
            ->where('filters.search', '')
            ->missing('availableUsers'));

    $ids = collect([1, 2])->flatMap(fn (int $page) => $this->get(route('teams.index', ['page' => $page]))
        ->viewData('page')['props']['members']['data'])->pluck('id');

    expect($ids)->toHaveCount(13)->not->toContain($outsider->id);
});

test('members can be searched by name or email', function () {
    $byName = ($this->addMember)(['name' => 'Qzxteam Person']);
    $byEmail = ($this->addMember)(['email' => 'qzxteam@example.test']);
    ($this->addMember)(['name' => 'Someone Else', 'email' => 'else@example.test']);

    $this->actingAs($this->owner)
        ->get(route('teams.index', ['search' => 'qzxteam']))
        ->assertInertia(fn ($page) => $page
            ->where('members.total', 2)
            ->where('filters.search', 'qzxteam')
            ->where('members.data', fn ($members) => collect($members)->pluck('id')->sort()->values()->all() === collect([$byName->id, $byEmail->id])->sort()->values()->all()));
});

test('a members page past the last one goes to the last page, keeping the search', function () {
    collect(range(0, 10))->each(fn (int $index) => ($this->addMember)(['name' => "Qzxpaged {$index}"]));

    $this->actingAs($this->owner)
        ->get(route('teams.index', ['search' => 'qzxpaged', 'page' => 3]))
        ->assertRedirect(route('teams.index', ['search' => 'qzxpaged', 'page' => 2]));
});

test('a member change goes back to the page it was done from', function () {
    $member = ($this->addMember)();
    $from = route('teams.index', ['search' => 'a', 'page' => 2]);

    $this->actingAs($this->owner)
        ->from($from)
        ->patch(route('teams.members.promote', [$this->team, $member]))
        ->assertRedirect($from);
});

test('a user without a team gets no members list', function () {
    $admin = User::factory()->admin()->create(['team_id' => null]);

    $this->actingAs($admin)
        ->get(route('teams.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('members', null));
});
