<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RedirectsPastLastPage;
use App\Http\Requests\TeamIndexRequest;
use App\Http\Requests\TeamMemberStoreRequest;
use App\Http\Requests\TeamSaveRequest;
use App\Http\Resources\TeamResource;
use App\Models\Team;
use App\Models\User;
use App\Services\TeamService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TeamController extends Controller
{
    use RedirectsPastLastPage;

    public function __construct(private TeamService $teamService) {}

    public function index(TeamIndexRequest $request): Response|RedirectResponse
    {
        $user = $request->user();
        $team = $this->teamService->currentTeam($user);
        $search = $request->validated('search');
        $members = $team ? $this->teamService->paginateMembers($team, $search) : null;

        if ($members && $redirect = $this->redirectPastLastPage($members, $request)) {
            return $redirect;
        }

        return Inertia::render('settings/Teams', [
            'teams' => TeamResource::collection($this->teamService->listForSettings($user)),
            'currentTeamId' => $user->team_id,
            'members' => $members,
            'filters' => ['search' => $search ?? ''],
            'canManage' => $user->isPrivileged(),
            'isOwner' => $user->isOwner(),
        ]);
    }

    /**
     * Landing page for members who have not been added to any team yet.
     */
    public function pending(Request $request): Response|RedirectResponse
    {
        $user = $request->user();

        if ($user->team_id !== null) {
            return redirect()->route('dashboard');
        }

        if ($user->isPrivileged()) {
            return redirect()->route('teams.index');
        }

        return Inertia::render('teams/Pending');
    }

    public function store(TeamSaveRequest $request): RedirectResponse
    {
        $this->authorize('create', Team::class);

        $this->teamService->create($request->validated('name'), $request->user());

        return redirect()->route('teams.index');
    }

    public function update(TeamSaveRequest $request, Team $team): RedirectResponse
    {
        $this->authorize('rename', $team);

        $this->teamService->rename($team, $request->validated('name'));

        return redirect()->route('teams.index');
    }

    public function destroy(Team $team): RedirectResponse
    {
        $this->authorize('delete', $team);

        $this->teamService->delete($team);

        return redirect()->route('teams.index');
    }

    public function switch(Request $request, Team $team): RedirectResponse
    {
        $this->authorize('switch', $team);

        $this->teamService->setActiveTeam($request->user(), $team);

        return back();
    }

    public function addMember(TeamMemberStoreRequest $request, Team $team): RedirectResponse
    {
        $this->authorize('addMember', $team);

        $user = $this->teamService->addMember($team, $request->validated('user_id'));

        return back(fallback: route('teams.index'))
            ->with('success', "{$user->name} added to {$team->name}.");
    }

    public function removeMember(Team $team, User $user): RedirectResponse
    {
        $this->authorize('removeMember', [$team, $user]);

        $this->teamService->removeMember($team, $user);

        return back(fallback: route('teams.index'));
    }

    public function promote(Team $team, User $user): RedirectResponse
    {
        $this->authorize('promote', [$team, $user]);

        $this->teamService->promoteToAdmin($user);

        return back(fallback: route('teams.index'));
    }

    public function demote(Team $team, User $user): RedirectResponse
    {
        $this->authorize('demote', [$team, $user]);

        $this->teamService->demoteToMember($user, $team);

        return back(fallback: route('teams.index'));
    }
}
