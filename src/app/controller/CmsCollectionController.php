<?php

declare(strict_types=1);

namespace Yllumi\Sayagi\app\controller;

use support\Log;
use support\Request;
use support\Response;
use Yllumi\Sayagi\attributes\RequirePrivilege;
use Yllumi\Sayagi\libraries\AuditLogger;
use Yllumi\Sayagi\libraries\Cms\CmsValidationException;
use Yllumi\Sayagi\libraries\Cms\CollectionManager;

/**
 * Schema builder: create and maintain CMS collections from the panel.
 */
class CmsCollectionController extends AdminController
{
    protected $data = [
        'page_title' => '',
        'module'     => 'cms',
        'submodule'  => 'cms',
    ];

    #[RequirePrivilege('cms.schema')]
    public function index(Request $request): Response
    {
        $this->data['page_title'] = 'Headless CMS';

        return render('cms/index', $this->data);
    }

    #[RequirePrivilege('cms.schema')]
    public function data(Request $request): Response
    {
        $manager = new CollectionManager();
        $rows    = [];

        foreach ($manager->all() as $collection) {
            $rows[] = [
                'slug'         => $collection['slug'],
                'name'         => $collection['name'],
                'table'        => $collection['table'],
                'icon'         => $collection['icon'],
                'source'       => $collection['source'],
                'is_api'       => (bool) $collection['is_api_enabled'],
                'in_menu'      => (bool) $collection['show_in_menu'],
                'fields_count' => count($collection['fields']),
                'entries'      => $manager->entriesCount($collection),
                'description'  => $collection['description'],
                'can_read'     => cmsCan($collection['slug'], 'read'),
                'can_write'    => cmsCan($collection['slug'], 'write'),
                'can_delete'   => cmsCan($collection['slug'], 'delete'),
            ];
        }

        return json(['rows' => $rows]);
    }

    #[RequirePrivilege('cms.schema')]
    public function create(Request $request): Response
    {
        $this->data['page_title'] = 'Tambah Collection';
        $this->data += $this->builderData(null);

        return render('cms/builder', $this->data);
    }

    #[RequirePrivilege('cms.schema')]
    public function edit(Request $request): Response
    {
        $slug       = trim((string) $request->input('slug', ''));
        $collection = (new CollectionManager())->find($slug);

        if ($collection === null) {
            return redirect(site_url('/panel/cms'));
        }

        $this->data['page_title'] = 'Edit Schema: ' . $collection['name'];
        $this->data += $this->builderData($collection);

        return render('cms/builder', $this->data);
    }

    #[RequirePrivilege('cms.schema')]
    public function store(Request $request): Response
    {
        return $this->saveSchema($request);
    }

    #[RequirePrivilege('cms.schema')]
    public function update(Request $request): Response
    {
        return $this->saveSchema($request);
    }

    #[RequirePrivilege('cms.schema')]
    public function delete(Request $request): Response
    {
        $payload = $this->payload($request);
        $slug    = trim((string) ($payload['slug'] ?? ''));
        $confirm = trim((string) ($payload['confirm'] ?? ''));

        if ($slug === '' || $confirm !== $slug) {
            return json(['success' => 0, 'message' => 'Ketik slug collection untuk mengonfirmasi penghapusan.']);
        }

        try {
            (new CollectionManager())->delete($slug);

            AuditLogger::record('cms.collection.deleted', [
                'subject_type' => 'cms_collection',
                'subject_id'   => $slug,
                'request'      => $request,
            ]);

            return json([
                'success'  => 1,
                'message'  => "Collection '{$slug}' dihapus.",
                'redirect' => site_url('/panel/cms'),
            ]);
        } catch (CmsValidationException $e) {
            return json(['success' => 0, 'message' => $e->getMessage(), 'errors' => $e->errors()]);
        } catch (\Throwable $e) {
            Log::error('[cms] delete failed: ' . $e->getMessage());

            return json(['success' => 0, 'message' => 'Gagal menghapus collection: ' . $e->getMessage()]);
        }
    }

    #[RequirePrivilege('cms.schema')]
    public function sync(Request $request): Response
    {
        $payload = $this->payload($request);
        $slug    = trim((string) ($payload['slug'] ?? ''));

        try {
            $report = (new CollectionManager())->sync($slug);

            AuditLogger::record('cms.collection.synced', [
                'subject_type' => 'cms_collection',
                'subject_id'   => $slug,
                'request'      => $request,
                'metadata'     => ['ddl' => $report],
            ]);

            return json([
                'success' => 1,
                'message' => 'Tabel berhasil disinkronkan.',
                'ddl'     => $report,
            ]);
        } catch (CmsValidationException $e) {
            return json(['success' => 0, 'message' => $e->getMessage(), 'errors' => $e->errors()]);
        } catch (\Throwable $e) {
            Log::error('[cms] sync failed: ' . $e->getMessage());

            return json(['success' => 0, 'message' => 'Gagal sinkronisasi tabel: ' . $e->getMessage()]);
        }
    }

