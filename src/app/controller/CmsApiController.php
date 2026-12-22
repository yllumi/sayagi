<?php

declare(strict_types=1);

namespace Yllumi\Sayagi\app\controller;

use support\Log;
use support\Request;
use support\Response;
use Yllumi\Sayagi\libraries\AuditLogger;
use Yllumi\Sayagi\libraries\Cms\ApiKeyManager;
use Yllumi\Sayagi\libraries\Cms\CmsApiException;
use Yllumi\Sayagi\libraries\Cms\CmsValidationException;
use Yllumi\Sayagi\libraries\Cms\CollectionManager;
use Yllumi\Sayagi\libraries\Cms\EntryRepository;
use Yllumi\Sayagi\libraries\Cms\MediaStorage;
use Yllumi\Sayagi\libraries\Cms\OpenApiGenerator;

/**
 * Auto-generated REST API for every API-enabled CMS collection.
 *
 * Authentication is enforced by CmsApiMiddleware, which stores the resolved
 * client on $request->cmsClient.
 */
class CmsApiController
{
    public function index(Request $request, string $slug): Response
    {
        return $this->respond(function () use ($request, $slug): Response {
            $collection = $this->collection($slug);
            $this->authorize($request, $collection, 'read');

            $options = $this->queryOptions($request);
            $options['api'] = true;

            $result = (new EntryRepository())->paginate($collection, $options);

            return json([
                'success' => true,
                'data'    => $result['rows'],
                'meta'    => [
                    'current_page' => $result['page'],
                    'per_page'     => $result['per_page'],
                    'total'        => $result['filtered'],
                    'last_page'    => $result['pages'],
                ],
            ]);
        });
    }

    public function show(Request $request, string $slug, string $id): Response
    {
        return $this->respond(function () use ($request, $slug, $id): Response {
            $collection = $this->collection($slug);
            $this->authorize($request, $collection, 'read');

            $options = $this->queryOptions($request);
            $row     = (new EntryRepository())->findForApi($collection, (int) $id, $options);

            if ($row === null) {
                throw new CmsApiException('Data tidak ditemukan.', 404, 'not_found');
            }

            return json(['success' => true, 'data' => $row]);
        });
    }

    public function store(Request $request, string $slug): Response
    {
        return $this->respond(function () use ($request, $slug): Response {
            $collection = $this->collection($slug);
            $this->authorize($request, $collection, 'write');

            $payload = $this->payload($request);
            $repo    = new EntryRepository();
            $created = $repo->create($collection, $payload);
            $row     = $repo->findForApi($collection, (int) ($created['id'] ?? 0), $this->queryOptions($request)) ?? $created;

            $this->audit($request, 'cms.api.entry.created', 'cms_entry', $created['id'] ?? null, [
                'collection' => $slug,
            ]);

            return json(['success' => true, 'data' => $row])->withStatus(201);
        });
    }

    public function update(Request $request, string $slug, string $id): Response
    {
        return $this->respond(function () use ($request, $slug, $id): Response {
            $collection = $this->collection($slug);
            $this->authorize($request, $collection, 'write');

            $payload = $this->payload($request);
            $partial = strtoupper($request->method()) === 'PATCH';
            $repo    = new EntryRepository();
            $updated = $repo->update($collection, (int) $id, $payload, $partial);
            $row     = $repo->findForApi($collection, (int) $id, $this->queryOptions($request)) ?? $updated;

            $this->audit($request, 'cms.api.entry.updated', 'cms_entry', $id, [
                'collection' => $slug,
                'partial'    => $partial,
            ]);

            return json(['success' => true, 'data' => $row]);
        });
    }

    public function destroy(Request $request, string $slug, string $id): Response
    {
        return $this->respond(function () use ($request, $slug, $id): Response {
            $collection = $this->collection($slug);
            $this->authorize($request, $collection, 'delete');

            $force = filter_var($request->get('force', false), FILTER_VALIDATE_BOOLEAN);
            $done  = (new EntryRepository())->delete($collection, (int) $id, $force);

            if (!$done) {
                throw new CmsApiException('Data tidak ditemukan.', 404, 'not_found');
            }

            $this->audit($request, 'cms.api.entry.deleted', 'cms_entry', $id, [
                'collection' => $slug,
                'force'      => $force,
            ]);

            return json([
                'success' => true,
                'message' => $force ? 'Data dihapus permanen.' : 'Data dihapus.',
            ]);
        });
    }

    public function upload(Request $request): Response
    {
        return $this->respond(function () use ($request): Response {
            $client = $request->cmsClient ?? null;
            if (!is_array($client)) {
                throw new CmsApiException('API key wajib dikirim.', 401, 'unauthenticated');
            }
            if (!in_array('write', (array) ($client['scope'] ?? []), true)) {
                throw new CmsApiException('Scope write diperlukan untuk upload.', 403, 'forbidden');
            }

            $file = $request->file('file');
            if (is_array($file)) {
                $file = reset($file);
            }

            if (!$file) {
                throw new CmsApiException('Berkas tidak valid atau gagal diunggah.', 422, 'validation_error');
            }

            $maxBytes = (int) config('plugin.yllumi.sayagi.app.cms.upload_max_bytes', 10 * 1024 * 1024);
            $data     = (new MediaStorage($maxBytes))->store($file);

            $this->audit($request, 'cms.api.media_uploaded', 'cms_media', null, [
                'path' => $data['path'] ?? null,
                'mime' => $data['mime'] ?? null,
            ]);

            return json(['success' => true, 'data' => $data])->withStatus(201);
        });
    }

