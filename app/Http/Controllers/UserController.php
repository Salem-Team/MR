<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;

class UserController extends Controller
{
    /**
     * Display the specified user.
     */
    public function show(Request $request, $id)
    {
        $user = User::with(['roles', 'department', 'branch', 'designation'])
            ->findOrFail($id);

        // Check permissions - users can only view their own profile unless they're admin/superadmin or have permission
        $currentUser = auth()->user();
        if ($currentUser->id !== $user->id &&
            ! $currentUser->isSuperAdminOrAdmin() &&
            ! $currentUser->hasPermission('hr.employees.view')) {
            abort(403, 'Unauthorized: You can only view your own profile');
        }

        // Get user statistics
        $stats = $this->getUserStatistics($user);

        // Get user projects
        $projects = $this->getUserProjects($user);

        // Get user tasks
        $tasks = $this->getUserTasks($user);

        // Get recent activity
        $recentActivity = $this->getRecentActivity($user);

        $canViewSalary = $currentUser->canSeeSalaryOf($user);
        if (! $canViewSalary) {
            $stats['salary'] = null;
        }

        return Inertia::render('pages/apps/user/view/[id]', [
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'first_name' => $user->first_name,
                'last_name' => $user->last_name,
                'email' => $user->email,
                'phone' => $user->phone,
                'role' => $user->role,
                'status' => $user->status,
                'profile_picture' => $user->profile_picture,
                'employee_code' => $user->employee_code,
                'date_of_birth' => $user->date_of_birth?->format('Y-m-d'),
                'gender' => $user->gender,
                'joining_date' => $user->joining_date?->format('Y-m-d'),
                'termination_date' => $user->termination_date?->format('Y-m-d'),
                'employment_type' => $user->employment_type,
                'address' => $user->address,
                'city' => $user->city,
                'postal_code' => $user->postal_code,
                'emergency_contact_name' => $user->emergency_contact_name,
                'emergency_contact_phone' => $user->emergency_contact_phone,
                'last_activity_at' => $user->last_activity_at?->format('Y-m-d H:i:s'),
                'created_at' => $user->created_at?->format('Y-m-d H:i:s') ?? null,
                'updated_at' => $user->updated_at?->format('Y-m-d H:i:s') ?? null,
                'salary' => $canViewSalary ? $user->salary : null,
                'roles' => $user->roles->map(function ($role) {
                    return [
                        'id' => $role->id,
                        'name' => $role->name,
                        'name_ar' => $role->name_ar,
                        'slug' => $role->slug,
                        'description' => $role->description,
                        'description_ar' => $role->description_ar,
                    ];
                }),
                'department' => $user->department ? [
                    'id' => $user->department->id,
                    'name' => $user->department->name,
                    'name_ar' => $user->department->name_ar,
                ] : null,
                'branch' => $user->branch ? [
                    'id' => $user->branch->id,
                    'name' => $user->branch->name,
                    'name_ar' => $user->branch->name_ar,
                ] : null,
                'designation' => $user->designation ? [
                    'id' => $user->designation->id,
                    'name' => $user->designation->name,
                    'name_ar' => $user->designation->name_ar,
                ] : null,
            ],
            'stats' => $stats,
            'projects' => $projects,
            'tasks' => $tasks,
            'recentActivity' => $recentActivity,
        ]);
    }

    /**
     * Get user statistics
     */
    private function getUserStatistics(User $user): array
    {
        // Projects statistics
        $projectsQuery = \App\Models\Project::query();
        if ($user->role === 'client') {
            $projectsQuery->where('client_id', $user->id);
        } else {
            $projectsQuery->where(function ($q) use ($user) {
                $q->whereHas('teamMembers', function ($q2) use ($user) {
                    $q2->where('users.id', $user->id);
                })
                    ->orWhere('project_manager_id', $user->id)
                    ->orWhere('created_by', $user->id);
            });
        }

        $totalProjects = $projectsQuery->count();
        $completedProjects = (clone $projectsQuery)->where('status', 'completed')->count();
        $activeProjects = (clone $projectsQuery)->where('status', 'active')->count();

        // Tasks statistics
        $tasksQuery = \App\Models\Task::query();
        if ($user->role === 'client') {
            $tasksQuery->whereHas('project', function ($q) use ($user) {
                $q->where('client_id', $user->id);
            });
        } else {
            $tasksQuery->where(function ($q) use ($user) {
                $q->where('assigned_to', $user->id)
                    ->orWhereHas('project', function ($q2) use ($user) {
                        $q2->where(function ($q3) use ($user) {
                            $q3->whereHas('teamMembers', function ($q4) use ($user) {
                                $q4->where('users.id', $user->id);
                            })
                                ->orWhere('project_manager_id', $user->id)
                                ->orWhere('created_by', $user->id);
                        });
                    });
            });
        }

        $totalTasks = $tasksQuery->count();
        $completedTasks = (clone $tasksQuery)->where('status', 'completed')->count();
        $pendingTasks = (clone $tasksQuery)->where('status', 'todo')->count();
        $inProgressTasks = (clone $tasksQuery)->where('status', 'in_progress')->count();

        // Attendance statistics (last 30 days)
        $attendanceQuery = $user->attendances()
            ->where('date', '>=', now()->subDays(30)->toDateString());

        $totalAttendanceDays = $attendanceQuery->count();
        $presentDays = (clone $attendanceQuery)->where('status', 'present')->count();
        $absentDays = (clone $attendanceQuery)->where('status', 'absent')->count();

        // Salary statistics
        $latestSalary = $user->salaries()->latest()->first();
        $totalSalaries = $user->salaries()->count();

        return [
            'projects' => [
                'total' => $totalProjects,
                'completed' => $completedProjects,
                'active' => $activeProjects,
            ],
            'tasks' => [
                'total' => $totalTasks,
                'completed' => $completedTasks,
                'pending' => $pendingTasks,
                'in_progress' => $inProgressTasks,
            ],
            'attendance' => [
                'total_days' => $totalAttendanceDays,
                'present_days' => $presentDays,
                'absent_days' => $absentDays,
                'attendance_rate' => $totalAttendanceDays > 0 ? round(($presentDays / $totalAttendanceDays) * 100, 2) : 0,
            ],
            'salary' => [
                'latest' => $latestSalary ? [
                    'amount' => (float) $latestSalary->amount,
                    'month' => $latestSalary->month,
                    'year' => $latestSalary->year,
                ] : null,
                'total_count' => $totalSalaries,
            ],
        ];
    }

    /**
     * Get user projects
     */
    private function getUserProjects(User $user): array
    {
        $projectsQuery = \App\Models\Project::with(['client:id,name', 'projectManager:id,name', 'teamMembers:id,name'])
            ->where(function ($q) use ($user) {
                if ($user->role === 'client') {
                    $q->where('client_id', $user->id);
                } else {
                    $q->whereHas('teamMembers', function ($q2) use ($user) {
                        $q2->where('users.id', $user->id);
                    })
                        ->orWhere('project_manager_id', $user->id)
                        ->orWhere('created_by', $user->id);
                }
            })
            ->orderBy('created_at', 'desc')
            ->limit(10);

        return $projectsQuery->get()->map(function ($project) {
            return [
                'id' => $project->id,
                'code' => $project->code,
                'name' => $project->name,
                'status' => $project->status,
                'progress' => $project->progress ?? 0,
                'start_date' => $project->start_date?->format('Y-m-d'),
                'end_date' => $project->end_date?->format('Y-m-d'),
                'client' => $project->client ? [
                    'id' => $project->client->id,
                    'name' => $project->client->name,
                ] : null,
                'project_manager' => $project->projectManager ? [
                    'id' => $project->projectManager->id,
                    'name' => $project->projectManager->name,
                ] : null,
                'team_members_count' => $project->teamMembers->count(),
            ];
        })->toArray();
    }

    /**
     * Get user tasks
     */
    private function getUserTasks(User $user): array
    {
        $tasksQuery = \App\Models\Task::with(['project:id,name,code', 'assignedUser:id,name'])
            ->where(function ($q) use ($user) {
                if ($user->role === 'client') {
                    $q->whereHas('project', function ($q2) use ($user) {
                        $q2->where('client_id', $user->id);
                    });
                } else {
                    $q->where('assigned_to', $user->id)
                        ->orWhereHas('project', function ($q2) use ($user) {
                            $q2->where(function ($q3) use ($user) {
                                $q3->whereHas('teamMembers', function ($q4) use ($user) {
                                    $q4->where('users.id', $user->id);
                                })
                                    ->orWhere('project_manager_id', $user->id)
                                    ->orWhere('created_by', $user->id);
                            });
                        });
                }
            })
            ->orderBy('created_at', 'desc')
            ->limit(10);

        return $tasksQuery->get()->map(function ($task) {
            return [
                'id' => $task->id,
                'title' => $task->name ?? $task->title ?? '',
                'description' => $task->description,
                'status' => $task->status,
                'priority' => $task->priority,
                'due_date' => $task->due_date?->format('Y-m-d'),
                'project' => $task->project ? [
                    'id' => $task->project->id,
                    'name' => $task->project->name,
                    'code' => $task->project->code,
                ] : null,
                'assigned_to' => $task->assignedUser ? [
                    'id' => $task->assignedUser->id,
                    'name' => $task->assignedUser->name,
                ] : null,
            ];
        })->toArray();
    }

    /**
     * Get recent activity
     */
    private function getRecentActivity(User $user): array
    {
        $activities = [];

        // Recent projects
        $recentProjects = \App\Models\Project::where(function ($q) use ($user) {
            if ($user->role === 'client') {
                $q->where('client_id', $user->id);
            } else {
                $q->whereHas('teamMembers', function ($q2) use ($user) {
                    $q2->where('users.id', $user->id);
                })
                    ->orWhere('project_manager_id', $user->id)
                    ->orWhere('created_by', $user->id);
            }
        })
            ->orderBy('updated_at', 'desc')
            ->limit(5)
            ->get();

        foreach ($recentProjects as $project) {
            $activities[] = [
                'type' => 'project',
                'title' => 'تم تحديث المشروع: '.$project->name,
                'description' => 'المشروع: '.$project->code,
                'date' => $project->updated_at?->format('Y-m-d H:i:s') ?? null,
                'icon' => 'tabler-folder',
                'color' => 'primary',
            ];
        }

        // Recent tasks
        $recentTasks = \App\Models\Task::where(function ($q) use ($user) {
            if ($user->role !== 'client') {
                $q->where('assigned_to', $user->id);
            }
        })
            ->orderBy('updated_at', 'desc')
            ->limit(5)
            ->get();

        foreach ($recentTasks as $task) {
            $activities[] = [
                'type' => 'task',
                'title' => 'تم تحديث المهمة: '.$task->title,
                'description' => 'الحالة: '.$task->status,
                'date' => $task->updated_at?->format('Y-m-d H:i:s') ?? null,
                'icon' => 'tabler-checklist',
                'color' => 'info',
            ];
        }

        // Sort by date and limit
        usort($activities, function ($a, $b) {
            return strtotime($b['date']) - strtotime($a['date']);
        });

        return array_slice($activities, 0, 10);
    }
}
