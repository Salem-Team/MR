<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Work\StoreProjectRequest;
use App\Http\Requests\Work\UpdateProjectRequest;
use App\Models\Client;
use App\Models\ClientActivity;
use App\Models\Project;
use App\Models\ProjectAttachment;
use App\Services\ProjectChatAuthorizationService;
use App\Services\Work\ProjectInitialInvoiceService;
use App\Support\Work\ProjectTeamHelper;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ProjectApiController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        try {
            $this->authorize('work.projects.view');
            $filters = $request->validateForm([
                'search' => 'sometimes|nullable|string|max:255',
                'status' => 'sometimes|nullable|string|in:planning,in_progress,on_hold,completed,cancelled',
                'per_page' => 'sometimes|integer|min:1|max:100',
            ]);
            $user = $request->user();
            $query = Project::with(['client:id,name,company', 'projectManager:id,name']);

            if ($user->role === 'client') {
                $clientId = $user->resolveLinkedClientId();
                if (! $clientId) {
                    $query->whereRaw('1 = 0');
                } else {
                    $query->where('client_id', $clientId);
                }
            } elseif ($user->hasRestrictedWorkDataScope()) {
                $query->where(function ($q) use ($user) {
                    $q->where('project_manager_id', $user->id)
                        ->orWhereHas('teamMembers', fn ($q) => $q->where('user_id', $user->id));
                });
            }

            if (! empty($filters['search'])) {
                $search = $filters['search'];
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('code', 'like', "%{$search}%")
                        ->orWhereHas('client', function ($q) use ($search) {
                            $q->where('name', 'like', "%{$search}%")->orWhere('company', 'like', "%{$search}%");
                        });
                });
            }
            if (! empty($filters['status'])) {
                $query->where('status', $filters['status']);
            }

            $perPage = (int) ($filters['per_page'] ?? 15);
            $items = $query->orderByDesc('created_at')->paginate($perPage)->withQueryString();

            return response()->json($items);
        } catch (AuthorizationException $e) {
            return response()->json(['message' => 'Unauthorized'], 403);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::channel('single')->error('ProjectApiController::index failed', ['message' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);

            return response()->json(['message' => 'Failed to load projects.'], 500);
        }
    }

    public function store(StoreProjectRequest $request): JsonResponse
    {
        try {
            $this->authorize('work.projects.create');
            $validated = $request->validated();

            if (empty($validated['code'])) {
                $branchId = Client::branchIdForClient(
                    isset($validated['client_id']) ? (int) $validated['client_id'] : null
                );
                $validated['branch_id'] = $branchId;
                $validated['code'] = Project::allocateNextCode((int) date('Y'), $branchId);
            } else {
                $validated['branch_id'] = Client::branchIdForClient(
                    isset($validated['client_id']) ? (int) $validated['client_id'] : null
                );
            }
            $validated['progress'] = 0;
            $validated['created_by'] = $request->user()->id;

            $files = $request->file('attachments', []);
            $teamMembers = ProjectTeamHelper::mergeProjectManagerIntoTeamIds(
                isset($validated['project_manager_id']) ? (int) $validated['project_manager_id'] : null,
                $validated['team_members'] ?? []
            );
            unset($validated['attachments'], $validated['team_members']);

            $project = DB::transaction(function () use ($validated, $teamMembers, $files, $request) {
                $project = Project::create($validated);
                $project->syncStatusFromTasks();
                if ($project->client_id) {
                    ClientActivity::log(
                        $project->client_id,
                        $request->user()->id,
                        'project_created',
                        'تم إنشاء مشروع: '.$project->name.' ('.$project->code.')',
                        'Project',
                        $project->id,
                        null,
                        $project->name
                    );
                }
                ProjectInitialInvoiceService::createIfBillable($project, $request->user()->id);
                if ($teamMembers !== []) {
                    $project->teamMembers()->attach($teamMembers);
                }
                foreach ($files as $file) {
                    if (! $file->isValid()) {
                        continue;
                    }
                    $disk = (string) config('security.project_attachments_disk', 'local');
                    $filename = time().'_'.Str::random(10).'.'.$file->getClientOriginalExtension();
                    $path = $file->storeAs("project-attachments/{$project->id}", $filename, $disk);
                    ProjectAttachment::create([
                        'project_id' => $project->id,
                        'filename' => $filename,
                        'original_filename' => $file->getClientOriginalName(),
                        'file_path' => $path,
                        'disk' => $disk,
                        'file_size' => $file->getSize(),
                        'mime_type' => $file->getMimeType(),
                        'uploaded_by' => $request->user()->id,
                    ]);
                }

                return $project;
            });

            $project->load(['client:id,name,company', 'projectManager:id,name', 'teamMembers:id,name']);

            return response()->json($project, 201);
        } catch (AuthorizationException $e) {
            return response()->json(['message' => 'Unauthorized'], 403);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::channel('single')->error('ProjectApiController::store failed', ['message' => $e->getMessage()]);

            return response()->json(['message' => 'Failed to create project.'], 500);
        }
    }

    public function show(Project $project): JsonResponse
    {
        try {
            $this->authorize('work.projects.view');
            throw_unless(ProjectChatAuthorizationService::canAccessProject(auth()->user(), $project), AuthorizationException::class);
        } catch (AuthorizationException $e) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        try {
            $project->load(['client', 'projectManager', 'teamMembers', 'tasks']);
        } catch (\Throwable $e) {
            Log::channel('single')->error('ProjectApiController::show load failed', ['message' => $e->getMessage()]);

            return response()->json(['message' => 'Failed to load project.'], 500);
        }

        return response()->json($project);
    }

    public function update(UpdateProjectRequest $request, Project $project): JsonResponse
    {
        try {
            $this->authorize('work.projects.edit');
            throw_unless(ProjectChatAuthorizationService::canAccessProject(auth()->user(), $project), AuthorizationException::class);
            $validated = $request->validated();

            $calculatedProgress = $project->calculateProgressFromTasks();
            $validated['progress'] = $calculatedProgress ?? 0;
            if (($validated['status'] ?? $project->status) === 'completed') {
                $validated['progress'] = 100;
            }

            $files = $request->file('attachments', []);
            $teamMembers = ProjectTeamHelper::mergeProjectManagerIntoTeamIds(
                isset($validated['project_manager_id']) ? (int) $validated['project_manager_id'] : null,
                $validated['team_members'] ?? []
            );
            unset($validated['attachments'], $validated['team_members']);
            // مشروع العقد: من قرأ الميزانية محجوبة يعيدها أصفاراً؛ لا تمسح قيمة العقد (كما في الويب)
            if (empty($validated['budget']['fees']) && empty($validated['budget']['honorarium']) && $project->contracts()->exists()) {
                unset($validated['budget']);
            }

            DB::transaction(function () use ($project, $validated, $files, $teamMembers, $request) {
                $project->update($validated);
                if ($project->client_id) {
                    ClientActivity::log(
                        $project->client_id,
                        $request->user()->id,
                        'project_updated',
                        'تم تحديث مشروع: '.$project->name.' ('.$project->code.')',
                        'Project',
                        $project->id,
                        null,
                        $project->name
                    );
                }
                $project->teamMembers()->sync($teamMembers);
                foreach ($files as $file) {
                    if (! $file->isValid()) {
                        continue;
                    }
                    $disk = (string) config('security.project_attachments_disk', 'local');
                    $filename = time().'_'.Str::random(10).'.'.$file->getClientOriginalExtension();
                    $path = $file->storeAs("project-attachments/{$project->id}", $filename, $disk);
                    ProjectAttachment::create([
                        'project_id' => $project->id,
                        'filename' => $filename,
                        'original_filename' => $file->getClientOriginalName(),
                        'file_path' => $path,
                        'disk' => $disk,
                        'file_size' => $file->getSize(),
                        'mime_type' => $file->getMimeType(),
                        'uploaded_by' => $request->user()->id,
                    ]);
                }
            });

            $project->refresh()->load(['client:id,name,company', 'projectManager:id,name', 'teamMembers:id,name']);

            return response()->json($project);
        } catch (AuthorizationException $e) {
            return response()->json(['message' => 'Unauthorized'], 403);
        } catch (\Throwable $e) {
            Log::channel('single')->error('ProjectApiController::update failed', ['message' => $e->getMessage()]);

            return response()->json(['message' => 'Failed to update project.'], 500);
        }
    }

    public function attachmentDownloadUrl(Project $project, ProjectAttachment $attachment): JsonResponse
    {
        try {
            $this->authorize('work.projects.view');
            throw_unless(ProjectChatAuthorizationService::canAccessProject(auth()->user(), $project), AuthorizationException::class);
            if ((int) $attachment->project_id !== (int) $project->id) {
                return response()->json(['message' => 'Not found.'], 404);
            }

            $url = URL::temporarySignedRoute(
                'signed.project.attachment',
                now()->addMinutes(5),
                ['attachment' => $attachment->id]
            );

            return response()->json(['url' => $url, 'expires_in' => 300]);
        } catch (AuthorizationException $e) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }
    }

    public function destroy(Project $project): JsonResponse
    {
        try {
            $this->authorize('work.projects.delete');
            throw_unless(ProjectChatAuthorizationService::canAccessProject(auth()->user(), $project), AuthorizationException::class);
            $project->delete();

            return response()->json(null, 204);
        } catch (AuthorizationException $e) {
            return response()->json(['message' => 'Unauthorized'], 403);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::channel('single')->error('ProjectApiController::destroy failed', ['message' => $e->getMessage()]);

            return response()->json(['message' => 'Failed to delete project.'], 500);
        }
    }
}
