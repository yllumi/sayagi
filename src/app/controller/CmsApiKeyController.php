<?php

declare(strict_types=1);

namespace Yllumi\Sayagi\app\controller;

use support\Log;
use support\Request;
use support\Response;
use Yllumi\Sayagi\attributes\RequirePrivilege;
use Yllumi\Sayagi\libraries\AuditLogger;
use Yllumi\Sayagi\libraries\Cms\ApiKeyManager;
use Yllumi\Sayagi\libraries\Cms\CmsValidationException;
use Yllumi\Sayagi\libraries\Cms\CollectionManager;

/**
 * Per-client API key generator for the headless CMS REST API.
 */
class CmsApiKeyController extends AdminController
{
    protected $data = [
        'page_title' => '',
        'module'     => 'cms',
        'submodule'  => 'apikey',
    ];

    #[RequirePrivilege('cms.apikey')]
    public function index(Request $request): Response
    {
        $this->data['page_title'] = 'API Key CMS';

        return render('cms/apikeys', $this->data);
    }

    #[RequirePrivilege('cms.apikey')]
    public function data(Request $request): Response
    {
        $manager = new ApiKeyManager();

        $collections = [];
        foreach ((new CollectionManager())->all() as $collection) {
            $collections[] = [
                'slug' => $collection['slug'],
                'name' => $collection['name'],
                'api'  => (bool) $collection['is_api_enabled'],
            ];
        }

        return json([
            'rows'        => $manager->all(),
            'collections' => $collections,
            'scopes'      => ApiKeyManager::ALLOWED_SCOPES,
        ]);
    }

    #[RequirePrivilege('cms.apikey')]
    public function store(Request $request): Response
    {
        $payload = $this->payload($request);

        try {
            $result = (new ApiKeyManager())->generate($payload);

            AuditLogger::record('cms.apikey.created', [
                'subject_type' => 'cms_api_key',
                'subject_id'   => $result['record']['id'] ?? null,
                'request'      => $request,
                'metadata'     => [
                    'name'        => $result['record']['name'] ?? null,
                    'key_prefix'  => $result['record']['key_prefix'] ?? null,
                    'collections' => $result['record']['collections'] ?? null,
                ],
            ]);

            return json([
                'success' => 1,
                'message' => 'API key berhasil dibuat. Salin sekarang, key tidak akan ditampilkan lagi.',
                'key'     => $result['key'],
                'record'  => $result['record'],
            ]);
        } catch (CmsValidationException $e) {
            return json(['success' => 0, 'message' => $e->getMessage(), 'errors' => $e->errors()]);
        } catch (\Throwable $e) {
            Log::error('[cms] api key create failed: ' . $e->getMessage());

            return json(['success' => 0, 'message' => 'Gagal membuat API key: ' . $e->getMessage()]);
        }
    }

    #[RequirePrivilege('cms.apikey')]
    public function update(Request $request): Response
    {
        $payload = $this->payload($request);
        $id      = (int) ($payload['id'] ?? 0);

        if ($id <= 0) {
            return json(['success' => 0, 'message' => 'ID tidak valid.']);
        }

        try {
            $record = (new ApiKeyManager())->update($id, $payload);

            AuditLogger::record('cms.apikey.updated', [
                'subject_type' => 'cms_api_key',
                'subject_id'   => $id,
                'request'      => $request,
                'metadata'     => ['name' => $record['name'] ?? null],
            ]);

            return json(['success' => 1, 'message' => 'API key diperbarui.', 'record' => $record]);
        } catch (CmsValidationException $e) {
            return json(['success' => 0, 'message' => $e->getMessage(), 'errors' => $e->errors()]);
        } catch (\Throwable $e) {
            Log::error('[cms] api key update failed: ' . $e->getMessage());

            return json(['success' => 0, 'message' => 'Gagal memperbarui API key: ' . $e->getMessage()]);
        }
    }

    #[RequirePrivilege('cms.apikey')]
    public function regenerate(Request $request): Response
    {
        $payload = $this->payload($request);
        $id      = (int) ($payload['id'] ?? 0);

        if ($id <= 0) {
            return json(['success' => 0, 'message' => 'ID tidak valid.']);
        }

        try {
            $result = (new ApiKeyManager())->regenerate($id);

            AuditLogger::record('cms.apikey.regenerated', [
                'subject_type' => 'cms_api_key',
                'subject_id'   => $id,
                'request'      => $request,
                'metadata'     => ['key_prefix' => $result['record']['key_prefix'] ?? null],
            ]);

            return json([
                'success' => 1,
                'message' => 'API key baru dibuat. Salin sekarang, key tidak akan ditampilkan lagi.',
                'key'     => $result['key'],
                'record'  => $result['record'],
            ]);
        } catch (CmsValidationException $e) {
            return json(['success' => 0, 'message' => $e->getMessage()]);
        } catch (\Throwable $e) {
            Log::error('[cms] api key regenerate failed: ' . $e->getMessage());

            return json(['success' => 0, 'message' => 'Gagal membuat ulang API key: ' . $e->getMessage()]);
        }
    }

    #[RequirePrivilege('cms.apikey')]
    public function delete(Request $request): Response
    {
        $payload = $this->payload($request);
        $id      = (int) ($payload['id'] ?? 0);

        if ($id <= 0) {
            return json(['success' => 0, 'message' => 'ID tidak valid.']);
        }

        try {
            (new ApiKeyManager())->delete($id);

            AuditLogger::record('cms.apikey.deleted', [
                'subject_type' => 'cms_api_key',
                'subject_id'   => $id,
                'request'      => $request,
            ]);

            return json(['success' => 1, 'message' => 'API key dihapus.']);
        } catch (\Throwable $e) {
            Log::error('[cms] api key delete failed: ' . $e->getMessage());

            return json(['success' => 0, 'message' => 'Gagal menghapus API key.']);
        }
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
}
