<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\Branch;
use App\Models\Client;
use App\Models\Contract;
use App\Models\Project;
use App\Models\Tag;
use App\Models\Task;
use App\Models\TaskAttachment;
use App\Models\TaskComment;
use App\Models\TaskCommentAttachment;
use App\Models\TaskDependency;
use App\Models\TaskSubtask;
use App\Models\TaskSubtaskAttachment;
use App\Models\User;
use App\Models\UserSession;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Hits every registered route whose URI starts with "api/" once per allowed HTTP verb (except HEAD).
 * Non-DELETE verbs run first in {@see every_api_prefixed_route_is_reachable_without_server_error};
 * DELETE runs in a separate test so bindings stay valid until the delete phase.
 *
 * Asserts no 5xx/502/503/504 so the full API surface is wired without server errors.
 */
final class AllApiRoutesSmokeTest extends TestCase
{
    private User $super;

    /** @var array<string, string|int> */
    private array $bindings = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\UserSeeder::class);
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        Cache::forget('app_permission_slugs');

        $this->super = User::where('email', 'superadmin@admin.com')->firstOrFail();
        $this->super->clearPermissionSlugsCache();

        $branch = Branch::create([
            'name' => 'Smoke Branch',
            'code' => 'SM-BR-'.substr(uniqid(), -6),
            'is_active' => true,
        ]);
        $client = Client::create([
            'name' => 'Smoke Client',
            'email' => 'smoke-'.uniqid('', true).'@test.local',
            'status' => 'active',
        ]);
        $project = Project::create([
            'name' => 'Smoke Project',
            'code' => 'SM-P-'.substr(uniqid(), -6),
            'client_id' => $client->id,
            'status' => 'planning',
            'start_date' => now()->subDay(),
        ]);
        $task = Task::create([
            'name' => 'Smoke Task',
            'project_id' => $project->id,
            'priority' => 'medium',
            'status' => 'todo',
            'created_by' => $this->super->id,
        ]);
        $taskB = Task::create([
            'name' => 'Smoke Task B',
            'project_id' => $project->id,
            'priority' => 'low',
            'status' => 'todo',
            'created_by' => $this->super->id,
        ]);
        $contract = Contract::create([
            'contract_number' => 'SM-C-'.substr(uniqid(), -8),
            'subject' => 'Smoke subject',
            'title' => 'Smoke title',
            'client_id' => $client->id,
            'type' => 'service',
            'status' => 'draft',
            'start_date' => now()->toDateString(),
            'end_date' => now()->addYear()->toDateString(),
            'created_by' => $this->super->id,
        ]);
        $comment = TaskComment::create([
            'task_id' => $task->id,
            'user_id' => $this->super->id,
            'content' => 'Smoke comment',
            'type' => TaskComment::TYPE_TEXT,
        ]);
        $attachment = TaskAttachment::create([
            'task_id' => $task->id,
            'filename' => 'smoke.bin',
            'original_filename' => 'smoke.bin',
            'file_path' => 'task-attachments/smoke-'.uniqid().'.bin',
            'file_size' => 1,
            'mime_type' => 'application/octet-stream',
            'uploaded_by' => $this->super->id,
        ]);
        $commentAttachment = TaskCommentAttachment::create([
            'task_comment_id' => $comment->id,
            'file_path' => 'comments/smoke-'.uniqid().'.bin',
            'original_filename' => 'c.bin',
            'mime_type' => 'application/octet-stream',
            'file_size' => 1,
            'type' => 'file',
        ]);
        $subtask = TaskSubtask::create([
            'task_id' => $task->id,
            'title' => 'Smoke subtask',
            'is_completed' => false,
            'order_index' => 0,
            'created_by' => $this->super->id,
        ]);
        $subtaskAttachment = TaskSubtaskAttachment::create([
            'task_subtask_id' => $subtask->id,
            'filename' => 'ss.bin',
            'original_filename' => 'ss.bin',
            'file_path' => 'subtask-att/smoke-'.uniqid().'.bin',
            'file_size' => 1,
            'mime_type' => 'application/octet-stream',
            'uploaded_by' => $this->super->id,
        ]);
        $dependency = TaskDependency::create([
            'task_id' => $task->id,
            'depends_on_task_id' => $taskB->id,
            'created_by' => $this->super->id,
        ]);
        $tag = Tag::firstOrCreate(
            ['name' => 'smoke-tag-'.substr(uniqid(), -8)],
            ['color' => '#111111']
        );

        $userSession = UserSession::query()->create([
            'user_id' => $this->super->id,
            'laravel_session_id' => 'smoke-session-'.uniqid(),
            'device_info' => 'phpunit',
            'ip_address' => '127.0.0.1',
            'user_agent' => 'phpunit',
            'last_seen_at' => now(),
            'expires_at' => now()->addDay(),
        ]);

        $this->bindings = [
            'branch' => $branch->id,
            'client' => $client->id,
            'project' => $project->id,
            'task' => $task->id,
            'contract' => $contract->id,
            'employee' => $this->super->id,
            'comment' => $comment->id,
            'attachment' => $attachment->id,
            'commentAttachment' => $commentAttachment->id,
            'subtask' => $subtask->id,
            'dependency' => $dependency->id,
            'tag' => $tag->id,
            'userSession' => $userSession->id,
        ];
    }

    #[Test]
    public function every_api_prefixed_route_is_reachable_without_server_error(): void
    {
        $routes = collect(\Illuminate\Support\Facades\Route::getRoutes()->getRoutes())
            ->filter(fn ($r) => str_starts_with($r->uri(), 'api/'))
            ->values();

        $this->assertGreaterThan(60, $routes->count(), 'Expected a large api/* route surface (see deployment audit).');

        $cases = [];
        foreach ($routes as $route) {
            foreach ($route->methods() as $method) {
                if ($method === 'HEAD') {
                    continue;
                }
                if ($method === 'DELETE') {
                    continue;
                }
                $cases[] = ['route' => $route, 'method' => $method];
            }
        }

        usort($cases, function (array $a, array $b): int {
            $order = ['GET' => 0, 'POST' => 1, 'PUT' => 2, 'PATCH' => 3];

            return ($order[$a['method']] ?? 99) <=> ($order[$b['method']] ?? 99);
        });

        foreach ($cases as ['route' => $route, 'method' => $method]) {
            $path = '/'.$this->substituteUri($route->uri());
            $middleware = $route->gatherMiddleware();
            $mw = implode(' ', $middleware);
            $usesSanctum = str_contains($mw, 'auth:sanctum');
            $usesWeb = str_contains($mw, 'Authenticate:web');

            if ($usesSanctum) {
                Sanctum::actingAs($this->super);
            } elseif ($usesWeb) {
                $this->actingAs($this->super);
            }

            $response = $this->invokeRoute($method, $path);

            $status = $response->getStatusCode();
            $this->assertLessThan(
                500,
                $status,
                "Server error on {$method} {$path} (action {$route->getActionName()})",
            );
            $this->assertJsonBodyWhenAdvertised($response, $method, $path, $route->getActionName());
        }

        $this->assertGreaterThanOrEqual(
            76,
            $routes->count(),
            'Expected at least 76 registered api/* route rows (see deployment audit).',
        );
    }

    #[Test]
    public function every_api_prefixed_delete_route_is_reachable_without_server_error(): void
    {
        $routes = collect(\Illuminate\Support\Facades\Route::getRoutes()->getRoutes())
            ->filter(fn ($r) => str_starts_with($r->uri(), 'api/'))
            ->values();

        $deletePaths = [];
        foreach ($routes as $route) {
            if (! in_array('DELETE', $route->methods(), true)) {
                continue;
            }
            $path = '/'.$this->substituteUri($route->uri());
            if (preg_match('#/employees/(\d+)$#', $path, $m) && (int) $m[1] === (int) $this->super->id) {
                continue;
            }
            $deletePaths[] = ['path' => $path, 'action' => $route->getActionName()];
        }

        usort($deletePaths, fn (array $a, array $b): int => $this->apiDeletePathPriority($a['path']) <=> $this->apiDeletePathPriority($b['path']));

        Sanctum::actingAs($this->super);

        foreach ($deletePaths as ['path' => $path, 'action' => $action]) {
            $response = $this->deleteJson($path);
            $status = $response->getStatusCode();
            $this->assertLessThan(
                500,
                $status,
                "Server error on DELETE {$path} (action {$action})",
            );
            $this->assertJsonBodyWhenAdvertised($response, 'DELETE', $path, $action);
        }

        $this->assertGreaterThanOrEqual(
            1,
            count($deletePaths),
            'Expected at least one registered DELETE under api/* (v1 apiResource).',
        );
    }

    private function apiDeletePathPriority(string $path): int
    {
        // Children / dependents first to respect typical FK order for v1 CRUD smoke data.
        if (str_contains($path, '/tasks/')) {
            return 10;
        }
        if (str_contains($path, '/contracts/')) {
            return 20;
        }
        if (str_contains($path, '/projects/')) {
            return 30;
        }
        if (str_contains($path, '/clients/')) {
            return 40;
        }
        if (str_contains($path, '/branches/')) {
            return 50;
        }
        if (str_contains($path, '/employees/')) {
            return 60;
        }

        return 100;
    }

    /**
     * When the response declares JSON, body must decode (catches empty/invalid JSON regressions).
     */
    private function assertJsonBodyWhenAdvertised(
        \Illuminate\Testing\TestResponse $response,
        string $method,
        string $path,
        string $action,
    ): void {
        $raw = $response->getContent();
        if ($raw === '' || $raw === false) {
            return;
        }
        $ct = strtolower((string) $response->headers->get('Content-Type', ''));
        if ($ct === '') {
            return;
        }
        if (! str_contains($ct, 'json') && ! str_contains($ct, 'javascript')) {
            return;
        }
        try {
            json_decode($raw, false, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            $this->fail("Invalid JSON body on {$method} {$path} ({$action}): ".$e->getMessage());
        }
    }

    private function substituteUri(string $uri): string
    {
        $out = $uri;
        foreach ($this->bindings as $name => $id) {
            $out = str_replace('{'.$name.'}', (string) $id, $out);
        }

        if (preg_match('/\{[a-zA-Z_]+\}/', $out)) {
            $this->fail('Unbound route parameters remain in URI: '.$out);
        }

        return $out;
    }

    private function invokeRoute(string $method, string $path): \Illuminate\Testing\TestResponse
    {
        $m = strtoupper($method);

        if ($path === '/api/auth/login' || $path === '/api/v1/auth/login') {
            return $this->postJson($path, [
                'email' => 'superadmin@admin.com',
                'password' => 'admin123',
            ]);
        }

        if ($path === '/api/auth/register' || $path === '/api/v1/auth/register') {
            return $this->postJson($path, [
                'email' => 'superadmin@admin.com',
                'password' => 'x',
                'name' => 'x',
            ]);
        }

        if ($m === 'GET') {
            return $this->getJson($path);
        }

        if ($m === 'POST') {
            return $this->postJson($path, []);
        }

        if ($m === 'PUT') {
            return $this->putJson($path, []);
        }

        if ($m === 'PATCH') {
            return $this->patchJson($path, []);
        }

        $this->fail('Unsupported method '.$m.' for '.$path);
    }
}
