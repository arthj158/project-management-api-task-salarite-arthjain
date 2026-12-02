<?php

namespace Database\Seeders;

use App\Models\Project;
use App\Models\Task;
use App\Models\TaskComment;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        User::factory()->admin()->create(['name' => 'Admin User', 'email' => 'admin@pms.test']);

        $priya = User::factory()->projectManager()->create(['name' => 'Priya Sharma', 'email' => 'priya@pms.test']);
        $rahul = User::factory()->projectManager()->create(['name' => 'Rahul Verma', 'email' => 'rahul@pms.test']);

        $amit = User::factory()->developer()->create(['name' => 'Amit Kumar', 'email' => 'amit@pms.test']);
        $neha = User::factory()->developer()->create(['name' => 'Neha Gupta', 'email' => 'neha@pms.test']);
        $karan = User::factory()->developer()->create(['name' => 'Karan Mehta', 'email' => 'karan@pms.test']);
        $sneha = User::factory()->developer()->create(['name' => 'Sneha Iyer', 'email' => 'sneha@pms.test']);

        $website = $this->project($priya, 'Website Redesign', 'New design and content for the company website.', -30, 60);
        $website->members()->attach([$amit->id, $neha->id]);

        $wireframes = $this->task($website, $amit, 'Create wireframes', 'high', 'completed', -20);
        $landing = $this->task($website, $amit, 'Build landing page', 'high', 'in_progress', 10);
        $this->task($website, $neha, 'Set up CI pipeline', 'medium', 'todo', -3);
        $this->task($website, $neha, 'Write content for About page', 'low', 'todo', 20);

        $mobile = $this->project($priya, 'Mobile App MVP', 'First version of the customer app for Android and iOS.', -10, 90);
        $mobile->members()->attach([$karan->id, $amit->id]);

        $this->task($mobile, $karan, 'Design login screen', 'medium', 'completed', -2);
        $this->task($mobile, $karan, 'Integrate push notifications', 'high', 'todo', 30);
        $this->task($mobile, $amit, 'API authentication', 'high', 'in_progress', 15);

        $hr = $this->project($rahul, 'Internal HR Portal', 'Leave requests and employee records for the HR team.', -5, 45);
        $hr->members()->attach([$sneha->id]);

        $leave = $this->task($hr, $sneha, 'Leave request form', 'high', 'in_progress', 7);
        $this->task($hr, $sneha, 'Employee directory', 'medium', 'todo', 12);

        $this->project($rahul, 'Data Migration', 'Move data from the old CRM to the new system.', 7, 60);

        $this->comment($wireframes, $priya, 'Looks good, approved.');
        $this->comment($landing, $amit, 'Hero section done, working on the footer.');
        $this->comment($landing, $priya, 'Please keep it mobile friendly.');
        $this->comment($leave, $sneha, 'Form is ready, adding validation now.');
    }

    private function project(User $manager, string $name, string $description, int $startsInDays, int $endsInDays): Project
    {
        return Project::factory()->for($manager, 'creator')->create([
            'name' => $name,
            'description' => $description,
            'start_date' => now()->addDays($startsInDays)->toDateString(),
            'end_date' => now()->addDays($endsInDays)->toDateString(),
        ]);
    }

    private function task(Project $project, User $assignee, string $title, string $priority, string $status, int $dueInDays): Task
    {
        return Task::factory()->for($project)->create([
            'assigned_to' => $assignee->id,
            'title' => $title,
            'description' => null,
            'priority' => $priority,
            'status' => $status,
            'due_date' => now()->addDays($dueInDays)->toDateString(),
        ]);
    }

    private function comment(Task $task, User $author, string $body): TaskComment
    {
        return TaskComment::factory()->for($task)->for($author)->create(['body' => $body]);
    }
}