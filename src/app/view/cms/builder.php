<?php
$isEdit = $collection !== null;

$toPairs = static function (array $options): array {
    $pairs = [];
    foreach ($options as $key => $label) {
        $pairs[] = ['key' => (string) $key, 'value' => (string) $label];
    }
    return $pairs;
};

$showifToUi = static function ($showif): array {
    if (is_array($showif)) {
        if (isset($showif['field'])) {
            $operator = (string) ($showif['operator'] ?? '==');
            $value    = $showif['value'] ?? '';
            if (is_array($value)) {
                $value = implode(',', $value);
            }
            return ['field' => (string) $showif['field'], 'operator' => $operator, 'value' => (string) $value];
        }
        $name = (string) array_key_first($showif);
        $vals = array_values((array) $showif[$name]);
        return ['field' => $name, 'operator' => 'in', 'value' => implode(',', array_map('strval', $vals))];
    }
    if (is_string($showif) && preg_match('/^(\w+)\s*(==|!=|>=|<=|>|<)\s*(.+)$/', trim($showif), $m)) {
        return ['field' => $m[1], 'operator' => $m[2], 'value' => trim($m[3])];
    }
    return ['field' => '', 'operator' => '==', 'value' => ''];
};

$initial = [
    'name'           => $collection['name'] ?? '',
    'slug'           => $collection['slug'] ?? '',
    'description'    => $collection['description'] ?? '',
    'icon'           => $collection['icon'] ?? 'bi bi-collection',
    'is_api_enabled' => (bool) ($collection['is_api_enabled'] ?? true),
    'soft_delete'    => (bool) ($collection['soft_delete'] ?? true),
    'timestamps'     => (bool) ($collection['timestamps'] ?? true),
    'show_in_menu'   => (bool) ($collection['show_in_menu'] ?? true),
    'sort_field'     => $collection['sort_field'] ?? 'id',
    'sort_dir'       => $collection['sort_dir'] ?? 'desc',
    'fields'         => [],
];

foreach ($collection['fields'] ?? [] as $field) {
    $initial['fields'][] = [
        'field'         => $field['field'],
        'label'         => $field['label'],
        'type'          => $field['type'],
        'db_type'       => $field['db_type'],
        'length'        => $field['length'],
        'scale'         => $field['scale'],
        'required'      => (bool) $field['required'],
        'unique'        => (bool) $field['unique'],
        'index'         => (bool) $field['index'],
        'default'       => $field['default'] ?? '',
        'options'       => $toPairs($field['options']),
        'relation'      => [
            'collection' => $field['relation']['collection'] ?? '',
            'display'    => $field['relation']['display'] ?? '',
            'value'      => $field['relation']['value'] ?? 'id',
        ],
        'showif'        => $showifToUi($field['showif']),
        'placeholder'   => $field['placeholder'] ?? '',
        'description'   => $field['description'] ?? '',
        'searchable'    => (bool) $field['searchable'],
        'table_display' => (bool) $field['table_display'],
    ];
}

