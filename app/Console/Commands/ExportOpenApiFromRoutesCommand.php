<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as RouteFacade;

final class ExportOpenApiFromRoutesCommand extends Command
{
    protected $signature = 'openapi:export
                            {--output=storage/app/openapi-route-stub.json : Path relative to project root or absolute}
                            {--only-api : Only include URIs starting with api/}';

    protected $description = 'Write OpenAPI 3.0.3 from registered Laravel routes; with --only-api, attach default JSON request/response schemas.';

    public function handle(): int
    {
        $rawOutput = (string) $this->option('output');
        $path = $this->resolveOutputPath($rawOutput);
        $onlyApi = (bool) $this->option('only-api');

        $paths = [];
        foreach (RouteFacade::getRoutes() as $route) {
            if (! $route instanceof Route) {
                continue;
            }
            $uri = '/'.ltrim($route->uri(), '/');
            $uri = preg_replace('#/+#', '/', $uri) ?? $uri;
            if ($onlyApi && ! str_starts_with(ltrim($uri, '/'), 'api')) {
                continue;
            }
            foreach ($route->methods() as $method) {
                if ($method === 'HEAD') {
                    continue;
                }
                $verb = strtolower($method);
                $paths[$uri][$verb] = $this->buildOperation($route, $verb, $uri, $onlyApi);
            }
        }

        ksort($paths);

        $doc = [
            'openapi' => '3.0.3',
            'info' => [
                'title' => branding()->displayName().' — route stub',
                'version' => '1.0.0',
                'description' => 'Auto-generated from Route::getRoutes(). Middleware drives security; extend with request/response schemas.',
            ],
            'servers' => [
                ['url' => rtrim((string) config('app.url', 'http://localhost'), '/')],
            ],
            'paths' => $paths,
            'components' => [
                'securitySchemes' => [
                    'sanctum' => [
                        'type' => 'http',
                        'scheme' => 'bearer',
                        'bearerFormat' => 'Sanctum token',
                    ],
                ],
                'responses' => [
                    'Unauthorized' => [
                        'description' => 'Missing or invalid bearer token (e.g. Sanctum).',
                    ],
                    'Forbidden' => [
                        'description' => 'Authenticated but not allowed for this action (RBAC / policy).',
                    ],
                    'UnprocessableEntity' => [
                        'description' => 'Validation failed (typical Laravel 422 JSON errors).',
                    ],
                ],
            ],
        ];

        $json = json_encode($doc, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0755, true);
        }
        file_put_contents($path, $json);

        $this->info('OpenAPI stub written to '.$path.' ('.count($paths).' paths).');

        return self::SUCCESS;
    }

    private function resolveOutputPath(string $raw): string
    {
        if ($raw !== '' && (str_starts_with($raw, '/') || (strlen($raw) > 2 && $raw[1] === ':'))) {
            return $raw;
        }

        return base_path($raw);
    }

    private function trimSummary(string $summary): string
    {
        $summary = str_replace('\\', '\\\\', $summary);
        if (strlen($summary) > 200) {
            return substr($summary, 0, 197).'…';
        }

        return $summary;
    }

    /**
     * @return array<string, mixed>
     */
    private function buildOperation(Route $route, string $verb, string $uri, bool $onlyApi): array
    {
        $name = $route->getName();
        $summary = $name !== null && $name !== ''
            ? (string) $name
            : $route->getActionName();

        $middleware = strtolower(implode(' ', $route->gatherMiddleware()));
        $protected = str_contains($middleware, 'auth')
            || str_contains($middleware, 'sanctum');

        $responses = [
            '200' => [
                'description' => 'Successful response (JSON, redirect, or empty body depending on route).',
            ],
            'default' => [
                'description' => 'Other status codes as returned by the application.',
            ],
        ];

        if ($protected) {
            $responses['401'] = ['$ref' => '#/components/responses/Unauthorized'];
            $responses['403'] = ['$ref' => '#/components/responses/Forbidden'];
        }

        if (in_array($verb, ['post', 'put', 'patch', 'delete'], true)) {
            $responses['422'] = ['$ref' => '#/components/responses/UnprocessableEntity'];
        }

        $operation = [
            'summary' => $this->trimSummary($summary),
            'responses' => $responses,
        ];

        if ($protected) {
            $operation['security'] = [['sanctum' => []]];
        }

        $operation = $this->mergePathEnrichment($verb, $uri, $operation);

        if ($onlyApi) {
            $operation = $this->applyApiDefaultJsonSchemas($verb, $uri, $operation);
        }

        return $operation;
    }

    /**
     * Ensures every API operation documents JSON body (mutating) and JSON response envelopes where missing.
     *
     * @param  array<string, mixed>  $operation
     * @return array<string, mixed>
     */
    private function applyApiDefaultJsonSchemas(string $verb, string $uri, array $operation): array
    {
        if (! str_starts_with(ltrim($uri, '/'), 'api')) {
            return $operation;
        }

        if (in_array($verb, ['post', 'put', 'patch', 'delete'], true) && ! isset($operation['requestBody'])) {
            $operation['requestBody'] = [
                'required' => false,
                'description' => 'Validated by Laravel FormRequest / validator rules in the controller.',
                'content' => [
                    'application/json' => [
                        'schema' => [
                            'type' => 'object',
                            'additionalProperties' => true,
                        ],
                    ],
                ],
            ];
        }

        foreach ($operation['responses'] as $code => &$resp) {
            if (! is_array($resp) || isset($resp['$ref'])) {
                continue;
            }
            if (! is_numeric((string) $code)) {
                continue;
            }
            if ((string) $code === '204') {
                continue;
            }
            if (! isset($resp['content'])) {
                $resp['content'] = [
                    'application/json' => [
                        'schema' => [
                            'type' => 'object',
                            'additionalProperties' => true,
                            'description' => 'Endpoint-specific JSON; see controller / API resource.',
                        ],
                    ],
                ];
            }
        }
        unset($resp);

        return $operation;
    }

    /**
     * @param  array<string, mixed>  $operation
     * @return array<string, mixed>
     */
    private function mergePathEnrichment(string $verb, string $uri, array $operation): array
    {
        /** @var array<string, array<string, mixed>> $extra */
        $extra = config('openapi_path_enrichment', []);
        $key = strtolower($verb.' '.$uri);
        if (! isset($extra[$key]) || ! is_array($extra[$key])) {
            return $operation;
        }
        $patch = $extra[$key];
        if (isset($patch['responses']) && is_array($patch['responses'])) {
            $operation['responses'] = array_replace($operation['responses'] ?? [], $patch['responses']);
            unset($patch['responses']);
        }

        return array_merge($operation, $patch);
    }
}
