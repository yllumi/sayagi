<?php

declare(strict_types=1);

namespace Yllumi\Sayagi\app\controller;

use support\Db;
use support\Log;
use support\Request;
use support\Response;
use Yllumi\Sayagi\libraries\AuditLogger;
use Yllumi\Sayagi\libraries\Cms\CmsValidationException;
use Yllumi\Sayagi\libraries\Cms\CollectionManager;
use Yllumi\Sayagi\libraries\Cms\EntryRepository;
use Yllumi\Sayagi\libraries\Cms\MediaStorage;
use Yllumi\Sayagi\libraries\FormBuilder\FormBuilder;

/**
 * Entry CRUD for every CMS collection (database-managed or legacy YAML).
 */
class EntryController extends AdminController
{
    protected $data = [
        'page_title' => '',
        'module'     => 'cms',
        'submodule'  => 'cms',
    ];

    public function index(Request $request, string $slug): Response
    {
        $collection = $this->collection($slug);
        if ($collection === null || !cmsCan($slug, 'read')) {
            return response(cell('errors/404', [], 'yllumi/sayagi'), 404);
        }

        $this->data['page_title'] = $collection['name'];
        $this->data['submodule']  = 'entry-' . $slug;
        $this->data['collection'] = $collection;
        $this->data['slug']       = $slug;

        return render('entry/index', $this->data);
    }

    public function data(Request $request, string $slug): Response
    {
        $collection = $this->collection($slug);
        if ($collection === null || !cmsCan($slug, 'read')) {
            return $this->forbidden();
        }

        $result = (new EntryRepository())->paginate($collection, [
            'page'     => (int) $request->input('page', 1),
            'per_page' => (int) $request->input('per_page', 10),
            'search'   => (string) $request->input('search', ''),
            'sort'     => (string) $request->input('sort', ''),
            'dir'      => (string) $request->input('dir', ''),
        ]);

        return json([
            'rows'       => $result['rows'],
            'total'      => $result['total'],
            'filtered'   => $result['filtered'],
            'page'       => $result['page'],
            'per_page'   => $result['per_page'],
            'pages'      => $result['pages'],
            'privileges' => [
                'write'  => cmsCan($slug, 'write'),
                'delete' => cmsCan($slug, 'delete'),
            ],
        ]);
    }

    public function create(Request $request, string $slug): Response
    {
        $collection = $this->collection($slug);
        if ($collection === null || !cmsCan($slug, 'write')) {
            return response(cell('errors/404', [], 'yllumi/sayagi'), 404);
        }

        $this->data['page_title'] = 'Tambah ' . $collection['name'];
        $this->data['submodule']  = 'entry-' . $slug;
        $this->data += $this->formData($collection, $slug, null);

        return render('entry/form', $this->data);
    }

    public function edit(Request $request, string $slug): Response
    {
        $collection = $this->collection($slug);
        if ($collection === null || !cmsCan($slug, 'read')) {
            return response(cell('errors/404', [], 'yllumi/sayagi'), 404);
        }

        $id  = (int) $request->input('id', 0);
        $row = (new EntryRepository())->find($collection, $id);

        if ($row === null) {
            return redirect(site_url('/panel/entry/' . $slug));
        }

        $this->data['page_title'] = 'Edit ' . $collection['name'];
        $this->data['submodule']  = 'entry-' . $slug;
        $this->data += $this->formData($collection, $slug, $row);

        return render('entry/form', $this->data);
    }

    public function store(Request $request, string $slug): Response
    {
        $collection = $this->collection($slug);
        if ($collection === null || !cmsCan($slug, 'write')) {
            return $this->forbidden();
        }

        return $this->persist(function () use ($request, $collection, $slug): Response {
            $created = (new EntryRepository())->create($collection, $this->payload($request));

            AuditLogger::record('cms.entry.created', [
                'subject_type' => 'cms_entry',
                'subject_id'   => $created['id'] ?? null,
                'request'      => $request,
                'metadata'     => ['collection' => $slug],
            ]);

            return json([
                'success'  => 1,
                'message'  => $collection['name'] . ' berhasil ditambahkan.',
                'redirect' => site_url('/panel/entry/' . $slug),
            ]);
        });
    }

    public function update(Request $request, string $slug): Response
    {
        $collection = $this->collection($slug);
        if ($collection === null || !cmsCan($slug, 'write')) {
            return $this->forbidden();
        }

        return $this->persist(function () use ($request, $collection, $slug): Response {
            $payload = $this->payload($request);
            $id      = (int) ($payload['id'] ?? $request->input('id', 0));
            unset($payload['id']);

            (new EntryRepository())->update($collection, $id, $payload);

            AuditLogger::record('cms.entry.updated', [
                'subject_type' => 'cms_entry',
                'subject_id'   => $id,
                'request'      => $request,
                'metadata'     => ['collection' => $slug],
            ]);

            return json([
                'success'  => 1,
                'message'  => $collection['name'] . ' berhasil diperbarui.',
                'redirect' => site_url('/panel/entry/' . $slug),
            ]);
        });
    }

