<?php

declare(strict_types=1);

/**
 * Merged into openapi:export — keyed by "METHOD /uri" (lowercase method).
 *
 * @var array<string, array<string, mixed>>
 */
return [
    'post /api/v1/auth/login' => [
        'requestBody' => [
            'required' => true,
            'content' => [
                'application/json' => [
                    'schema' => [
                        'type' => 'object',
                        'required' => ['email', 'password'],
                        'properties' => [
                            'email' => ['type' => 'string', 'format' => 'email', 'maxLength' => 255],
                            'password' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255],
                        ],
                    ],
                ],
            ],
        ],
        'responses' => [
            '201' => [
                'description' => 'Authenticated; Sanctum token issued (JSON body in local/testing when exposed).',
                'content' => [
                    'application/json' => [
                        'schema' => [
                            'type' => 'object',
                            'properties' => [
                                'userData' => ['type' => 'object'],
                                'userAbilityRules' => ['type' => 'array', 'items' => ['type' => 'object']],
                                'accessToken' => ['type' => 'string', 'description' => 'Present when API_TOKEN_EXPOSE_IN_JSON or non-httpOnly mode.'],
                            ],
                        ],
                    ],
                ],
            ],
            '422' => ['$ref' => '#/components/responses/UnprocessableEntity'],
        ],
    ],
    'post /api/v1/auth/refresh' => [
        'requestBody' => [
            'required' => true,
            'content' => [
                'application/json' => [
                    'schema' => [
                        'type' => 'object',
                        'required' => ['refresh_token'],
                        'properties' => [
                            'refresh_token' => ['type' => 'string', 'minLength' => 20, 'maxLength' => 512],
                        ],
                    ],
                ],
            ],
        ],
        'responses' => [
            '200' => [
                'description' => 'New access token when API_REFRESH_TOKENS_ENABLED=true.',
                'content' => [
                    'application/json' => [
                        'schema' => [
                            'type' => 'object',
                            'properties' => [
                                'userData' => ['type' => 'object'],
                                'accessToken' => ['type' => 'string'],
                                'refreshToken' => ['type' => 'string'],
                            ],
                        ],
                    ],
                ],
            ],
            '401' => ['description' => 'Invalid or expired refresh token.'],
            '503' => ['description' => 'Refresh tokens disabled.'],
        ],
    ],
    'get /api/v1/employees' => [
        'parameters' => [
            [
                'name' => 'per_page',
                'in' => 'query',
                'schema' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100],
            ],
            [
                'name' => 'search',
                'in' => 'query',
                'schema' => ['type' => 'string', 'maxLength' => 255],
            ],
        ],
        'responses' => [
            '200' => [
                'description' => 'Paginated employee roster (Laravel paginator JSON).',
                'content' => [
                    'application/json' => [
                        'schema' => [
                            'type' => 'object',
                            'description' => 'Standard LengthAwarePaginator shape: data, links, meta.',
                        ],
                    ],
                ],
            ],
        ],
    ],
    'get /api/v1/crm/dashboard' => [
        'responses' => [
            '200' => [
                'description' => 'CRM dashboard payload (cached stub or live metrics).',
                'content' => [
                    'application/json' => [
                        'schema' => [
                            'type' => 'object',
                            'properties' => [
                                'success' => ['type' => 'boolean'],
                                'data' => ['type' => 'object'],
                            ],
                        ],
                    ],
                ],
            ],
        ],
    ],
];
