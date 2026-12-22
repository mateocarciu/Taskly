# Taskly

Taskly is a self-hosted collaboration workspace for teams inside a company. Tasks, team chat, a shared calendar and video meetings live in one app that runs on your own server, so your team's conversations and files stay with you.

This project was bootstrapped from the official [Laravel Vue Starter Kit](https://github.com/laravel/vue-starter-kit).

![Taskly homepage](public/images/demo.png)

## Features

### Tasks

- **Interactive Kanban board:** drag and drop tasks between columns, rename columns and reorder tasks.
- **Filters:** search by keyword, assignee (or unassigned), tags, and due date (Today, This Week, Overdue, or a custom date or range).
- **Task details:** rich descriptions (Tiptap editor), threaded comments, an activity timeline, attachments (images and PDFs) and automatic link previews.
- **Notifications:** assignees and comment stakeholders are notified in the app and by email.

### Team chat

- **Direct messages, groups and channels:** one-to-one conversations, small groups, and team channels that are either public to the whole team or private and invite-only.
- **Real time:** messages, edits, deletions and reactions appear instantly for everyone in the conversation, over WebSockets (Laravel Reverb).
- **Rich messages:** replies that quote the original message, emoji reactions, editing and deleting, and attachments (images, PDFs, Office and OpenDocument files, text, CSV, Markdown and zip files, up to 50 MB each and 10 per message) with drag-and-drop and an image lightbox.
- **Presence:** see who is online, or when a colleague was last active.
- **Read receipts and typing indicators:** know when your message has been seen (in direct messages and groups of up to 20 people) and when someone is replying.
- **Conversation management:** unread badges, mute, conversation search, and adding, removing or leaving participants.

### Calendar and meetings

- **Calendar:** month, week and day views, with drag-to-select to create an event.
- **Events:** descriptions, date and time pickers, attendees with RSVP (Accepted, Declined, Pending), and privacy controls.
- **Video meetings (Jitsi Meet):** one click adds a video call to an event, and the meeting opens in an in-app room. Use your own Jitsi server or the public one.

### Workspace

- **Dashboard:** task metrics, urgent "To Handle Now" tasks, a column breakdown and a recent activity feed.
- **Teams and roles:** several teams in one instance, with Owner, Admin and Member roles (see [Roles & Permissions](#roles--permissions)).
- **Security:** two-factor authentication, and every piece of data is scoped to the teams a user belongs to.

## Tech Stack

- **Backend:** Laravel 13 (PHP >= 8.4), Inertia.js v3
- **Frontend:** Vue 3, TypeScript
- **Styling:** Tailwind CSS v4 and shadcn-vue
- **Real time:** Laravel Reverb and Laravel Echo
- **Video conferencing:** Jitsi Meet
- **Tests:** Pest
- **CI/CD:** GitHub Actions for tests, linting, versioned releases (semantic-release), Docker image builds and deployment
- **Deployment:** Docker Compose, with a production-ready Dockerfile

## Local Development

### Prerequisites

- **PHP** >= 8.4
- **Composer**
- **Node.js** >= 24
- **NPM**

### Getting Started

1. **Clone the repository.**
2. **Install dependencies and seed the database:**
   ```bash
   composer run setup
   ```
   This installs the Composer and JavaScript dependencies, creates your `.env`, generates the app key, runs the migrations with seed data and builds the front end.

3. **Start the development environment:**
   ```bash
   composer run dev
   ```
   This starts everything the app needs, side by side: the Laravel server, the Vite dev server, the queue worker, the Reverb WebSocket server, the scheduler and a log viewer.

4. Open [http://localhost:8000](http://localhost:8000) in your browser.

### Seeded Test Accounts

The seeded database contains **3 teams** and **8 users**, including a default **owner** and **admin** account. All accounts use the password `password`:

| Account | Email | Role | Teams |
| :--- | :--- | :--- | :--- |
| Owner | `owner@example.com` | Owner | All teams |
| Admin | `admin@example.com` | Admin | All teams |
| User 1, 2, 3 | `test1@example.com` to `test3@example.com` | Member | Team 1 |
| User 4, 5 | `test4@example.com` & `test5@example.com` | Member | Team 2 |
| User 6 | `test6@example.com` | Member | Team 3 |

## Self-Hosting

Taskly is meant to run on your own server. The production setup is a Docker Compose stack, defined in [`docker-compose.prod.yml`](docker-compose.prod.yml):

| Service | Role |
| :--- | :--- |
| `app` | The web app (nginx and PHP-FPM), exposed on `127.0.0.1:8080` |
| `queue-worker` | Runs background jobs: notifications, emails and real-time broadcasts |
| `reverb` | The WebSocket server for chat and presence, exposed on `127.0.0.1:8085` |
| `scheduler` | Runs scheduled tasks, such as keeping presence accurate |
| `mysql` | The database (MySQL 8.4) |

All the Taskly services share the same image, `mateocarciu/taskly`, published with a version tag (for example `v1.4.0`). You can also build it yourself from the [`Dockerfile`](Dockerfile).

### 1. Prepare the server

You need Docker with Compose, and a reverse proxy that handles HTTPS (Traefik, Caddy or nginx). Copy `docker-compose.prod.yml` to a folder on the server, for example `~/taskly`. Next to it, create a `.env` file based on [`.env.example`](.env.example), with `DB_HOST=mysql` and `REVERB_HOST=reverb`. The database and uploaded files are kept in a `data/` folder in the same place.

### 2. Start the stack

```bash
TAG=v1.4.0 docker compose -f docker-compose.prod.yml up -d --wait
```

The `app` container runs the database migrations when it starts.

### 3. Route traffic with your reverse proxy

On your domain:

- send requests whose path starts with **`/app/`** to Reverb at `http://127.0.0.1:8085`, with WebSocket upgrades allowed;
- send everything else to the app at `http://127.0.0.1:8080`.

Keep the trailing slash in `/app/`, so that files such as `/apple-touch-icon.png` still reach the app. Uploads can be up to 100 MB per request: raise your proxy's body size limit and timeouts if needed.

### 4. Create your first account

Seed data is for development only, and there is no public sign-up page: accounts are created by an owner or an admin. Create the first owner account from the command line:

```bash
docker compose -f docker-compose.prod.yml exec --user www-data app php artisan tinker --execute "App\Models\User::create(['name' => 'Jane Doe', 'email' => 'jane@yourcompany.com', 'password' => 'change-me', 'role' => 'owner']);"
```

Sign in with it and change the password. The owner then creates teams and adds everyone else from **Settings → Users**.

### Updating

Pull the new version and restart the stack:

```bash
TAG=v1.5.0 docker compose -f docker-compose.prod.yml pull
TAG=v1.5.0 docker compose -f docker-compose.prod.yml up -d --wait
```

The [deploy workflow](.github/workflows/deploy.yml) automates this: on every push to `main`, it runs the tests, creates a versioned release, builds and pushes the image, then deploys it over SSH.

## Roles & Permissions

Taskly ships with a single-tenant role model. Every account holds one of three **global roles**, and access to teams is granted through explicit **memberships**.

| Role | Scope | Can |
| :--- | :--- | :--- |
| **Owner** | Instance-wide | Everything: create, rename and delete teams, manage users, transfer ownership, promote and demote admins, add and remove members, configure columns |
| **Admin** | Instance-wide | Create and rename teams, add members, promote members and create users, but not delete teams or users, transfer ownership, demote other admins or remove privileged members |
| **Member** | Team-scoped | Use tasks, chat channels and the calendar inside the teams they were explicitly added to |

### How access is scoped

- **Team membership is the source of truth.** A member's teams are stored in the `team_memberships` table. Privileged users (Owner and Admin) implicitly belong to **every** team, so they appear in every team's member list even without an explicit membership.
- **`users.team_id` is only the active-team context** (the team selected in the sidebar's team switcher), not a membership itself.
- **Access checks** go through `canAccessTeam()`: privileged users always pass, and members must have a matching `team_memberships` row. This backs the `Task`, `Tag`, `Column` and `Team` policies, as well as file downloads.
- **Conversations** are visible only to their participants. Public channels are open to every member of their team, and private channels only to the people invited (Owners and Admins can always see them).
- **Active-team middleware (`hasTeam`):** if a user has no active team, Admins and Owners are redirected to the team settings page, and Members to a "pending" screen until an Admin adds them to a team.
- **Removing and demoting:** privileged users cannot be removed from a team, since they always keep access. Demoting an Admin keeps them as an explicit member of the team the demotion happened in, so they don't silently vanish from the member list.
- **New teams** start with default columns (To Do, In Progress, Done), matching the seeder.

## Real-time Chat Setup (Laravel Reverb)

The chat runs on [Laravel Reverb](https://reverb.laravel.com), a WebSocket server that ships with Laravel and runs on your own server: no third-party service such as Pusher is needed. It works together with two background processes:

- **Reverb** keeps a WebSocket open with each browser and pushes new messages, edits, reactions, typing indicators and read receipts as they happen.
- **The queue worker** sends those events to Reverb, so a slow connection never delays the request that posted a message.
- **The scheduler** runs every minute and corrects presence ("online", "active 5 minutes ago") if Reverb restarted without telling the app that users left.

A user counts as online while one of their browser tabs is connected to Reverb, so presence needs no polling.

- **Local development:** the defaults in `.env.example` work as they are, and `composer run dev` starts Reverb, the queue worker and the scheduler. The browser connects to Reverb directly, on `localhost:8080`.
- **Production:** Reverb runs in its own container, and browsers reach it through your reverse proxy, on the app's own domain (see [Route traffic with your reverse proxy](#3-route-traffic-with-your-reverse-proxy)). The page gives the browser the Reverb key at runtime, so no `VITE_REVERB_*` variable is needed and the same Docker image works for any domain.

## Video Conferencing Setup (Jitsi Meet)

Taskly includes video conferencing for calendar events, powered by Jitsi Meet. It works with no configuration, and supports private, on-premise deployments:

- **Public fallback (default):** if `JITSI_DOMAIN` is empty, Taskly uses the public instance (`meet.jit.si`). No API key or extra configuration is needed.
- **Self-hosted:** if your organization hosts its own Jitsi Meet server, set `JITSI_DOMAIN` to its domain (for example `meet.yourcompany.com`).
- **JWT authentication and moderation:** for self-hosted instances secured with token authentication (JWT), set `JITSI_APP_ID` and `JITSI_APP_SECRET`. Taskly then issues signed HS256 JWT tokens that make the event organizer a moderator.

Add or update these variables in your `.env` file:

```env
# Jitsi Meet domain (defaults to meet.jit.si if left blank)
JITSI_DOMAIN=meet.jit.si

# Optional: required only for authenticated / self-hosted Jitsi instances
JITSI_APP_ID=
JITSI_APP_SECRET=
```