    #[RequirePrivilege('cms.schema')]
    public function export(Request $request): Response    {
        $slug = trim((string) $request->input('slug', ''));

        try {
            $yaml = (new CollectionManager())->exportYaml($slug);
        } catch (CmsValidationException $e) {
            return json(['success' => 0, 'message' => $e->getMessage()]);
        }

        return response($yaml, 200, [
            'Content-Type'        => 'application/x-yaml; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="' . $slug . '.yml"',
        ]);
    }

    #[RequirePrivilege('cms.schema')]
    public function apidoc(Request $request): Response
    {
        $this->data['page_title'] = 'Dokumentasi API CMS';
        $this->data['specUrl']    = site_url('/api/v1/openapi.json');

        return render('cms/apidoc', $this->data);
    }

    #[RequirePrivilege('cms.schema')]
    public function import(Request $request): Response
    {
        $payload     = $this->payload($request);
        $yaml        = (string) ($payload['yaml'] ?? '');
        $overwrite   = !empty($payload['overwrite']);
        $confirmDrop = !empty($payload['confirm_drop']);

        if (trim($yaml) === '') {
            return json(['success' => 0, 'message' => 'Isi YAML wajib diisi.']);
        }

        try {
            $result = (new CollectionManager())->importYaml($yaml, $overwrite, $confirmDrop);
            $slug   = $result['collection']['slug'] ?? '';

            AuditLogger::record('cms.collection.imported', [
                'subject_type' => 'cms_collection',
                'subject_id'   => $slug,
                'request'      => $request,
                'metadata'     => ['overwrite' => $overwrite, 'confirm_drop' => $confirmDrop],
            ]);

            return json([
                'success'  => 1,
                'message'  => 'Schema berhasil diimpor.',
                'slug'     => $slug,
                'ddl'      => $result['ddl'],
                'redirect' => site_url('/panel/cms/edit?slug=' . urlencode($slug)),
            ]);
        } catch (CmsValidationException $e) {
            return json(['success' => 0, 'message' => $e->getMessage(), 'errors' => $e->errors()]);
        } catch (\Throwable $e) {
            Log::error('[cms] import failed: ' . $e->getMessage());

            return json(['success' => 0, 'message' => 'Gagal mengimpor YAML: ' . $e->getMessage()]);
        }
    }

    private function saveSchema(Request $request): Response
    {
        $payload     = $this->payload($request);
        $confirmDrop = !empty($payload['confirm_drop']);
        $original    = trim((string) ($payload['original_slug'] ?? ''));

        $manager = new CollectionManager();

        if ($original !== '') {
            $payload['original_slug'] = $original;
        }

        try {
            $result     = $manager->save($payload, $confirmDrop);
            $collection = $result['collection'];
            $slug       = $collection['slug'];

            $message = 'Schema collection disimpan.';
            $ddl     = $result['ddl'];

            if (!empty($ddl['dropped'])) {
                $message .= ' Kolom dihapus: ' . implode(', ', $ddl['dropped']) . '.';
            }
            if (!empty($ddl['added'])) {
                $message .= ' Kolom ditambah: ' . implode(', ', $ddl['added']) . '.';
            }
            if (!empty($ddl['skipped'])) {
                $message .= ' Tabel legacy tidak diubah otomatis.';
            }

            AuditLogger::record($original !== '' ? 'cms.collection.updated' : 'cms.collection.created', [
                'subject_type' => 'cms_collection',
                'subject_id'   => $slug,
                'request'      => $request,
                'metadata'     => [
                    'name'   => $collection['name'] ?? null,
                    'fields' => count($collection['fields'] ?? []),
                ],
            ]);

            return json([
                'success'  => 1,
                'message'  => $message,
                'ddl'      => $ddl,
                'redirect' => site_url('/panel/cms/edit?slug=' . urlencode($slug)),
            ]);
        } catch (CmsValidationException $e) {
            return json(['success' => 0, 'message' => $e->getMessage(), 'errors' => $e->errors()]);
        } catch (\Throwable $e) {
            Log::error('[cms] save failed: ' . $e->getMessage());

            return json(['success' => 0, 'message' => 'Gagal menyimpan schema: ' . $e->getMessage()]);
        }
    }

    /**
     * @param array<string,mixed>|null $collection
     * @return array<string,mixed>
     */
    private function builderData(?array $collection): array
    {
        $manager = new CollectionManager();
        $all     = $manager->all();

        $relationOptions = [];
        foreach ($all as $item) {
            $relationOptions[] = [
                'slug'   => $item['slug'],
                'name'   => $item['name'],
                'table'  => $item['table'],
                'fields' => array_map(
                    static fn (array $field) => ['field' => $field['field'], 'label' => $field['label'], 'type' => $field['type']],
                    $item['fields']
                ),
            ];
        }

        return [
            'collection'      => $collection,
            'relationOptions' => $relationOptions,
            'formTypes'       => CollectionManager::FORM_TYPES,
            'dbTypes'         => CollectionManager::DB_TYPES,
            'tablePrefix'     => $manager->prefix(),
        ];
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
