<?php

namespace Database\Seeders;

use App\Models\Project;
use App\Models\Tag;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Seeder;

class TasksSeeder extends Seeder
{
    public function run(): void
    {
        $projects = Project::all();
        $users = User::whereIn('role', ['admin', 'employee'])->get();

        if ($projects->isEmpty() || $users->isEmpty()) {
            $this->command->warn('لا توجد مشاريع أو مستخدمين. يرجى تشغيل ProjectsSeeder أولاً.');

            return;
        }

        // Create some tags if they don't exist
        $tags = [
            ['name' => 'مراجعة', 'color' => '#EF4444', 'icon' => 'file-check'],
            ['name' => 'ضريبي', 'color' => '#3B82F6', 'icon' => 'receipt'],
            ['name' => 'عاجل', 'color' => '#DC2626', 'icon' => 'exclamation'],
            ['name' => 'قوائم مالية', 'color' => '#10B981', 'icon' => 'chart'],
        ];

        foreach ($tags as $tagData) {
            Tag::firstOrCreate(['name' => $tagData['name']], $tagData);
        }

        $allTags = Tag::all();

        foreach ($projects as $project) {
            $tasks = [
                [
                    'name' => 'جمع المستندات والبيانات',
                    'description' => 'جمع القوائم والمستندات المالية من العميل',
                    'project_id' => $project->id,
                    'assigned_to' => $users->random()->id,
                    'priority' => 'high',
                    'status' => 'completed',
                    'start_date' => $project->start_date,
                    'due_date' => now()->addDays(7),
                    'completed_at' => now()->subDays(5),
                    'progress' => 100,
                ],
                [
                    'name' => 'مراجعة الحسابات الأولية',
                    'description' => 'مراجعة دفاتر اليومية والقيود والكشوف',
                    'project_id' => $project->id,
                    'assigned_to' => $users->random()->id,
                    'priority' => 'high',
                    'status' => 'in_progress',
                    'start_date' => now()->subDays(3),
                    'due_date' => now()->addDays(10),
                    'progress' => 60,
                ],
                [
                    'name' => 'إعداد مسودات القوائم',
                    'description' => 'إعداد مسودات قائمة المركز المالي وقائمة الدخل',
                    'project_id' => $project->id,
                    'assigned_to' => $users->random()->id,
                    'priority' => 'medium',
                    'status' => 'in_progress',
                    'start_date' => now()->subDays(2),
                    'due_date' => now()->addDays(15),
                    'progress' => 40,
                ],
                [
                    'name' => 'مراجعة ضريبية',
                    'description' => 'مراجعة الالتزامات الضريبية والإقرارات',
                    'project_id' => $project->id,
                    'assigned_to' => $users->random()->id,
                    'priority' => 'high',
                    'status' => 'todo',
                    'start_date' => now()->addDays(5),
                    'due_date' => now()->addDays(20),
                    'progress' => 0,
                ],
                [
                    'name' => 'إعداد التقرير النهائي',
                    'description' => 'إعداد تقرير المراجع وملاحظات الإفصاح',
                    'project_id' => $project->id,
                    'assigned_to' => $users->random()->id,
                    'priority' => 'medium',
                    'status' => 'todo',
                    'start_date' => now()->addDays(25),
                    'due_date' => now()->addDays(35),
                    'progress' => 0,
                ],
            ];

            foreach ($tasks as $taskData) {
                $taskData['created_by'] = $users->random()->id;
                $taskData['government_entity'] = 'الهيئة العامة للضرائب';
                $taskData['city'] = 'القاهرة';

                $task = Task::updateOrCreate(
                    [
                        'name' => $taskData['name'],
                        'project_id' => $taskData['project_id'],
                    ],
                    $taskData
                );

                // Attach random tags
                if ($allTags->isNotEmpty() && $task->wasRecentlyCreated) {
                    $randomTags = $allTags->random(rand(1, 2))->pluck('id')->toArray();
                    $task->tags()->sync($randomTags);
                }
            }
        }
    }
}
