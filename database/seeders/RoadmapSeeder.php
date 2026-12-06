<?php

namespace Database\Seeders;

use App\Models\Project;
use App\Models\Roadmap;
use App\Models\RoadmapPhase;
use App\Models\RoadmapTask;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

class RoadmapSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $this->command->info('🗺️  Starting Roadmap Demo Data Seeding...');

        $users = User::where('role', '!=', 'client')->get();
        if ($users->isEmpty()) {
            $this->command->error('❌ No users found. Please create users first.');

            return;
        }

        $projects = Project::all();
        $admin = $users->first();

        // 1. Create Company Roadmaps
        $this->command->info('🏢 Creating Company Roadmaps...');
        $companyRoadmaps = $this->createCompanyRoadmaps($admin);

        // 2. Create Project Roadmaps
        $this->command->info('📋 Creating Project Roadmaps...');
        $projectRoadmaps = $this->createProjectRoadmaps($admin, $projects);

        // 3. Create Phases for Roadmaps
        $this->command->info('📅 Creating Phases...');
        $allRoadmaps = $companyRoadmaps->merge($projectRoadmaps);
        foreach ($allRoadmaps as $roadmap) {
            $this->createPhasesForRoadmap($roadmap, $users);
        }

        // 4. Update Progress for all Roadmaps and Phases
        $this->command->info('📊 Calculating Progress...');
        foreach ($allRoadmaps as $roadmap) {
            // Reload roadmap with relationships
            $roadmap->refresh();
            $roadmap->load(['phases.tasks', 'tasks']);

            // Update phases progress
            foreach ($roadmap->phases as $phase) {
                $phase->load('tasks');
                $phase->progress = $phase->calculateProgress();
                $phase->updateStatusFromProgress();
                $phase->save();
            }

            // Update roadmap progress
            $roadmap->progress = $roadmap->calculateProgress();
            $roadmap->updateStatusFromProgress();
            $roadmap->save();
        }

        $this->command->info('✅ Roadmap Demo Data Seeded Successfully!');
        $this->command->info("   - Created {$allRoadmaps->count()} Roadmaps");
        $this->command->info('   - Created Phases and Tasks with Assignees');
        $this->command->info('   - Progress calculated for all Roadmaps and Phases');
    }

    private function createCompanyRoadmaps(User $admin)
    {
        $roadmaps = collect();

        // Roadmap 1: توسيع المكتب
        $roadmap1 = Roadmap::create([
            'name' => 'خطة توسيع الأعمال 2026',
            'description' => 'خطة استراتيجية لتوسيع نطاق عمل المكتب وزيادة قاعدة العملاء خلال عام 2026',
            'type' => 'company',
            'project_id' => null,
            'status' => 'active',
            'progress' => 0,
            'start_date' => Carbon::now()->startOfYear(),
            'end_date' => Carbon::now()->endOfYear(),
            'created_by' => $admin->id,
        ]);
        $roadmaps->push($roadmap1);

        // Roadmap 2: تحسين العمليات
        $roadmap2 = Roadmap::create([
            'name' => 'تحسين إجراءات المراجعة والمحاسبة',
            'description' => 'خطة لتحسين كفاءة إجراءات المراجعة وتوحيد النماذج والمراجع',
            'type' => 'company',
            'project_id' => null,
            'status' => 'active',
            'progress' => 0,
            'start_date' => Carbon::now()->subMonths(2),
            'end_date' => Carbon::now()->addMonths(4),
            'created_by' => $admin->id,
        ]);
        $roadmaps->push($roadmap2);

        // Roadmap 3: الرقمنة
        $roadmap3 = Roadmap::create([
            'name' => 'الرقمنة والبرامج المحاسبية',
            'description' => 'خطة لتحديث البرامج المحاسبية ورقمنة أرشفة المستندات',
            'type' => 'company',
            'project_id' => null,
            'status' => 'draft',
            'progress' => 0,
            'start_date' => Carbon::now()->addMonth(),
            'end_date' => Carbon::now()->addMonths(6),
            'created_by' => $admin->id,
        ]);
        $roadmaps->push($roadmap3);

        return $roadmaps;
    }

    private function createProjectRoadmaps(User $admin, $projects)
    {
        $roadmaps = collect();

        if ($projects->isEmpty()) {
            $this->command->warn('⚠️  No projects found. Skipping project roadmaps.');

            return $roadmaps;
        }

        // Create roadmaps for first 3 projects
        foreach ($projects->take(3) as $index => $project) {
            $roadmap = Roadmap::create([
                'name' => "خارطة زمنية - {$project->name}",
                'description' => "خطة تنفيذ مشروع {$project->name} مع المراحل والمهام المطلوبة",
                'type' => 'project',
                'project_id' => $project->id,
                'status' => $index === 0 ? 'active' : ($index === 1 ? 'draft' : 'active'),
                'progress' => 0,
                'start_date' => $project->start_date ?? Carbon::now(),
                'end_date' => $project->end_date ?? Carbon::now()->addMonths(6),
                'created_by' => $admin->id,
            ]);
            $roadmaps->push($roadmap);
        }

        return $roadmaps;
    }

    private function createPhasesForRoadmap(Roadmap $roadmap, $users)
    {
        $phasesData = [];

        if ($roadmap->type === 'company') {
            // Phases for company roadmaps
            if (str_contains($roadmap->name, 'توسيع')) {
                $phasesData = [
                    [
                        'name' => 'الربع الأول - التخطيط والتحضير',
                        'description' => 'مرحلة التخطيط والتحضير للتوسع',
                        'target_date' => Carbon::now()->addMonths(3),
                        'order' => 1,
                    ],
                    [
                        'name' => 'الربع الثاني - التنفيذ الأولي',
                        'description' => 'بدء التنفيذ الفعلي للتوسع',
                        'target_date' => Carbon::now()->addMonths(6),
                        'order' => 2,
                    ],
                    [
                        'name' => 'الربع الثالث - التوسع الكامل',
                        'description' => 'إكمال التوسع في جميع المجالات',
                        'target_date' => Carbon::now()->addMonths(9),
                        'order' => 3,
                    ],
                    [
                        'name' => 'الربع الرابع - التقييم والتحسين',
                        'description' => 'تقييم النتائج وتحسين الأداء',
                        'target_date' => Carbon::now()->addMonths(12),
                        'order' => 4,
                    ],
                ];
            } elseif (str_contains($roadmap->name, 'تحسين')) {
                $phasesData = [
                    [
                        'name' => 'تحليل العمليات الحالية',
                        'description' => 'تحليل شامل للعمليات الحالية وتحديد نقاط التحسين',
                        'target_date' => Carbon::now()->addMonth(),
                        'order' => 1,
                    ],
                    [
                        'name' => 'تطبيق التحسينات',
                        'description' => 'تنفيذ التحسينات المخطط لها',
                        'target_date' => Carbon::now()->addMonths(3),
                        'order' => 2,
                    ],
                    [
                        'name' => 'المراقبة والتقييم',
                        'description' => 'مراقبة النتائج وتقييم فعالية التحسينات',
                        'target_date' => Carbon::now()->addMonths(6),
                        'order' => 3,
                    ],
                ];
            } else {
                $phasesData = [
                    [
                        'name' => 'تخطيط الرقمنة',
                        'description' => 'تحديد البرامج المحاسبية وأرشفة المستندات المطلوبة',
                        'target_date' => Carbon::now()->addMonths(2),
                        'order' => 1,
                    ],
                    [
                        'name' => 'التنفيذ',
                        'description' => 'تطبيق البرامج وأرشفة المستندات',
                        'target_date' => Carbon::now()->addMonths(4),
                        'order' => 2,
                    ],
                    [
                        'name' => 'الاختبار والتدريب',
                        'description' => 'اختبار الأنظمة وتدريب الفريق على البرامج المحاسبية',
                        'target_date' => Carbon::now()->addMonths(6),
                        'order' => 3,
                    ],
                ];
            }
        } else {
            // Phases for project roadmaps
            $phasesData = [
                [
                    'name' => 'مرحلة التخطيط',
                    'description' => 'التخطيط التفصيلي للمشروع',
                    'target_date' => Carbon::now()->addMonths(1),
                    'order' => 1,
                ],
                [
                    'name' => 'مرحلة التنفيذ',
                    'description' => 'بدء التنفيذ الفعلي للمشروع',
                    'target_date' => Carbon::now()->addMonths(3),
                    'order' => 2,
                ],
                [
                    'name' => 'مرحلة المراجعة والاختبار',
                    'description' => 'مراجعة النتائج واختبار الجودة',
                    'target_date' => Carbon::now()->addMonths(5),
                    'order' => 3,
                ],
                [
                    'name' => 'مرحلة التسليم',
                    'description' => 'التسليم النهائي للمشروع',
                    'target_date' => Carbon::now()->addMonths(6),
                    'order' => 4,
                ],
            ];
        }

        foreach ($phasesData as $phaseData) {
            $phase = RoadmapPhase::create([
                'roadmap_id' => $roadmap->id,
                'name' => $phaseData['name'],
                'description' => $phaseData['description'],
                'target_date' => $phaseData['target_date'],
                'progress' => 0,
                'status' => 'pending',
                'order' => $phaseData['order'],
            ]);

            // Create tasks for this phase
            $this->createTasksForPhase($phase, $users, $roadmap);
        }

        // Create some standalone tasks (without phase)
        $this->createStandaloneTasks($roadmap, $users);
    }

    private function createTasksForPhase(RoadmapPhase $phase, $users, Roadmap $roadmap)
    {
        $tasksData = [];

        if (str_contains($phase->name, 'تخطيط') || str_contains($phase->name, 'تحليل')) {
            $tasksData = [
                [
                    'name' => 'إعداد خطة العمل التفصيلية',
                    'description' => 'إعداد خطة عمل شاملة ومفصلة',
                    'priority' => 'high',
                    'start_date' => Carbon::now(),
                    'due_date' => Carbon::now()->addWeeks(2),
                ],
                [
                    'name' => 'تحديد الموارد المطلوبة',
                    'description' => 'تحديد جميع الموارد البشرية والمادية المطلوبة',
                    'priority' => 'high',
                    'start_date' => Carbon::now()->addWeek(),
                    'due_date' => Carbon::now()->addWeeks(3),
                ],
                [
                    'name' => 'إعداد الميزانية',
                    'description' => 'إعداد ميزانية تفصيلية للمرحلة',
                    'priority' => 'medium',
                    'start_date' => Carbon::now()->addWeek(),
                    'due_date' => Carbon::now()->addWeeks(2),
                ],
            ];
        } elseif (str_contains($phase->name, 'تنفيذ') || str_contains($phase->name, 'تطبيق')) {
            $tasksData = [
                [
                    'name' => 'بدء التنفيذ الفعلي',
                    'description' => 'بدء تنفيذ الخطة الموضوعة',
                    'priority' => 'urgent',
                    'start_date' => Carbon::now()->addMonth(),
                    'due_date' => Carbon::now()->addMonths(2),
                ],
                [
                    'name' => 'متابعة التقدم',
                    'description' => 'متابعة مستمرة لتقدم العمل',
                    'priority' => 'high',
                    'start_date' => Carbon::now()->addMonth(),
                    'due_date' => Carbon::now()->addMonths(2),
                ],
                [
                    'name' => 'حل المشاكل الطارئة',
                    'description' => 'التعامل مع أي مشاكل أو تحديات',
                    'priority' => 'urgent',
                    'start_date' => Carbon::now()->addMonth(),
                    'due_date' => Carbon::now()->addMonths(2),
                ],
            ];
        } else {
            $tasksData = [
                [
                    'name' => 'مراجعة النتائج',
                    'description' => 'مراجعة شاملة للنتائج المحققة',
                    'priority' => 'medium',
                    'start_date' => Carbon::now()->addMonths(4),
                    'due_date' => Carbon::now()->addMonths(5),
                ],
                [
                    'name' => 'تقييم الأداء',
                    'description' => 'تقييم أداء الفريق والعمليات',
                    'priority' => 'medium',
                    'start_date' => Carbon::now()->addMonths(4),
                    'due_date' => Carbon::now()->addMonths(5),
                ],
            ];
        }

        foreach ($tasksData as $index => $taskData) {
            $task = RoadmapTask::create([
                'roadmap_id' => $roadmap->id,
                'phase_id' => $phase->id,
                'parent_task_id' => null,
                'name' => $taskData['name'],
                'description' => $taskData['description'],
                'progress' => rand(0, 50),
                'status' => $this->getStatusFromProgress($taskData['progress'] ?? 0),
                'priority' => $taskData['priority'],
                'start_date' => $taskData['start_date'],
                'due_date' => $taskData['due_date'],
                'order' => $index + 1,
                'created_by' => $users->random()->id,
            ]);

            // Assign users to task
            $assignedUsers = $users->random(rand(1, 2));
            foreach ($assignedUsers as $user) {
                $task->assignees()->attach($user->id, [
                    'role' => 'primary',
                    'assigned_by' => $users->random()->id,
                    'assigned_at' => Carbon::now(),
                ]);
            }

            // Create subtasks for some tasks
            if ($index === 0 && rand(0, 1)) {
                $this->createSubtasks($task, $users);
            }
        }
    }

    private function createStandaloneTasks(Roadmap $roadmap, $users)
    {
        $standaloneTasks = [
            [
                'name' => 'اجتماع دوري مع الفريق',
                'description' => 'اجتماع أسبوعي لمتابعة التقدم',
                'priority' => 'medium',
                'start_date' => Carbon::now(),
                'due_date' => Carbon::now()->addMonths(6),
            ],
            [
                'name' => 'تحديث التقارير',
                'description' => 'تحديث التقارير الدورية',
                'priority' => 'low',
                'start_date' => Carbon::now(),
                'due_date' => Carbon::now()->addMonths(6),
            ],
        ];

        foreach ($standaloneTasks as $index => $taskData) {
            $task = RoadmapTask::create([
                'roadmap_id' => $roadmap->id,
                'phase_id' => null,
                'parent_task_id' => null,
                'name' => $taskData['name'],
                'description' => $taskData['description'],
                'progress' => $progress = rand(0, 30),
                'status' => $this->getStatusFromProgress($progress),
                'priority' => $taskData['priority'],
                'start_date' => $taskData['start_date'],
                'due_date' => $taskData['due_date'],
                'order' => $index + 1,
                'created_by' => $users->random()->id,
            ]);

            // Assign user to task
            $task->assignees()->attach($users->random()->id, [
                'role' => 'primary',
                'assigned_by' => $users->random()->id,
                'assigned_at' => Carbon::now(),
            ]);
        }
    }

    private function createSubtasks(RoadmapTask $parentTask, $users)
    {
        $subtasksData = [
            [
                'name' => 'تحضير المواد اللازمة',
                'description' => 'تحضير جميع المواد والمستندات المطلوبة',
                'priority' => 'medium',
            ],
            [
                'name' => 'التنسيق مع الأطراف المعنية',
                'description' => 'التنسيق مع جميع الأطراف المعنية',
                'priority' => 'high',
            ],
            [
                'name' => 'المراجعة النهائية',
                'description' => 'المراجعة النهائية قبل التنفيذ',
                'priority' => 'medium',
            ],
        ];

        foreach ($subtasksData as $index => $subtaskData) {
            $subtask = RoadmapTask::create([
                'roadmap_id' => $parentTask->roadmap_id,
                'phase_id' => $parentTask->phase_id,
                'parent_task_id' => $parentTask->id,
                'name' => $subtaskData['name'],
                'description' => $subtaskData['description'],
                'progress' => $progress = rand(0, 80),
                'status' => $this->getStatusFromProgress($progress),
                'priority' => $subtaskData['priority'],
                'start_date' => $parentTask->start_date,
                'due_date' => $parentTask->due_date,
                'order' => $index + 1,
                'created_by' => $users->random()->id,
            ]);

            // Assign user to subtask
            $subtask->assignees()->attach($users->random()->id, [
                'role' => 'secondary',
                'assigned_by' => $users->random()->id,
                'assigned_at' => Carbon::now(),
            ]);
        }
    }

    private function getStatusFromProgress(int $progress): string
    {
        if ($progress === 0) {
            return 'todo';
        } elseif ($progress < 100) {
            return 'in_progress';
        } else {
            return 'completed';
        }
    }
}
