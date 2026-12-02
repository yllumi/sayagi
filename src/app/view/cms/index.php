<div class="content" x-data="cmsIndex()">

    <div class="page-heading mb-3">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h3 class="mb-1">Headless CMS</h3>
                <p class="text-muted mb-0" style="font-size:13px">
                    Definisikan skema field, dan REST API tersedia otomatis di
                    <code>/api/v1/{slug}</code>.
                </p>
            </div>
            <div class="d-flex gap-2">
                <button class="btn btn-outline-secondary btn-sm" @click="importOpen = true">
                    <i class="bi bi-upload me-1"></i>Import YAML
                </button>
                <a href="<?= site_url('/panel/cms/apidoc') ?>" class="btn btn-outline-secondary btn-sm">
                    <i class="bi bi-file-earmark-code me-1"></i>API Docs
                </a>
                <a href="<?= site_url('/panel/cms/apikey') ?>" class="btn btn-outline-secondary btn-sm">
                    <i class="bi bi-key me-1"></i>API Keys
                </a>
                <a href="<?= site_url('/panel/cms/create') ?>" class="btn btn-primary btn-sm">
                    <i class="bi bi-plus-lg me-1"></i>Tambah Collection
                </a>
            </div>
        </div>
    </div>

    <div class="page-content">
        <div class="card">
            <div class="card-body">

                <div class="d-flex justify-content-end mb-3">
                    <div class="input-group" style="max-width:280px">
                        <input type="text" class="form-control form-control-sm" placeholder="Cari collection…" x-model="search">
                        <button class="btn btn-outline-secondary btn-sm" x-show="search" @click="search = ''">
                            <i class="bi bi-x-lg"></i>
                        </button>
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Collection</th>
                                <th>Slug</th>
                                <th>Tabel</th>
                                <th class="text-center">Field</th>
                                <th class="text-center">Entry</th>
                                <th>Sumber</th>
                                <th>API</th>
                                <th>Menu</th>
                                <th style="width:180px">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <template x-if="loading">
                                <tr>
                                    <td colspan="9" class="text-center py-4">
                                        <div class="spinner-border text-primary" role="status"></div>
                                    </td>
                                </tr>
                            </template>

                            <template x-if="!loading && filtered.length === 0">
                                <tr>
                                    <td colspan="9" class="text-center text-muted py-4">
                                        <i class="bi bi-inbox fs-4 d-block mb-1"></i>
                                        Belum ada collection. Tambahkan collection pertama Anda.
                                    </td>
                                </tr>
                            </template>

                            <template x-for="row in filtered" :key="row.slug">
                                <tr>
                                    <td>
                                        <div class="d-flex align-items-center gap-2">
                                            <i :class="row.icon || 'bi bi-collection'" class="fs-5 text-primary"></i>
                                            <div>
                                                <div class="fw-semibold" x-text="row.name"></div>
                                                <small class="text-muted" x-text="row.description || ''"></small>
                                            </div>
                                        </div>
                                    </td>
                                    <td><code x-text="row.slug"></code></td>
                                    <td><code x-text="row.table"></code></td>
                                    <td class="text-center" x-text="row.fields_count"></td>
                                    <td class="text-center" x-text="row.entries"></td>
                                    <td>
                                        <span class="badge" :class="row.source === 'yaml' ? 'text-bg-warning' : 'text-bg-success'"
                                            x-text="row.source === 'yaml' ? 'YAML' : 'DB'"></span>
                                    </td>
                                    <td>
                                        <span class="badge" :class="row.is_api ? 'text-bg-primary' : 'text-bg-secondary'"
                                            x-text="row.is_api ? 'ON' : 'OFF'"></span>
                                    </td>
                                    <td>
                                        <span class="badge" :class="row.in_menu ? 'text-bg-success' : 'text-bg-secondary'"
                                            :title="row.in_menu ? 'Tampil di sidebar' : 'Disembunyikan dari sidebar'"
                                            x-text="row.in_menu ? 'Tampil' : 'Sembunyi'"></span>
                                    </td>
                                    <td>
                                        <div class="d-flex gap-1">
                                            <a x-show="row.can_read" :href="entryUrl(row.slug)"
                                                class="btn btn-sm btn-outline-primary" title="Lihat data">
                                                <i class="bi bi-table"></i>
                                            </a>
                                            <a :href="editUrl(row.slug)" class="btn btn-sm btn-warning" title="Edit schema">
                                                <i class="bi bi-pencil"></i>
                                            </a>
                                            <button class="btn btn-sm btn-outline-secondary" @click="exportYaml(row)" title="Export YAML">
                                                <i class="bi bi-download"></i>
                                            </button>
                                            <button class="btn btn-sm btn-outline-secondary" @click="sync(row)" title="Sinkronkan tabel">
                                                <i class="bi bi-arrow-repeat"></i>
                                            </button>
                                            <button class="btn btn-sm btn-danger" @click="askDelete(row)" title="Hapus collection">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>

            </div>
        </div>
    </div>

    <!-- Import modal -->
    <div class="modal" tabindex="-1" style="background:rgba(0,0,0,.5)"
        :class="{ 'd-block': importOpen }" x-show="importOpen" x-cloak>
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Import Schema YAML</h5>
                    <button type="button" class="btn-close" @click="importOpen = false"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-danger" x-show="importError" x-text="importError"></div>
                    <p class="text-muted" style="font-size:13px">
                        Tempel isi file <code>plugin/{nama}/panel/entry/{slug}.yml</code>. Schema akan diadopsi
                        ke database tanpa mengubah tabel legacy secara otomatis.
                    </p>
                    <textarea class="form-control font-monospace" rows="14" x-model="importYaml"
                        placeholder="name: Artikel&#10;slug: artikel&#10;table: cms_artikel&#10;fields:&#10;  - field: title&#10;    label: Judul&#10;    type: text"></textarea>
                    <div class="form-check mt-2">
                        <input class="form-check-input" type="checkbox" id="cmsOverwrite" x-model="overwrite">
                        <label class="form-check-label" for="cmsOverwrite">Timpa collection dengan slug yang sama</label>
                    </div>
                </div>
                <div class="modal-footer">
                    <button class="btn btn-outline-secondary" @click="importOpen = false">Batal</button>
                    <button class="btn btn-primary" @click="doImport()" :disabled="importing">
                        <span x-show="importing" class="spinner-border spinner-border-sm me-1"></span>Import
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Delete modal -->
    <div class="modal" tabindex="-1" style="background:rgba(0,0,0,.5)"
        :class="{ 'd-block': deleteRow }" x-show="deleteRow" x-cloak>
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Hapus Collection</h5>
                    <button type="button" class="btn-close" @click="deleteRow = null"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-danger">
                        Menghapus collection akan menghapus tabel <code x-text="deleteRow?.table"></code> beserta
                        seluruh datanya. Tindakan ini tidak dapat dibatalkan.
                    </div>
                    <label class="form-label">Ketik <code x-text="deleteRow?.slug"></code> untuk konfirmasi</label>
                    <input type="text" class="form-control" x-model="deleteConfirm">
                </div>
                <div class="modal-footer">
                    <button class="btn btn-outline-secondary" @click="deleteRow = null">Batal</button>
                    <button class="btn btn-danger" @click="doDelete()"
                        :disabled="!deleteRow || deleteConfirm !== deleteRow.slug">Hapus</button>
                </div>
            </div>
        </div>
    </div>

    <div id="cmsToast" class="toast-container position-fixed bottom-0 end-0 p-3" style="z-index:9999"></div>