    public function delete(Request $request, string $slug): Response
    {
        $collection = $this->collection($slug);
        if ($collection === null || !cmsCan($slug, 'delete')) {
            return $this->forbidden();
        }

        return $this->persist(function () use ($request, $collection): Response {
            $payload = $this->payload($request);
            $id      = (int) ($payload['id'] ?? $request->input('id', 0));

            if (!(new EntryRepository())->delete($collection, $id)) {
                return json(['success' => 0, 'message' => 'Data tidak ditemukan.']);
            }

            AuditLogger::record('cms.entry.deleted', [
                'subject_type' => 'cms_entry',
                'subject_id'   => $id,
                'request'      => $request,
                'metadata'     => ['collection' => $collection['slug'] ?? null],
            ]);

            return json(['success' => 1, 'message' => $collection['name'] . ' berhasil dihapus.']);
        });
    }

    public function upload(Request $request, string $slug): Response
    {
        $collection = $this->collection($slug);
        if ($collection === null || !cmsCan($slug, 'write')) {
            return $this->forbidden();
        }

        return $this->persist(function () use ($request): Response {
            $file = $request->file('file');
            if (is_array($file)) {
                $file = reset($file);
            }

            if (!$file) {
                return json(['success' => 0, 'message' => 'Berkas tidak ditemukan.']);
            }

            $maxBytes = (int) config('plugin.yllumi.sayagi.app.cms.upload_max_bytes', 10 * 1024 * 1024);
            $data     = (new MediaStorage($maxBytes))->store($file);

            AuditLogger::record('cms.entry.media_uploaded', [
                'subject_type' => 'cms_media',
                'subject_id'   => $slug,
                'request'      => $request,
                'metadata'     => [
                    'collection' => $slug,
                    'path'       => $data['path'] ?? null,
                    'mime'       => $data['mime'] ?? null,
                    'size'       => $data['size'] ?? null,
                ],
            ]);

            return json(['success' => 1, 'data' => $data]);
        });
    }

    private function collection(string $slug): ?array
    {
        return (new CollectionManager())->find($slug);
    }

    private function forbidden(): Response
    {
        return json(['success' => 0, 'message' => 'Anda tidak memiliki akses ke collection ini.'])->withStatus(403);
    }

    private function persist(callable $callback): Response
    {
        try {
            return $callback();
        } catch (CmsValidationException $e) {
            return json(['success' => 0, 'message' => $e->getMessage(), 'errors' => $e->errors()]);
        } catch (\Throwable $e) {
            Log::error('[cms] entry error: ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());

            return json(['success' => 0, 'message' => 'Gagal memproses data: ' . $e->getMessage()]);
        }
    }

    /**
     * @param array<string,mixed>|null $row
     * @return array<string,mixed>
     */
    private function formData(array $collection, string $slug, ?array $row): array
    {
        $fieldSchema = [];

        foreach ($collection['fields'] as $field) {
            $item = [
                'name'  => $field['field'],
                'type'  => $field['type'] === 'relation' ? 'select' : $field['type'],
                'label' => $field['label'],
            ];

            if (!empty($field['required'])) {
                $item['rules'] = 'required';
            }
            if ($field['options'] !== [] && $field['type'] !== 'relation') {
                $item['options'] = $field['options'];
            }
            if ($field['type'] === 'relation' && !empty($field['relation'])) {
                $item['options'] = $this->relationOptions($field['relation']);
            }
            if ($field['placeholder']) {
                $item['placeholder'] = $field['placeholder'];
            }
            if ($field['description']) {
                $item['description'] = $field['description'];
            }
            if ($field['showif']) {
                $item['showif'] = $field['showif'];
            }
            if ($field['type'] === 'image') {
                $item['uploadUrl'] = site_url('/panel/entry/' . $slug . '/upload');
            }

            $fieldSchema[] = $item;
        }

        $form = (new FormBuilder())->schemaArray($fieldSchema);

        return [
            'fieldsHtml' => $form->render($row ?? []),
            'alpineJson' => $form->toAlpineJson(),
            'submitUrl'  => $row !== null
                ? site_url('/panel/entry/' . $slug . '/update')
                : site_url('/panel/entry/' . $slug . '/store'),
            'backUrl'    => site_url('/panel/entry/' . $slug),
            'rowId'      => (int) ($row['id'] ?? 0),
            'collection' => $collection,
            'slug'       => $slug,
        ];
    }

    /**
     * @param array<string,mixed> $relation
     * @return array<string,string>
     */
    private function relationOptions(array $relation): array
    {
        $table   = (string) ($relation['table'] ?? '');
        $value   = (string) ($relation['value'] ?? 'id');
        $display = (string) ($relation['display'] ?? 'id');

        if ($table === '') {
            return [];
        }

        try {
            $rows = Db::table($table)
                ->orderBy($display)
                ->limit(1000)
                ->get([$value, $display]);
        } catch (\Throwable $e) {
            return [];
        }

        $options = [];
        foreach ($rows as $row) {
            $row     = (array) $row;
            $options[(string) ($row[$value] ?? '')] = (string) ($row[$display] ?? '');
        }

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
}