    public function openapi(Request $request): Response
    {
        $scheme = (string) $request->header('x-forwarded-proto', 'http');
        $scheme = trim(explode(',', $scheme)[0]) ?: 'http';
        $host   = (string) $request->header('host', 'localhost');
        $base   = rtrim((string) env('APP_BASE_PATH', ''), '/');

        $prefix = (string) config('plugin.yllumi.sayagi.app.cms.api_prefix', '/api/v1');
        $spec   = (new OpenApiGenerator(new CollectionManager()))->generate($scheme . '://' . $host . $base, $prefix);

        return json($spec);
    }

    public function preflight(Request $request): Response
    {
        return response('', 204, $this->corsHeaders());
    }

    /**
     * @return array<string,mixed>
     */
    private function collection(string $slug): array
    {
        $collection = (new CollectionManager())->findDbCollection($slug);

        if ($collection === null || empty($collection['is_api_enabled'])) {
            throw new CmsApiException("Collection '{$slug}' tidak tersedia di API.", 404, 'not_found');
        }

        return $collection;
    }

    /**
     * @param array<string,mixed> $collection
     */
    private function authorize(Request $request, array $collection, string $action): void
    {
        $client = $request->cmsClient ?? null;
        if (!is_array($client)) {
            throw new CmsApiException('API key wajib dikirim.', 401, 'unauthenticated');
        }

        if (!(new ApiKeyManager())->allows($client, (string) $collection['slug'], $action)) {
            throw new CmsApiException('API key tidak memiliki akses ke collection ini.', 403, 'forbidden');
        }
    }

    /**
     * @return array<string,mixed>
     */
    private function queryOptions(Request $request): array
    {
        $get = $request->get();
        $get = is_array($get) ? $get : [];

        $options = [
            'page'            => (int) ($get['page'] ?? 1),
            'per_page'        => (int) ($get['per_page'] ?? 10),
            'q'               => (string) ($get['q'] ?? ($get['search'] ?? '')),
            'sort'            => (string) ($get['sort'] ?? ''),
            'dir'             => (string) ($get['dir'] ?? ''),
            'fields'          => $get['fields'] ?? [],
            'expand'          => $get['expand'] ?? [],
            'include_deleted' => filter_var($get['include_deleted'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'filter'          => is_array($get['filter'] ?? null) ? $get['filter'] : [],
        ];

        return $options;
    }

    /**
     * @return array<string,mixed>
     */
    private function payload(Request $request): array
    {
        $raw = json_decode($request->rawBody(), true);
        if (is_array($raw)) {
            return $raw;
        }

        $post = $request->post();

        return is_array($post) ? $post : [];
    }

    /**
     * @param array<string,mixed> $metadata
     */
    private function audit(Request $request, string $action, string $subjectType, mixed $subjectId, array $metadata = []): void
    {
        $client = $request->cmsClient ?? null;
        if (is_array($client)) {
            $metadata['api_key'] = $client['key_prefix'] ?? null;
        }

        AuditLogger::record($action, [
            'actor_id'     => null,
            'actor_type'   => 'api_client',
            'subject_type' => $subjectType,
            'subject_id'   => $subjectId,
            'request'      => $request,
            'metadata'     => $metadata,
        ]);
    }

    private function respond(callable $callback): Response
    {
        try {
            return $callback();
        } catch (CmsApiException $e) {
            return $this->error($e->getMessage(), $e->status(), $e->errorCode(), $e->errors());
        } catch (CmsValidationException $e) {
            return $this->error($e->getMessage(), 422, 'validation_error', $e->errors());
        } catch (\Throwable $e) {
            Log::error('[cms] api error: ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());

            return $this->error('Terjadi kesalahan pada server.', 500, 'server_error');
        }
    }

    /**
     * @param array<string,string> $errors
     */
    private function error(string $message, int $status, string $code, array $errors = []): Response
    {
        $payload = [
            'success' => false,
            'error'   => $code,
            'message' => $message,
        ];

        if ($errors !== []) {
            $payload['errors'] = $errors;
        }

        return json($payload)->withStatus($status);
    }

    /**
     * @return array<string,string>
     */
    private function corsHeaders(): array
    {
        $origin = (string) config('plugin.yllumi.sayagi.app.cms.cors_origin', '*');

        return [
            'Access-Control-Allow-Origin'  => $origin,
            'Access-Control-Allow-Methods' => 'GET, POST, PUT, PATCH, DELETE, OPTIONS',
            'Access-Control-Allow-Headers' => 'Content-Type, Authorization, X-API-Key',
            'Access-Control-Max-Age'       => '86400',
        ];
    }
}