</div>

<script>
function cmsIndex() {
    return {
        rows:        [],
        loading:     true,
        search:      '',
        importOpen:  false,
        importYaml:  '',
        overwrite:   false,
        importing:   false,
        importError: '',
        deleteRow:   null,
        deleteConfirm: '',

        get filtered() {
            const q = this.search.toLowerCase().trim();
            if (!q) return this.rows;
            return this.rows.filter(r =>
                (r.name + ' ' + r.slug + ' ' + r.table).toLowerCase().includes(q)
            );
        },

        init() {
            this.load();
        },

        async load() {
            this.loading = true;
            try {
                const res = await axios.get('<?= site_url('/panel/cms/data') ?>');
                this.rows = res.data.rows || [];
            } catch (e) {
                this.toast('Gagal memuat collection.', 'danger');
            } finally {
                this.loading = false;
            }
        },

        entryUrl(slug) {
            return '<?= site_url('/panel/entry') ?>/' + encodeURIComponent(slug);
        },

        editUrl(slug) {
            return '<?= site_url('/panel/cms/edit') ?>?slug=' + encodeURIComponent(slug);
        },

        exportYaml(row) {
            window.location.href = '<?= site_url('/panel/cms/export') ?>?slug=' + encodeURIComponent(row.slug);
        },

        async sync(row) {
            try {
                const res = await axios.post('<?= site_url('/panel/cms/sync') ?>', { slug: row.slug });
                this.toast(res.data.message || 'Sinkronisasi selesai.', res.data.success ? 'success' : 'danger');
                await this.load();
            } catch (e) {
                this.toast('Gagal sinkronisasi tabel.', 'danger');
            }
        },

        askDelete(row) {
            this.deleteRow = row;
            this.deleteConfirm = '';
        },

        async doDelete() {
            if (!this.deleteRow) return;
            try {
                const res = await axios.post('<?= site_url('/panel/cms/delete') ?>', {
                    slug: this.deleteRow.slug,
                    confirm: this.deleteConfirm,
                });
                if (res.data.success) {
                    this.toast(res.data.message, 'success');
                    this.deleteRow = null;
                    await this.load();
                } else {
                    this.toast(res.data.message, 'danger');
                }
            } catch (e) {
                this.toast('Gagal menghapus collection.', 'danger');
            }
        },

        async doImport() {
            this.importError = '';
            if (!this.importYaml.trim()) {
                this.importError = 'Isi YAML wajib diisi.';
                return;
            }
            this.importing = true;
            try {
                const res = await axios.post('<?= site_url('/panel/cms/import') ?>', {
                    yaml: this.importYaml,
                    overwrite: this.overwrite,
                });
                if (res.data.success) {
                    window.location.href = res.data.redirect;
                } else {
                    this.importError = res.data.message + (res.data.errors ? ' ' + Object.values(res.data.errors).join(' ') : '');
                }
            } catch (e) {
                this.importError = 'Gagal mengimpor YAML.';
            } finally {
                this.importing = false;
            }
        },

        toast(msg, type = 'success') {
            const id = 'toast_' + Date.now();
            const html = `
            <div id="${id}" class="toast align-items-center text-bg-${type} border-0 show" role="alert" style="min-width:260px">
                <div class="d-flex">
                    <div class="toast-body">${msg}</div>
                    <button class="btn-close btn-close-white me-2 m-auto"
                        onclick="document.getElementById('${id}')?.remove()"></button>
                </div>
            </div>`;
            document.getElementById('cmsToast').insertAdjacentHTML('beforeend', html);
            setTimeout(() => document.getElementById(id)?.remove(), 4500);
        },
    };
}
</script>
