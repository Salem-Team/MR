<?php

namespace Database\Seeders;

use App\Models\Client;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Seeder;

class ProjectsSeeder extends Seeder
{
    public function run(): void
    {
        $clients = Client::all();
        $users = User::whereIn('role', ['admin', 'employee'])->get();

        if ($clients->isEmpty() || $users->isEmpty()) {
            $this->command->warn('لا توجد عملاء أو مستخدمين. يرجى تشغيل ClientSeeder أولاً.');

            return;
        }

        $projects = [
            [
                'name' => 'مراجعة سنوية - قوائم مالية',
                'description' => 'مراجعة سنوية للقوائم المالية وإعداد تقرير المراجع',
                'client_id' => $clients->random()->id,
                'status' => 'in_progress',
                'start_date' => now()->subMonths(2),
                'end_date' => now()->addMonths(4),
                'budget' => [
                    'fees' => 50000,
                    'honorarium' => 10000,
                    'total' => 60000,
                ],
                'currency' => 'EGP',
                'project_manager_id' => $users->random()->id,
            ],
            [
                'name' => 'إعداد إقرار ضريبي - شركة',
                'description' => 'إعداد إقرار ضريبي سنوي ومراجعة ضريبية',
                'client_id' => $clients->random()->id,
                'status' => 'planning',
                'start_date' => now()->addDays(7),
                'end_date' => now()->addMonths(6),
                'budget' => [
                    'fees' => 35000,
                    'honorarium' => 8000,
                    'total' => 43000,
                ],
                'currency' => 'EGP',
                'project_manager_id' => $users->random()->id,
            ],
            [
                'name' => 'تدقيق داخلي',
                'description' => 'تدقيق داخلي للعمليات المالية والإجراءات',
                'client_id' => $clients->random()->id,
                'status' => 'in_progress',
                'start_date' => now()->subMonths(1),
                'end_date' => now()->addMonths(2),
                'budget' => [
                    'fees' => 30000,
                    'honorarium' => 5000,
                    'total' => 35000,
                ],
                'currency' => 'EGP',
                'project_manager_id' => $users->random()->id,
            ],
            [
                'name' => 'إعداد قوائم مالية سنوية',
                'description' => 'إعداد قوائم مالية وملاحظات مرفقة وفق المعايير',
                'client_id' => $clients->random()->id,
                'status' => 'completed',
                'start_date' => now()->subMonths(3),
                'end_date' => now()->subMonths(1),
                'budget' => [
                    'fees' => 20000,
                    'honorarium' => 3000,
                    'total' => 23000,
                ],
                'currency' => 'EGP',
                'project_manager_id' => $users->random()->id,
                'progress' => 100,
            ],
            [
                'name' => 'استشارة ضريبية ومنح',
                'description' => 'استشارة ضريبية ودراسة منح وإعفاءات',
                'client_id' => $clients->random()->id,
                'status' => 'on_hold',
                'start_date' => now()->subMonths(1),
                'end_date' => now()->addMonths(3),
                'budget' => [
                    'fees' => 25000,
                    'honorarium' => 5000,
                    'total' => 30000,
                ],
                'currency' => 'EGP',
                'project_manager_id' => $users->random()->id,
            ],
        ];

        foreach ($projects as $index => $projectData) {
            $year = date('Y');
            // Generate unique code for each project
            $baseCode = 'PRJ-'.$year.'-'.str_pad($index + 1, 4, '0', STR_PAD_LEFT);

            // Check if code exists, if so, find next available
            $existingProject = Project::where('code', $baseCode)->first();
            if ($existingProject) {
                $count = Project::whereYear('created_at', $year)->count() + 1;
                $baseCode = 'PRJ-'.$year.'-'.str_pad($count + 100, 4, '0', STR_PAD_LEFT);
            }

            $projectData['code'] = $baseCode;
            $projectData['progress'] = $projectData['progress'] ?? 0;
            $projectData['created_by'] = $users->random()->id;

            $teamMembers = $users->count() >= 2 ? $users->random(min(rand(2, 4), $users->count()))->pluck('id')->toArray() : $users->pluck('id')->toArray();
            $project = Project::updateOrCreate(
                ['code' => $projectData['code']],
                $projectData
            );

            if (! empty($teamMembers) && $project->wasRecentlyCreated) {
                $project->teamMembers()->sync($teamMembers);
            } elseif (! empty($teamMembers)) {
                // Only attach new members if project already exists
                $existingMembers = $project->teamMembers()->pluck('users.id')->toArray();
                $newMembers = array_diff($teamMembers, $existingMembers);
                if (! empty($newMembers)) {
                    $project->teamMembers()->attach($newMembers);
                }
            }
        }
    }
}
