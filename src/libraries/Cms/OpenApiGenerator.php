<?php

declare(strict_types=1);

namespace Yllumi\Sayagi\libraries\Cms;

/**
 * Builds an OpenAPI 3.0 document from the collections exposed by the API.
 */
final class OpenApiGenerator
{
    public function __construct(private CollectionManager $collections)
    {
    }

    /**
     * @return array<string,mixed>
     */
    public function generate(string $baseUrl, string $apiPrefix = '/api/v1'): array
    {
        $paths       = [];
        $schemas     = [];
        $collections = array_values(array_filter(
            $this->collections->all(false),
            static fn (array $collection) => !empty($collection['is_api_enabled'])
        ));

        foreach ($collections as $collection) {
            $slug        = (string) $collection['slug'];
            $schemaName  = $this->schemaName($slug);
            $schemas[$schemaName]        = $this->schema($collection);
            $schemas[$schemaName . 'Input'] = $this->inputSchema($collection);

            $paths['/' . $slug] = [
                'get'  => $this->listOperation($collection, $schemaName),
                'post' => $this->writeOperation($collection, $schemaName, 'create'),
            ];

            $paths['/' . $slug . '/{id}'] = [
                'get'    => $this->readOperation($collection, $schemaName),
                'put'    => $this->writeOperation($collection, $schemaName, 'replace'),
                'patch'  => $this->writeOperation($collection, $schemaName, 'patch'),
                'delete' => $this->deleteOperation($collection),
            ];
        }

        $paths['/uploads'] = [
            'post' => $this->uploadOperation(),
        ];

        return [
            'openapi' => '3.0.3',
            'info'    => [
                'title'       => 'Headless CMS API',
                'description' => 'REST API generated automatically from the yllumi/sayagi CMS collections.',
                'version'     => '1.0.0',
            ],
            'servers' => [
                ['url' => rtrim($baseUrl, '/') . '/' . ltrim($apiPrefix, '/')],
            ],
            'security' => [
                ['ApiKeyAuth' => []],
            ],
            'paths'      => $paths,
            'components' => [
                'securitySchemes' => [
                    'ApiKeyAuth' => [
                        'type' => 'apiKey',
                        'in'   => 'header',
                        'name' => 'X-API-Key',
                    ],
                ],
                'schemas' => array_merge($schemas, [
                    'Error' => [
                        'type'       => 'object',
                        'properties' => [
                            'success' => ['type' => 'boolean', 'example' => false],
                            'error'   => ['type' => 'string', 'example' => 'unauthenticated'],
                            'message' => ['type' => 'string'],
                            'errors'  => ['type' => 'object', 'additionalProperties' => ['type' => 'string']],
                        ],
                    ],
                    'Upload' => [
                        'type'       => 'object',
                        'properties' => [
                            'url'  => ['type' => 'string'],
                            'path' => ['type' => 'string'],
                            'mime' => ['type' => 'string'],
                            'size' => ['type' => 'integer'],
                            'name' => ['type' => 'string'],
                        ],
                    ],
                ]),
                'responses' => [
                    'Unauthorized' => [
                        'description' => 'Missing or invalid API key',
                        'content'     => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Error']]],
                    ],
                    'Forbidden' => [
                        'description' => 'Key scope or collection access denied',
                        'content'     => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Error']]],
                    ],
                    'NotFound' => [
                        'description' => 'Collection or entry not found',
                        'content'     => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Error']]],
                    ],
                    'ValidationError' => [
                        'description' => 'Payload validation failed',
                        'content'     => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Error']]],
                    ],
                ],
            ],
        ];
    }

