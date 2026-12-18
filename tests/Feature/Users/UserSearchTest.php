<?php

use App\Models\Team;
use App\Models\TeamMembership;
use App\Models\User;
use App\Services\UserService;

beforeEach(function () {
    $this->team = Team::factory()->create();
    $this->user = User::factory()->create(['team_id' => $this->team->id]);
    TeamMembership::create(['team_id' => $this->team->id, 'user_id' => $this->user->id]);

    $this->teammate = User::factory()->create(['team_id' => $this->team->id]);
    TeamMembership::create(['team_id' => $this->team->id, 'user_id' => $this->teammate->id]);

    $this->otherTeam = Team::factory()->create();
    $this->outsider = User::factory()->create(['team_id' => $this->otherTeam->id]);
    TeamMembership::create(['team_id' => $this->otherTeam->id, 'user_id' => $this->outsider->id]);
});

test('lists every user by name, one page at a time', function () {
    User::factory()->count(UserService::SEARCH_PER_PAGE)->create();

    $first = $this->actingAs($this->user)
        ->getJson(route('users.index'))
        ->assertOk()
        ->assertJsonCount(UserService::SEARCH_PER_PAGE, 'data')
        ->assertJsonPath('pagination.has_more', true)
        ->json();

    $second = $this->getJson(route('users.index', ['cursor' => $first['pagination']['next_cursor']]))
        ->assertOk()
        ->assertJsonPath('pagination.has_more', false)
        ->assertJsonPath('pagination.next_cursor', null)
        ->json();

    $ids = collect([...$first['data'], ...$second['data']])->pluck('id');

    expect($ids->all())->toBe(User::query()->orderBy('name')->orderBy('id')->pluck('id')->all());
});

test('can leave the current user out', function () {
    $ids = collect($this->actingAs($this->user)
        ->getJson(route('users.index', ['exclude_self' => 1]))
        ->assertOk()
        ->json('data'))->pluck('id');

    expect($ids)->not->toContain($this->user->id)->toContain($this->teammate->id, $this->outsider->id);
});

test('searches by name or email', function () {
    // A token Faker never produces, so the random fixture users cannot match.
    $byName = User::factory()->create(['name' => 'Qzxsearch Quartz']);
    $byEmail = User::factory()->create(['name' => 'Someone', 'email' => 'qzxsearch@example.test']);

    $this->actingAs($this->user)
        ->getJson(route('users.index', ['search' => 'QZXSEARCH']))
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.id', $byName->id)
        ->assertJsonPath('data.0.email', $byName->email)
        ->assertJsonPath('data.1.id', $byEmail->id);
});

test('searches for "0" like any other term', function () {
    $zero = User::factory()->create(['name' => 'Agent 007']);
    $noZero = User::factory()->create(['name' => 'Bond', 'email' => 'bond@example.test']);

    $ids = collect($this->actingAs($this->user)
        ->getJson(route('users.index', ['search' => '0']))
        ->assertOk()
        ->json('data'))->pluck('id');

    // Faker emails may contain a 0 too, so only these two users are asserted on.
    expect($ids)->toContain($zero->id)->not->toContain($noZero->id);
});

test('matches wildcard characters literally', function () {
    $underscored = User::factory()->create(['name' => 'Snake_case Fan']);

    $this->actingAs($this->user)
        ->getJson(route('users.index', ['search' => '_']))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $underscored->id);

    $this->getJson(route('users.index', ['search' => '%']))
        ->assertOk()
        ->assertJsonCount(0, 'data');

    // `!` is the escape character itself, so it must be escaped too.
    $banged = User::factory()->create(['name' => 'Yay!_Team']);

    $this->getJson(route('users.index', ['search' => '!_']))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $banged->id);
});

test('narrows to the members of a team, privileged users included', function () {
    $owner = User::factory()->owner()->create(['team_id' => $this->otherTeam->id]);

    $ids = collect($this->actingAs($this->user)
        ->getJson(route('users.index', ['team_id' => $this->team->id]))
        ->assertOk()
        ->json('data'))->pluck('id');

    expect($ids)->toContain($this->user->id, $this->teammate->id, $owner->id)
        ->not->toContain($this->outsider->id);
});

test('rejects a team the user cannot access', function () {
    $this->actingAs($this->user)
        ->getJson(route('users.index', ['team_id' => $this->otherTeam->id]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('team_id');
});

test('follows a cursor that ends on a long accented name', function () {
    User::factory()->count(UserService::SEARCH_PER_PAGE - 1)->create(['name' => 'Qzxa']);
    $last = User::factory()->create(['name' => 'Qzxb'.str_repeat('é', 120)]);
    $next = User::factory()->create(['name' => 'Qzxc']);

    $first = $this->actingAs($this->user)
        ->getJson(route('users.index', ['search' => 'qzx']))
        ->assertJsonPath('data.'.(UserService::SEARCH_PER_PAGE - 1).'.id', $last->id);
    $cursor = $first->json('pagination.next_cursor');

    expect(strlen($cursor))->toBeGreaterThan(255);

    $this->getJson(route('users.index', ['search' => 'qzx', 'cursor' => $cursor]))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $next->id);
});

test('requires authentication', function () {
    $this->getJson(route('users.index'))->assertUnauthorized();
});

test('an outside team keeps only the people who are not its members yet', function () {
    $admin = User::factory()->admin()->create();
    $loner = User::factory()->create(['team_id' => null]);

    $ids = collect($this->actingAs($this->user)
        ->getJson(route('users.index', ['outside_team_id' => $this->team->id]))
        ->assertOk()
        ->json('data'))->pluck('id');

    expect($ids)
        ->toContain($this->outsider->id, $loner->id)
        ->not->toContain($this->user->id, $this->teammate->id, $admin->id);
});

test('an outside team the user cannot access is rejected', function () {
    $this->actingAs($this->user)
        ->getJson(route('users.index', ['outside_team_id' => $this->otherTeam->id]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('outside_team_id');
});
