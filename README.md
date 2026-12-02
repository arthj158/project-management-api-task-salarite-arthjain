# Project Management API

REST API for managing projects, developers and tasks.

Laravel 13, PHP 8.3, MySQL 8, Sanctum.

## Setup

Needs PHP 8.3+, Composer and MySQL 8.

```bash
git clone <repo-url> pms-api
cd pms-api
composer install
cp .env.example .env
php artisan key:generate
```

Create the databases (`pms_test` is for tests):

```sql
CREATE DATABASE pms;
CREATE DATABASE pms_test;
```

Update the `DB_` values in `.env` if needed (default is `root` with no password), then:

```bash
php artisan migrate --seed
php artisan serve
```

API: `http://127.0.0.1:8000/api`

## Test accounts

Password for all: `password`

| Role | Email |
|---|---|
| Admin | admin@pms.test |
| Project manager | priya@pms.test, rahul@pms.test |
| Developer | amit@pms.test, neha@pms.test, karan@pms.test, sneha@pms.test |

Seed data has tasks in every status, one overdue task and one project with no tasks (shows 0%).

## Tests

```bash
php artisan test
```

- 41 feature tests
- Run on the `pms_test` database, so seeded data is safe

## Endpoints

Postman collection: `docs/PMS.postman_collection.json` (run Login first, it saves the token).

All routes except login need `Authorization: Bearer <token>`.

| Method | URL | Description |
|---|---|---|
| POST | /api/login | Login, returns token |
| POST | /api/logout | Logout |
| GET | /api/me | Current user |
| GET | /api/projects | List projects |
| POST | /api/projects | Create project |
| GET | /api/projects/{id} | Project with members and tasks |
| PUT | /api/projects/{id} | Update project |
| DELETE | /api/projects/{id} | Delete project |
| POST | /api/projects/{id}/members | Assign developers |
| GET | /api/tasks | List tasks |
| POST | /api/tasks | Create task |
| GET | /api/tasks/{id} | Task with comments |
| PUT | /api/tasks/{id} | Update task |
| PATCH | /api/tasks/{id}/status | Change status |
| DELETE | /api/tasks/{id} | Delete task |
| POST | /api/tasks/{id}/comments | Add comment |
| GET | /api/dashboard | Dashboard stats |

`/me`, `GET /tasks/{id}` and `DELETE /tasks/{id}` are extra.

Task filters: `search`, `project_id`, `assigned_to`, `status`, `priority`, `per_page`, `page`

```
GET /api/tasks?status=in_progress&priority=high&page=1
```

Response format:

```json
{ "success": true, "message": "...", "data": {} }
{ "success": false, "message": "...", "errors": {} }
```

Status codes: 401 not logged in, 403 not allowed, 404 not found, 422 validation or rule failed.

## Permissions

| | Admin | Project manager | Developer |
|---|---|---|---|
| Create project | yes | yes | no |
| View project | all | own | assigned |
| Edit/delete project, add members | all | own | no |
| Create/delete task | all | own projects | no |
| View task | all | own projects | own tasks |
| Update task | yes | yes | status only |
| Reopen completed task | yes | yes | no |

## Business rules

- End date can't be before start date
- Only developers can be project members
- Task can only be assigned to a member of its project
- Due date must be within project dates
- Developers can't go from Todo to Completed directly
- Only admin/PM can reopen a completed task
- Developers can't delete tasks

Dashboard:
- Pending = not completed
- Overdue = past due date and not completed
- Completion % = completed / total, 0 if no tasks

## Implementation notes

- Roles stored as a column with a PHP enum (only 3 fixed roles)
- `role` middleware blocks routes by role
- Policies check ownership of each record
- `visibleTo` scope filters list queries by user
- Business logic in `app/Services`, controllers kept thin
- Form Requests for validation, API Resources for responses
- Transaction used when creating a project with members
- Eager loading to avoid N+1 queries
- Foreign keys, indexes and a unique key on project members
- `created_by` and `project_id` are set by the code, not from request input

## Assumptions

- No register endpoint, users come from the seeder
- A PM manages only the projects they created
- Removing project members not implemented (not in the brief)
- Login limited to 10 attempts per minute
