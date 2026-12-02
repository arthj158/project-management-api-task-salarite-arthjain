# Project Management API

REST API for a small project management system. Admins and project managers create projects, add developers and manage tasks. Developers work through the tasks assigned to them and can leave comments. There is also a dashboard endpoint with task counts and progress per project.

Built with Laravel 13 (PHP 8.3), MySQL 8 and Sanctum for token auth.

## Setup

You need PHP 8.3+, Composer and MySQL 8.

```bash
git clone <repo-url> pms-api
cd pms-api
composer install
cp .env.example .env
php artisan key:generate
```

Create the two databases (the second one is only used by the tests):

```sql
CREATE DATABASE pms;
CREATE DATABASE pms_test;
```

`.env.example` assumes MySQL on 127.0.0.1 with user `root` and no password. Change the `DB_` values in `.env` if yours is different. Then:

```bash
php artisan migrate --seed
php artisan serve
```

The API runs at `http://127.0.0.1:8000/api`.

## Test accounts

The seeder creates these users. Password for all of them is `password`.

| Role | Email |
|---|---|
| Admin | admin@pms.test |
| Project manager | priya@pms.test |
| Project manager | rahul@pms.test |
| Developer | amit@pms.test |
| Developer | neha@pms.test |
| Developer | karan@pms.test |
| Developer | sneha@pms.test |

Priya owns "Website Redesign" and "Mobile App MVP", Rahul owns "Internal HR Portal" and "Data Migration". Amit is on two projects. There's one overdue task (Set up CI pipeline) and Data Migration has no tasks, so it shows 0% on the dashboard.

## Tests

```bash
php artisan test
```

The tests use the `pms_test` database (set in `phpunit.xml`), so they won't wipe the seeded data. There are 40 feature tests: login/logout, project permissions, adding members, creating tasks, status changes, access to other people's tasks and the dashboard numbers.

## Endpoints

There's a Postman collection in `docs/PMS.postman_collection.json`. Run Login first, it stores the token for the other requests.

Everything except login needs `Authorization: Bearer <token>`.

| Method | URL | What it does |
|---|---|---|
| POST | /api/login | Returns a token |
| POST | /api/logout | Deletes the current token |
| GET | /api/me | Logged in user |
| GET | /api/projects | Projects you can see (paginated) |
| POST | /api/projects | Create project (admin, PM) |
| GET | /api/projects/{id} | Project with members and tasks |
| PUT | /api/projects/{id} | Update project |
| DELETE | /api/projects/{id} | Delete project |
| POST | /api/projects/{id}/members | Add developers to a project |
| GET | /api/tasks | Task list with search, filters and pagination |
| POST | /api/tasks | Create task (admin, PM) |
| GET | /api/tasks/{id} | Task with comments |
| PUT | /api/tasks/{id} | Update task |
| PATCH | /api/tasks/{id}/status | Change status |
| DELETE | /api/tasks/{id} | Delete task (admin, PM) |
| POST | /api/tasks/{id}/comments | Add comment |
| GET | /api/dashboard | Stats |

`/api/me`, `GET /api/tasks/{id}` and `DELETE /api/tasks/{id}` weren't in the brief but I added them because they were useful while testing.

### Task list filters

`GET /api/tasks?status=in_progress&priority=high&page=1`

- `search` - part of the title
- `project_id`
- `assigned_to` - developer id
- `status` - todo, in_progress, completed
- `priority` - low, medium, high
- `per_page` - default 15, max 100
- `page`

### Responses

Success:

```json
{
  "success": true,
  "message": "Task created successfully.",
  "data": {}
}
```

Error:

```json
{
  "success": false,
  "message": "The task can only be assigned to a developer who is a member of this project.",
  "errors": {
    "assigned_to": ["This developer is not a member of the project."]
  }
}
```

Paginated lists also return `meta` (current_page, per_page, total, last_page).

401 = no/invalid token, 403 = not allowed, 404 = not found, 422 = validation error or a business rule failed.

## Who can do what

| | Admin | Project manager | Developer |
|---|---|---|---|
| Create project | yes | yes | no |
| See project | all | ones they created | ones they're assigned to |
| Edit/delete project, add members | all | ones they created | no |
| Create/delete task | all | in their projects | no |
| See task | all | in their projects | only their own |
| Edit task | yes | yes | status only |
| Reopen completed task | yes | yes | no |
| Comment | yes | in their projects | on their own tasks |

## Rules

- End date can't be before start date. Validation checks it, the service checks it again when only one of the dates is sent in an update, and there's a CHECK constraint on the table as well.
- Project dates can't be changed if that would leave existing tasks outside the new range.
- Only developers can be added as project members. Adding someone who's already a member is ignored.
- A task can only be assigned to a developer who is a member of that project.
- Due date has to be between the project's start and end date.
- Developers can't go from Todo straight to Completed, they have to move the task to In Progress first.
- Only admins and PMs can reopen a completed task.
- These status rules are checked on both `PUT /tasks/{id}` and `PATCH /tasks/{id}/status`, so you can't get around them by using the other endpoint.

Dashboard: pending means not completed, overdue means due date has passed and it's not completed. Completion % is completed / total tasks, rounded to 2 decimals, and 0 for a project with no tasks. For a developer the totals only count their own tasks, but the project percentages are for the whole project.

## How it's put together

- Roles are a column on `users` with a PHP enum. There are only three fixed roles so I didn't think a roles table or a permissions package was worth it. Task status and priority are enums too.
- Access is checked in two places. The `role` middleware blocks routes that a role should never reach (a developer can't hit `POST /api/projects` at all). Policies then check ownership of the actual record, e.g. a PM can only edit projects they created. For list endpoints there's a `visibleTo` scope on the models so the query only returns what the user is allowed to see.
- Business rules are in `app/Services` (ProjectService, TaskService, DashboardService) so the controllers stay small. When a rule fails the service throws `BusinessRuleException`, which turns into a 422 or 403 JSON response.
- Form Requests handle the basic validation. Anything that depends on other data (membership, project dates, status changes) is checked in the services.
- `created_by` and `project_id` aren't fillable. They're always set from the logged in user and the parent project, never from the request body.
- Creating a project with members runs in a transaction, so if a member is invalid the project isn't created either.
- Relations are eager loaded in the controllers to avoid N+1 queries. The dashboard uses `withCount` and a single aggregate query for the task counts, so it's two queries no matter how many projects there are.
- Foreign keys: deleting a project deletes its tasks and comments, deleting a developer leaves their tasks unassigned, and you can't delete a user who created projects or tasks. `project_members` has a unique index on (project_id, user_id).
- API error formatting is done once in `bootstrap/app.php`.

## Assumptions

- There's no register endpoint since the brief only mentions login/logout. Users come from the seeder.
- A PM can only manage projects they created, not other PMs' projects.
- Removing a member from a project isn't implemented because it wasn't one of the required endpoints.
- The Todo to Completed restriction is only for developers. Admins and PMs can set any status.
- Login is limited to 10 attempts per minute.