$submitUrl   = $isEdit ? site_url('/panel/cms/update') : site_url('/panel/cms/store');
$backUrl     = site_url('/panel/cms');
$initialJson = json_encode($initial, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
?>
<style>
    .cms-field-head { cursor: pointer; user-select: none; }
    .cms-drag-handle { cursor: grab; }
    .cms-drag-handle:active { cursor: grabbing; }
    .cms-field-item.is-dragging { opacity: .45; }
    .cms-field-item.is-drop-target { border-color: var(--bs-primary) !important; box-shadow: 0 0 0 1px var(--bs-primary) inset; }
</style>

<div class="content" x-data="schemaBuilder()">

    <div class="page-heading mb-3">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <nav aria-label="breadcrumb">
                    <ol class="breadcrumb mb-1">
                        <li class="breadcrumb-item"><a href="<?= $backUrl ?>">Headless CMS</a></li>
                        <li class="breadcrumb-item active"><?= htmlspecialchars($page_title) ?></li>
                    </ol>
                </nav>
                <h3 class="mb-0"><?= htmlspecialchars($page_title) ?></h3>
            </div>
            <div class="d-flex align-items-center gap-2">
                <span class="text-warning small" x-show="isDirty()" x-cloak>
                    <i class="bi bi-exclamation-circle me-1"></i>Belum disimpan
                </span>
                <button class="btn btn-primary btn-sm" @click="submit()" :disabled="saving || !isDirty()">
                    <span x-show="saving" class="spinner-border spinner-border-sm me-1"></span>
                    <i x-show="!saving" class="bi bi-floppy me-1"></i>
                    <span x-text="saving ? 'Menyimpan…' : 'Simpan Schema'"></span>
                </button>
                <?php if ($isEdit && cmsCan($collection['slug'], 'read')) : ?>
                    <a href="<?= site_url('/panel/entry/' . $collection['slug']) ?>" class="btn btn-outline-primary btn-sm">
                        <i class="bi bi-table me-1"></i>Lihat Data
                    </a>
                <?php endif; ?>
                <?php if ($isEdit) : ?>
                    <a href="<?= site_url('/panel/cms/export') ?>?slug=<?= urlencode($collection['slug']) ?>"
                        class="btn btn-outline-secondary btn-sm">
                        <i class="bi bi-download me-1"></i>Export YAML
                    </a>
                <?php endif; ?>
                <a href="<?= $backUrl ?>" class="btn btn-outline-secondary btn-sm">Kembali</a>
            </div>
        </div>
    </div>

    <div class="page-content">
        <div class="alert alert-danger" x-show="generalError" x-text="generalError" x-cloak></div>

        <div class="row g-3">
            <div class="col-lg-4">
                <div class="card">
                    <div class="card-header fw-semibold">Informasi Collection</div>
                    <div class="card-body">
                        <div class="mb-3">
                            <label class="form-label">Nama Collection <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" :class="errors.name && 'is-invalid'"
                                x-model="meta.name" placeholder="Artikel">
                            <div class="invalid-feedback" x-text="errors.name"></div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Slug <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" :class="errors.slug && 'is-invalid'"
                                x-model="meta.slug" :disabled="isEdit" placeholder="artikel">
                            <div class="invalid-feedback" x-text="errors.slug"></div>
                            <small class="text-muted">
                                Dipakai di URL: <code>/panel/entry/<span x-text="meta.slug || '…'"></span></code>
                                dan <code>/api/v1/<span x-text="meta.slug || '…'"></span></code>
                            </small>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Tabel Fisik</label>
                            <input type="text" class="form-control" :value="tableName" readonly>
                            <small class="text-muted">Dibuat otomatis: <code x-text="tableName"></code></small>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Deskripsi</label>
                            <textarea class="form-control" rows="2" x-model="meta.description"></textarea>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Icon (bootstrap-icons)</label>
                            <input type="text" class="form-control" x-model="meta.icon" placeholder="bi bi-collection">
                        </div>

                        <div class="row g-2 mb-3">
                            <div class="col-6">
                                <label class="form-label">Sort Default</label>
                                <select class="form-select" x-model="meta.sort_field">
                                    <option value="id">id</option>
                                    <template x-for="f in fields" :key="'sort-' + f._key">
                                        <option :value="f.field" x-show="f.field" x-text="f.field"></option>
                                    </template>
                                    <option value="created_at">created_at</option>
                                    <option value="updated_at">updated_at</option>
                                </select>
                            </div>
                            <div class="col-6">
                                <label class="form-label">Arah</label>
                                <select class="form-select" x-model="meta.sort_dir">
                                    <option value="desc">Descending</option>
                                    <option value="asc">Ascending</option>
                                </select>
                            </div>
                        </div>

                        <div class="form-check form-switch mb-2">
                            <input class="form-check-input" type="checkbox" id="cmsApi" x-model="meta.is_api_enabled">
                            <label class="form-check-label" for="cmsApi">Aktifkan REST API</label>
                        </div>
                        <div class="form-check form-switch mb-2">
                            <input class="form-check-input" type="checkbox" id="cmsSoftDelete" x-model="meta.soft_delete">
                            <label class="form-check-label" for="cmsSoftDelete">Soft delete (deleted_at)</label>
                        </div>
                        <div class="form-check form-switch mb-2">
                            <input class="form-check-input" type="checkbox" id="cmsTimestamps" x-model="meta.timestamps">
                            <label class="form-check-label" for="cmsTimestamps">Timestamps (created_at/updated_at)</label>
                        </div>
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" id="cmsShowInMenu" x-model="meta.show_in_menu">
                            <label class="form-check-label" for="cmsShowInMenu">Tampilkan menu entry di sidebar</label>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-8">
                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <span class="fw-semibold">Field Schema</span>
                        <button class="btn btn-sm btn-outline-primary" @click="addField()">
                            <i class="bi bi-plus-lg me-1"></i>Tambah Field
                        </button>
                    </div>
                    <div class="card-body">

                        <div class="text-muted mb-3" x-show="fields.length === 0">
                            Belum ada field. Tambahkan minimal satu field.
                        </div>

                        <template x-for="(field, index) in fields" :key="field._key">
                            <div class="border rounded mb-2 cms-field-item"
                                :class="{ 'is-dragging': dragIndex === index, 'is-drop-target': dropIndex === index && dragIndex !== index }"
                                draggable="true"
                                @dragstart="onDragStart(index, $event)"
                                @dragend="onDragEnd()"
                                @dragover.prevent="onDragOver(index)"
                                @drop.prevent="onDrop(index)">

                                <div class="cms-field-head d-flex align-items-center gap-2 px-2 py-2"
                                    @click="toggleField(index)">
                                    <span class="cms-drag-handle text-muted px-1"
                                        @mousedown="dragArmed = true"
                                        @mouseup="dragArmed = false"
                                        @click.stop
                                        title="Tarik untuk mengubah urutan">
                                        <i class="bi bi-grip-vertical"></i>
                                    </span>
                                    <span class="badge text-bg-light" x-text="index + 1"></span>
                                    <div class="flex-grow-1 text-truncate">
                                        <span class="fw-semibold" x-text="field.label || field.field || 'Field Baru'"></span>
                                        <code class="ms-2 small" x-text="field.field"></code>
                                        <span class="badge text-bg-secondary ms-2" x-text="field.type"></span>
                                    </div>
                                    <button type="button" class="btn btn-sm btn-outline-danger"
                                        @click.stop="removeField(index)" title="Hapus field">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                    <i class="bi" :class="isOpen(index) ? 'bi-chevron-up' : 'bi-chevron-down'"></i>
                                </div>

                                <div class="border-top p-3" x-show="isOpen(index)" x-cloak>
                                    <div class="row g-2">
                                        <div class="col-md-4">
                                            <label class="form-label">Nama Field <span class="text-danger">*</span></label>
                                            <input type="text" class="form-control form-control-sm"
                                                :class="fieldError(index, 'field') && 'is-invalid'"
                                                x-model="field.field" :disabled="isOriginal(field.field)"
                                                placeholder="title">
                                            <div class="invalid-feedback" x-text="fieldError(index, 'field')"></div>
                                            <small class="text-muted" x-show="isOriginal(field.field)">Nama field tidak dapat diubah.</small>
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label">Label</label>
                                            <input type="text" class="form-control form-control-sm" x-model="field.label" placeholder="Judul">
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label">Tipe Form</label>
                                            <select class="form-select form-select-sm" x-model="field.type" @change="typeChanged(field)">
                                                <template x-for="type in formTypes" :key="type">
                                                    <option :value="type" x-text="type"></option>
                                                </template>
                                            </select>
                                        </div>

                                        <div class="col-md-3">
                                            <label class="form-label">Tipe DB</label>
                                            <select class="form-select form-select-sm" x-model="field.db_type">
                                                <template x-for="type in dbTypes" :key="type">
                                                    <option :value="type" x-text="type"></option>
                                                </template>
                                            </select>
                                        </div>
                                        <div class="col-md-2">
                                            <label class="form-label">Length</label>
                                            <input type="number" class="form-control form-control-sm" x-model.number="field.length"
                                                :disabled="!['string', 'decimal'].includes(field.db_type)">
                                        </div>
                                        <div class="col-md-2">
                                            <label class="form-label">Scale</label>
                                            <input type="number" class="form-control form-control-sm" x-model.number="field.scale"
                                                :disabled="field.db_type !== 'decimal'">
                                        </div>
                                        <div class="col-md-5">
                                            <label class="form-label">Default</label>
                                            <input type="text" class="form-control form-control-sm" x-model="field.default" placeholder="(kosong)">
                                        </div>

                                        <div class="col-md-6">
                                            <label class="form-label">Placeholder</label>
                                            <input type="text" class="form-control form-control-sm" x-model="field.placeholder">
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">Deskripsi</label>
                                            <input type="text" class="form-control form-control-sm" x-model="field.description">
                                        </div>

                                        <div class="col-12">
                                            <div class="d-flex flex-wrap gap-3 mt-1">
                                                <div class="form-check">
                                                    <input class="form-check-input" type="checkbox" :id="'req' + index" x-model="field.required">
                                                    <label class="form-check-label" :for="'req' + index">Wajib</label>
                                                </div>
                                                <div class="form-check">
                                                    <input class="form-check-input" type="checkbox" :id="'uniq' + index" x-model="field.unique">
                                                    <label class="form-check-label" :for="'uniq' + index">Unik</label>
                                                </div>
                                                <div class="form-check">
                                                    <input class="form-check-input" type="checkbox" :id="'idx' + index" x-model="field.index">
                                                    <label class="form-check-label" :for="'idx' + index">Index</label>
                                                </div>
                                                <div class="form-check">
                                                    <input class="form-check-input" type="checkbox" :id="'search' + index" x-model="field.searchable">
                                                    <label class="form-check-label" :for="'search' + index">Searchable</label>
                                                </div>
                                                <div class="form-check">
                                                    <input class="form-check-input" type="checkbox" :id="'tbl' + index" x-model="field.table_display">
                                                    <label class="form-check-label" :for="'tbl' + index">Tampil di tabel</label>
                                                </div>
                                            </div>
                                        </div>

                                        <template x-if="['select', 'radio', 'checkbox', 'switch'].includes(field.type)">
                                            <div class="col-12">
                                                <label class="form-label d-flex justify-content-between">
                                                    <span>Opsi</span>
                                                    <button type="button" class="btn btn-sm btn-outline-primary" @click="addOption(field)">
                                                        <i class="bi bi-plus"></i> Opsi
                                                    </button>
                                                </label>
                                                <template x-for="(opt, oi) in field.options" :key="'opt' + field._key + '-' + oi">
                                                    <div class="d-flex gap-2 mb-1">
                                                        <input type="text" class="form-control form-control-sm" style="max-width:180px"
                                                            placeholder="value" x-model="opt.key">
                                                        <input type="text" class="form-control form-control-sm" placeholder="Label" x-model="opt.value">
                                                        <button type="button" class="btn btn-sm btn-outline-danger" @click="field.options.splice(oi, 1)">
                                                            <i class="bi bi-x"></i>
                                                        </button>
                                                    </div>
                                                </template>
                                            </div>
                                        </template>

                                        <template x-if="field.type === 'relation'">
                                            <div class="col-12">
                                                <div class="row g-2">
                                                    <div class="col-md-5">
                                                        <label class="form-label">Collection Tujuan</label>
                                                        <select class="form-select form-select-sm" x-model="field.relation.collection"
                                                            @change="relationChanged(field)">
                                                            <option value="">— pilih —</option>
                                                            <template x-for="opt in relationOptions" :key="'rel-' + field._key + '-' + opt.slug">
                                                                <option :value="opt.slug" x-text="opt.name + ' (' + opt.slug + ')'"></option>
                                                            </template>
                                                        </select>
                                                        <div class="invalid-feedback d-block" x-text="fieldError(index, 'relation')"></div>
                                                    </div>
                                                    <div class="col-md-4">
                                                        <label class="form-label">Field Display</label>
                                                        <select class="form-select form-select-sm" x-model="field.relation.display">
                                                            <option value="">— pilih —</option>
                                                            <template x-for="rf in relationFields(field.relation.collection)" :key="'disp-' + field._key + '-' + rf.field">
                                                                <option :value="rf.field" x-text="rf.label + ' (' + rf.field + ')'"></option>
                                                            </template>
                                                        </select>
                                                    </div>
                                                    <div class="col-md-3">
                                                        <label class="form-label">Field Value</label>
                                                        <input type="text" class="form-control form-control-sm" x-model="field.relation.value" placeholder="id">
                                                    </div>
                                                </div>
                                            </div>
                                        </template>

                                        <div class="col-12">
                                            <label class="form-label">Show If (opsional)</label>
                                            <div class="row g-2">
                                                <div class="col-md-4">
                                                    <select class="form-select form-select-sm" x-model="field.showif.field">
                                                        <option value="">— selalu tampil —</option>
                                                        <template x-for="other in fields" :key="'si-' + field._key + '-' + other.field">
                                                            <option :value="other.field" x-show="other.field !== field.field"
                                                                x-text="other.label || other.field"></option>
                                                        </template>
                                                    </select>
                                                </div>
                                                <div class="col-md-3">
                                                    <select class="form-select form-select-sm" x-model="field.showif.operator">
                                                        <option value="==">==</option>
                                                        <option value="!=">!=</option>
                                                        <option value="in">in (pisah koma)</option>
                                                        <option value=">">&gt;</option>
                                                        <option value="<">&lt;</option>
                                                        <option value=">=">&gt;=</option>
                                                        <option value="<=">&lt;=</option>
                                                    </select>
                                                </div>
                                                <div class="col-md-5">
                                                    <input type="text" class="form-control form-control-sm" x-model="field.showif.value" placeholder="nilai">
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </template>

                    </div>
                    <div class="card-footer d-flex justify-content-between align-items-center">
                        <div class="text-muted" style="font-size:13px">
                            <span x-text="fields.length"></span> field ·
                            tabel <code x-text="tableName"></code>
                        </div>
                        <div class="text-muted" style="font-size:13px">
                            <i class="bi bi-grip-vertical me-1"></i>Tarik ikon grip untuk mengubah urutan field.
                        </div>
                    </div>
                </div>

                <div class="card mt-3">
                    <div class="card-header fw-semibold">Preview Kolom</div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-sm mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>Kolom</th>
                                        <th>Tipe DB</th>
                                        <th>Aturan</th>
                                        <th>Relasi / Opsi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr>
                                        <td><code>id</code></td>
                                        <td>increments</td>
                                        <td>primary key</td>
                                        <td class="text-muted">otomatis</td>
                                    </tr>
                                    <template x-for="field in fields" :key="'prev-' + field._key">
                                        <tr>
                                            <td><code x-text="field.field || '—'"></code></td>
                                            <td>
                                                <span x-text="field.db_type"></span>
                                                <template x-if="field.length"><span x-text="'(' + field.length + ')'"></span></template>
                                            </td>
                                            <td>
                                                <span class="badge text-bg-light me-1" x-show="field.required">wajib</span>
                                                <span class="badge text-bg-light me-1" x-show="field.unique">unik</span>
                                                <span class="badge text-bg-light me-1" x-show="field.index">index</span>
                                            </td>
                                            <td class="text-muted" style="font-size:12px">
                                                <span x-show="field.type === 'relation'"
                                                    x-text="field.relation.collection ? field.relation.collection + '.' + field.relation.display : '—'"></span>
                                                <span x-show="field.type !== 'relation'"
                                                    x-text="optionSummary(field)"></span>
                                            </td>
                                        </tr>
                                    </template>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function schemaBuilder() {
    const initial = <?= $initialJson ?>;
    const relationOptions = <?= json_encode($relationOptions, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;

    return {
        isEdit:         <?= $isEdit ? 'true' : 'false' ?>,
        originalSlug:   initial.slug,
        originalFields: initial.fields.map(f => f.field),
        relationOptions,
        formTypes:      <?= json_encode($formTypes, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
        dbTypes:        <?= json_encode($dbTypes, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
        tablePrefix:    <?= json_encode($tablePrefix, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
        meta: {
            name:           initial.name,
            slug:           initial.slug,
            description:    initial.description,
            icon:           initial.icon,
            is_api_enabled: initial.is_api_enabled,
            soft_delete:    initial.soft_delete,
            timestamps:     initial.timestamps,
            show_in_menu:   initial.show_in_menu,
            sort_field:     initial.sort_field,
            sort_dir:       initial.sort_dir,
        },
        fields:     initial.fields,
        openKeys:   {},
        seq:        0,
        dragIndex:  null,
        dropIndex:  null,
        dragArmed:  false,
        snapshot:   '',
        errors:     {},
        generalError: '',
        saving:     false,

        get tableName() {
            return this.tablePrefix + (this.meta.slug || '{slug}');
        },

        init() {
            this.fields.forEach(field => {
                if (!field._key) {
                    field._key = 'f' + (++this.seq);
                }
            });

            if (this.fields.length === 0) {
                this.addField();
            }

            this.snapshot = this.serialize();
            this.registerGuards();
        },

        destroy() {
            if (this.beforeUnloadHandler) {
                window.removeEventListener('beforeunload', this.beforeUnloadHandler);
            }
            if (this.linkGuardHandler) {
                document.removeEventListener('click', this.linkGuardHandler, true);
            }
        },

        // ── Unsaved-changes guard ───────────────────────────────
        serialize() {
            return JSON.stringify(this.payload());
        },

        isDirty() {
            return this.serialize() !== this.snapshot;
        },

        registerGuards() {
            this.beforeUnloadHandler = (event) => {
                if (!this.isDirty()) {
                    return;
                }
                event.preventDefault();
                event.returnValue = '';
                return '';
            };
            window.addEventListener('beforeunload', this.beforeUnloadHandler);

            this.linkGuardHandler = (event) => {
                const link = event.target && event.target.closest ? event.target.closest('a[href]') : null;
                if (!link || !this.isDirty()) {
                    return;
                }

                const href = link.getAttribute('href') || '';
                if (href === '' || href === '#' || href.startsWith('javascript:')) {
                    return;
                }

                if (!window.confirm('Perubahan schema belum disimpan. Tinggalkan halaman ini?')) {
                    event.preventDefault();
                    event.stopPropagation();
                }
            };
            document.addEventListener('click', this.linkGuardHandler, true);
        },

        // ── Accordion ──────────────────────────────────────────
        isOpen(index) {
            const field = this.fields[index];
            return !!(field && this.openKeys[field._key]);
        },

        toggleField(index) {
            const field = this.fields[index];
            if (!field) {
                return;
            }
            this.openKeys[field._key] = !this.openKeys[field._key];
        },

        openFieldAt(index) {
            const field = this.fields[index];
            if (field) {
                this.openKeys[field._key] = true;
            }
        },

        // ── Drag & drop reorder ─────────────────────────────────
        onDragStart(index, event) {
            if (!this.dragArmed) {
                event.preventDefault();
                return;
            }

            this.dragArmed = false;
            this.dragIndex = index;
            this.dropIndex = index;

            if (event.dataTransfer) {
                event.dataTransfer.effectAllowed = 'move';
                event.dataTransfer.setData('text/plain', String(index));
            }
        },

        onDragOver(index) {
            if (this.dragIndex !== null) {
                this.dropIndex = index;
            }
        },

        onDrop(index) {
            if (this.dragIndex !== null && this.dragIndex !== index) {
                const [item] = this.fields.splice(this.dragIndex, 1);
                this.fields.splice(index, 0, item);
            }
            this.onDragEnd();
        },

        onDragEnd() {
            this.dragIndex = null;
            this.dropIndex = null;
            this.dragArmed = false;
        },

        // ── Fields ─────────────────────────────────────────────
        blankField() {
            return {
                _key:          'f' + (++this.seq),
                field:         '',
                label:         '',
                type:          'text',
                db_type:       'string',
                length:        255,
                scale:         null,
                required:      false,
                unique:        false,
                index:         false,
                default:       '',
                options:       [{ key: '', value: '' }],
                relation:      { collection: '', display: '', value: 'id' },
                showif:        { field: '', operator: '==', value: '' },
                placeholder:   '',
                description:   '',
                searchable:    false,
                table_display: true,
            };
        },

        addField() {
            const field = this.blankField();
            this.fields.push(field);
            this.openKeys[field._key] = true;
        },

        removeField(index) {
            const field = this.fields[index];
            if (!field) {
                return;
            }

            if (this.isOriginal(field.field)
                && !confirm('Field "' + field.field + '" sudah ada di database. Menghapusnya akan menghapus kolom dan datanya saat disimpan. Lanjutkan?')) {
                return;
            }

            delete this.openKeys[field._key];
            this.fields.splice(index, 1);
        },

        isOriginal(name) {
            return this.originalFields.includes(name);
        },

        defaultDbType(type) {
            const map = {
                textarea: 'text', code: 'text', number: 'integer',
                switch: 'boolean', date: 'date', relation: 'integer',
            };
            return map[type] || 'string';
        },

        typeChanged(field) {
            field.db_type = this.defaultDbType(field.type);
            if (field.type === 'switch' && (!field.options || field.options.length < 2)) {
                field.options = [{ key: '0', value: 'Tidak' }, { key: '1', value: 'Ya' }];
            }
        },

        addOption(field) {
            field.options.push({ key: '', value: '' });
        },

        relationFields(slug) {
            const opt = this.relationOptions.find(item => item.slug === slug);
            return opt ? opt.fields : [];
        },

        relationChanged(field) {
            const list = this.relationFields(field.relation.collection);
            if (!field.relation.display && list.length) {
                field.relation.display = list[0].field;
            }
        },

        fieldError(index, key) {
            return this.errors['fields.' + index + '.' + key] || '';
        },

        optionSummary(field) {
            if (!field.options || field.options.length === 0) return '—';
            return field.options.filter(o => o.key !== '').map(o => o.key + '=' + o.value).join(', ');
        },

        payload() {
            return {
                name:           this.meta.name,
                slug:           this.meta.slug,
                description:    this.meta.description,
                icon:           this.meta.icon,
                is_api_enabled: this.meta.is_api_enabled,
                soft_delete:    this.meta.soft_delete,
                timestamps:     this.meta.timestamps,
                show_in_menu:   this.meta.show_in_menu,
                sort_field:     this.meta.sort_field,
                sort_dir:       this.meta.sort_dir,
                original_slug:  this.isEdit ? this.originalSlug : '',
                fields: this.fields.map(field => {
                    const options = {};
                    (field.options || []).forEach(opt => {
                        if (opt.key !== '') options[opt.key] = opt.value;
                    });

                    let showif = null;
                    if (field.showif && field.showif.field) {
                        if (field.showif.operator === 'in') {
                            showif = {};
                            showif[field.showif.field] = String(field.showif.value || '')
                                .split(',').map(v => v.trim()).filter(Boolean);
                        } else {
                            showif = {
                                field: field.showif.field,
                                operator: field.showif.operator,
                                value: field.showif.value,
                            };
                        }
                    }

                    return {
                        field:         field.field,
                        label:         field.label,
                        type:          field.type,
                        db_type:       field.db_type,
                        length:        field.length,
                        scale:         field.scale,
                        required:      !!field.required,
                        unique:        !!field.unique,
                        index:         !!field.index,
                        default:       field.default,
                        options,
                        relation:      field.type === 'relation' ? field.relation : null,
                        showif,
                        placeholder:   field.placeholder,
                        description:   field.description,
                        searchable:    !!field.searchable,
                        table_display: !!field.table_display,
                    };
                }),
            };
        },

        async submit() {
            this.errors = {};
            this.generalError = '';

            const payload = this.payload();
            if (!payload.name.trim()) {
                this.errors.name = 'Nama collection wajib diisi.';
            }
            if (!payload.slug.trim()) {
                this.errors.slug = 'Slug wajib diisi.';
            }
            if (Object.keys(this.errors).length) {
                return;
            }

            const removed = this.originalFields.filter(name => !this.fields.some(f => f.field === name));
            if (removed.length) {
                if (!confirm('Field berikut akan dihapus beserta kolomnya: ' + removed.join(', ') + '. Lanjutkan?')) {
                    return;
                }
                payload.confirm_drop = true;
            }

            this.saving = true;
            try {
                const res = await axios.post(<?= json_encode($submitUrl) ?>, payload);
                if (res.data.success) {
                    this.snapshot = this.serialize();
                    window.location.href = res.data.redirect || <?= json_encode($backUrl) ?>;
                } else {
                    this.errors = res.data.errors || {};
                    this.generalError = res.data.message || 'Gagal menyimpan schema.';

                    Object.keys(this.errors).forEach(key => {
                        const match = key.match(/^fields\.(\d+)\./);
                        if (match) {
                            this.openFieldAt(parseInt(match[1], 10));
                        }
                    });
                }
            } catch (e) {
                this.generalError = 'Gagal menyimpan schema.';
            } finally {
                this.saving = false;
            }
        },
    };
}
</script>