    /**
     * @param array<string,mixed> $collection
     * @return array<string,mixed>
     */
    private function listOperation(array $collection, string $schemaName): array
    {
        return [
            'summary'     => 'List ' . $collection['name'],
            'operationId' => 'list_' . $collection['slug'],
            'tags'        => [(string) $collection['name']],
            'parameters'  => $this->listParameters($collection),
            'responses'   => [
                '200' => [
                    'description' => 'Paginated entries',
                    'content'     => [
                        'application/json' => [
                            'schema' => [
                                'type'       => 'object',
                                'properties' => [
                                    'success' => ['type' => 'boolean'],
                                    'data'    => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/' . $schemaName]],
                                    'meta'    => [
                                        'type'       => 'object',
                                        'properties' => [
                                            'current_page' => ['type' => 'integer'],
                                            'per_page'     => ['type' => 'integer'],
                                            'total'        => ['type' => 'integer'],
                                            'last_page'    => ['type' => 'integer'],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
                '401' => ['$ref' => '#/components/responses/Unauthorized'],
                '403' => ['$ref' => '#/components/responses/Forbidden'],
            ],
        ];
    }

    /**
     * @param array<string,mixed> $collection
     * @return array<string,mixed>
     */
    private function readOperation(array $collection, string $schemaName): array
    {
        return [
            'summary'     => 'Get a single ' . $collection['name'] . ' entry',
            'operationId' => 'get_' . $collection['slug'],
            'tags'        => [(string) $collection['name']],
            'parameters'  => [
                ['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer']],
                ['name' => 'expand', 'in' => 'query', 'schema' => ['type' => 'string'], 'description' => 'Comma-separated relation fields'],
                ['name' => 'fields', 'in' => 'query', 'schema' => ['type' => 'string'], 'description' => 'Comma-separated attributes'],
            ],
            'responses' => [
                '200' => [
                    'description' => 'Entry',
                    'content'     => [
                        'application/json' => [
                            'schema' => [
                                'type'       => 'object',
                                'properties' => [
                                    'success' => ['type' => 'boolean'],
                                    'data'    => ['$ref' => '#/components/schemas/' . $schemaName],
                                ],
                            ],
                        ],
                    ],
                ],
                '401' => ['$ref' => '#/components/responses/Unauthorized'],
                '403' => ['$ref' => '#/components/responses/Forbidden'],
                '404' => ['$ref' => '#/components/responses/NotFound'],
            ],
        ];
    }

    /**
     * @param array<string,mixed> $collection
     */
    private function writeOperation(array $collection, string $schemaName, string $mode): array
    {
        $method = match ($mode) {
            'create'  => 'post',
            'replace' => 'put',
            default   => 'patch',
        };

        $successStatus = $mode === 'create' ? '201' : '200';

        $operation = [
            'summary'     => ucfirst($mode) . ' ' . $collection['name'],
            'operationId' => $mode . '_' . $collection['slug'],
            'tags'        => [(string) $collection['name']],
            'requestBody' => [
                'required' => true,
                'content'  => [
                    'application/json' => [
                        'schema' => ['$ref' => '#/components/schemas/' . $schemaName . 'Input'],
                    ],
                ],
            ],
            'responses' => [
                $successStatus => [
                    'description' => 'Saved entry',
                    'content'     => [
                        'application/json' => [
                            'schema' => [
                                'type'       => 'object',
                                'properties' => [
                                    'success' => ['type' => 'boolean'],
                                    'data'    => ['$ref' => '#/components/schemas/' . $schemaName],
                                ],
                            ],
                        ],
                    ],
                ],
                '401' => ['$ref' => '#/components/responses/Unauthorized'],
                '403' => ['$ref' => '#/components/responses/Forbidden'],
                '404' => ['$ref' => '#/components/responses/NotFound'],
                '422' => ['$ref' => '#/components/responses/ValidationError'],
            ],
        ];

        if ($method !== 'post') {
            $operation['parameters'] = [
                ['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer']],
            ];
        }

        if ($method === 'patch') {
            $operation['description'] = 'Only submitted attributes are updated.';
        }

        return $operation;
    }

    /**
     * @param array<string,mixed> $collection
     * @return array<string,mixed>
     */
    private function deleteOperation(array $collection): array
    {
        return [
            'summary'     => 'Delete a ' . $collection['name'] . ' entry',
            'operationId' => 'delete_' . $collection['slug'],
            'tags'        => [(string) $collection['name']],
            'parameters'  => [
                ['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer']],
                ['name' => 'force', 'in' => 'query', 'schema' => ['type' => 'boolean'], 'description' => 'Permanently delete instead of soft delete'],
            ],
            'responses' => [
                '200' => [
                    'description' => 'Deleted',
                    'content'     => [
                        'application/json' => [
                            'schema' => [
                                'type'       => 'object',
                                'properties' => [
                                    'success' => ['type' => 'boolean'],
                                    'message' => ['type' => 'string'],
                                ],
                            ],
                        ],
                    ],
                ],
                '401' => ['$ref' => '#/components/responses/Unauthorized'],
                '403' => ['$ref' => '#/components/responses/Forbidden'],
                '404' => ['$ref' => '#/components/responses/NotFound'],
            ],
        ];
    }

    /**
     * @return array<string,mixed>
     */
    private function uploadOperation(): array
    {
        return [
            'summary'     => 'Upload a media file',
            'operationId' => 'upload_media',
            'tags'        => ['Media'],
            'requestBody' => [
                'required' => true,
                'content'  => [
                    'multipart/form-data' => [
                        'schema' => [
                            'type'       => 'object',
                            'required'   => ['file'],
                            'properties' => [
                                'file' => ['type' => 'string', 'format' => 'binary'],
                            ],
                        ],
                    ],
                ],
            ],
            'responses' => [
                '201' => [
                    'description' => 'Uploaded file',
                    'content'     => [
                        'application/json' => [
                            'schema' => [
                                'type'       => 'object',
                                'properties' => [
                                    'success' => ['type' => 'boolean'],
                                    'data'    => ['$ref' => '#/components/schemas/Upload'],
                                ],
                            ],
                        ],
                    ],
                ],
                '401' => ['$ref' => '#/components/responses/Unauthorized'],
                '403' => ['$ref' => '#/components/responses/Forbidden'],
                '422' => ['$ref' => '#/components/responses/ValidationError'],
            ],
        ];
    }

    /**
     * @param array<string,mixed> $collection
     * @return array<int,array<string,mixed>>
     */
    private function listParameters(array $collection): array
    {
        return [
            ['name' => 'page', 'in' => 'query', 'schema' => ['type' => 'integer', 'default' => 1]],
            ['name' => 'per_page', 'in' => 'query', 'schema' => ['type' => 'integer', 'default' => 10, 'maximum' => 200]],
            ['name' => 'q', 'in' => 'query', 'schema' => ['type' => 'string'], 'description' => 'Keyword search on searchable fields'],
            ['name' => 'sort', 'in' => 'query', 'schema' => ['type' => 'string', 'default' => $collection['sort_field'] ?? 'id']],
            ['name' => 'dir', 'in' => 'query', 'schema' => ['type' => 'string', 'enum' => ['asc', 'desc'], 'default' => $collection['sort_dir'] ?? 'desc']],
            ['name' => 'fields', 'in' => 'query', 'schema' => ['type' => 'string'], 'description' => 'Comma-separated attributes'],
            ['name' => 'expand', 'in' => 'query', 'schema' => ['type' => 'string'], 'description' => 'Comma-separated relation fields'],
            ['name' => 'include_deleted', 'in' => 'query', 'schema' => ['type' => 'boolean']],
            ['name' => 'filter', 'in' => 'query', 'style' => 'deepObject', 'explode' => true, 'schema' => ['type' => 'object', 'additionalProperties' => ['type' => 'string']], 'description' => 'filter[field]=value or filter[field][like]=value'],
        ];
    }

    /**
     * @param array<string,mixed> $collection
     * @return array<string,mixed>
     */
    private function schema(array $collection): array
    {
        $properties = [
            'id'         => ['type' => 'integer', 'readOnly' => true],
            'created_at' => ['type' => 'string', 'format' => 'date-time', 'readOnly' => true],
            'updated_at' => ['type' => 'string', 'format' => 'date-time', 'readOnly' => true],
            'deleted_at' => ['type' => 'string', 'format' => 'date-time', 'nullable' => true, 'readOnly' => true],
        ];

        $required = [];

        foreach ($collection['fields'] as $field) {
            $properties[$field['field']] = $this->property($field);
            if (!empty($field['required'])) {
                $required[] = $field['field'];
            }
        }

        return [
            'type'       => 'object',
            'properties' => $properties,
            'required'   => $required,
        ];
    }

    /**
     * @param array<string,mixed> $field
     * @return array<string,mixed>
     */
    private function property(array $field): array
    {
        $property = match ($field['db_type']) {
            'integer', 'bigint' => ['type' => 'integer'],
            'decimal'           => ['type' => 'number', 'format' => 'float'],
            'boolean'           => ['type' => 'boolean'],
            'date'              => ['type' => 'string', 'format' => 'date'],
            'datetime'          => ['type' => 'string', 'format' => 'date-time'],
            'time'              => ['type' => 'string', 'format' => 'time'],
            'json'              => ['type' => 'object'],
            'text', 'longtext'  => ['type' => 'string'],
            default             => ['type' => 'string'],
        };

        if ($field['db_type'] === 'string' && !empty($field['length'])) {
            $property['maxLength'] = (int) $field['length'];
        }

        if ($field['type'] === 'email') {
            $property['format'] = 'email';
        }

        if ($field['type'] === 'checkbox') {
            $property = ['type' => 'array', 'items' => ['type' => 'string']];
        }

        if ($field['options'] !== []) {
            if ($field['type'] === 'checkbox') {
                $property['items']['enum'] = array_keys($field['options']);
            } else {
                $property['enum'] = array_keys($field['options']);
            }
        }

        if (!empty($field['relation'])) {
            $property['x-relation'] = [
                'collection' => $field['relation']['collection'] ?? null,
                'table'      => $field['relation']['table'] ?? null,
                'display'    => $field['relation']['display'] ?? null,
            ];
        }

        if ($field['description']) {
            $property['description'] = $field['description'];
        }

        return $property;
    }

    private function schemaName(string $slug): string
    {
        return str_replace(' ', '', ucwords(str_replace(['-', '_'], ' ', $slug)));
    }

    /**
     * Write payload schema: same properties without read-only columns.
     *
     * @param array<string,mixed> $collection
     * @return array<string,mixed>
     */
    private function inputSchema(array $collection): array
    {
        $full       = $this->schema($collection);
        $properties = [];

        foreach ($full['properties'] as $name => $property) {
            if (!empty($property['readOnly'])) {
                continue;
            }
            $properties[$name] = $property;
        }

        return [
            'type'       => 'object',
            'properties' => $properties,
            'required'   => $full['required'],
        ];
    }
}
