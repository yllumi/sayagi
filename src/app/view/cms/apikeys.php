<div class="content" x-data="apiKeysApp()">

    <div class="page-heading mb-3">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <nav aria-label="breadcrumb">
                    <ol class="breadcrumb mb-1">
                        <li class="breadcrumb-item"><a href="<?= site_url('/panel/cms') ?>">Headless CMS</a></li>
                        <li class="breadcrumb-item active">API Keys</li>
                    </ol>
                </nav>
                <h3 class="mb-0">API Key per Client</h3>
            </div>
            <button class="btn btn-primary btn-sm" @click="openCreate()">
                <i class="bi bi-plus-lg me-1"></i>Generate API Key
            </button>
        </div>
    </div>

    <div class="page-content">
        <div class="card">
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Client</th>
                                <th>Key</th>
                                <th>Scope</th>
                                <th>Collection</th>
                                <th>Status</th>
                                <th>Kedaluwarsa</th>
                                <th>Terakhir Dipakai</th>
                                <th style="width:140px">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <template x-if="loading">
                                <tr><td colspan="8" class="text-center py-4">
                                    <div class="spinner-border text-primary" role="status"></div>
                                </td></tr>
                            </template>
                            <template x-if="!loading && rows.length === 0">
                                <tr><td colspan="8" class="text-center text-muted py-4">
                                    <i class="bi bi-key fs-4 d-block mb-1"></i>
                                    Belum ada API key. Generate key untuk client pertama.
                                </td></tr>
                            </template>
                            <template x-for="row in rows" :key="row.id">
                                <tr>
                                    <td>
                                        <div class="fw-semibold" x-text="row.name"></div>
                                        <small class="text-muted" x-text="row.created_at || ''"></small>
                                    </td>
                                    <td><code x-text="row.key_prefix + '••••••••'"></code></td>
                                    <td>
                                        <template x-for="scope in row.scope" :key="'s-' + row.id + '-' + scope">
                                            <span class="badge text-bg-secondary me-1" x-text="scope"></span>
                                        </template>
                                    </td>
                                    <td style="max-width:180px">
                                        <span x-text="collectionLabel(row)"></span>
                                    </td>
                                    <td>
                                        <div class="form-check form-switch mb-0">
                                            <input class="form-check-input" type="checkbox" :checked="row.is_active"
                                                @change="toggleActive(row, $event.target.checked)">
                                        </div>
                                    </td>
                                    <td>
                                        <span x-text="row.expires_at || '—'"></span>
                                        <span class="badge text-bg-danger" :class="{ 'd-block': isExpired(row) }"
                                            x-show="isExpired(row)">expired</span>
                                    </td>
                                    <td x-text="row.last_used_at || '—'"></td>
                                    <td>
                                        <div class="d-flex gap-1">
                                            <button class="btn btn-sm btn-warning" @click="openEdit(row)" title="Edit">
                                                <i class="bi bi-pencil"></i>
                                            </button>
                                            <button class="btn btn-sm btn-outline-secondary" @click="regenerate(row)" title="Regenerate">
                                                <i class="bi bi-arrow-repeat"></i>
                                            </button>
                                            <button class="btn btn-sm btn-danger" @click="remove(row)" title="Hapus">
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

    <!-- Create / edit modal -->
    <div class="modal" tabindex="-1" style="background:rgba(0,0,0,.5)"
        :class="{ 'd-block': formOpen }" x-show="formOpen" x-cloak>
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" x-text="form.id ? 'Edit API Key' : 'Generate API Key'"></h5>
                    <button type="button" class="btn-close" @click="formOpen = false"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-danger" x-show="formError" x-text="formError"></div>

                    <div class="mb-3">
                        <label class="form-label">Nama Client <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" x-model="form.name" placeholder="Website Company Profile">
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Scope</label>
                        <div class="d-flex gap-3">
                            <template x-for="scope in scopes" :key="'form-scope-' + scope">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" :id="'scope-' + scope"
                                        :value="scope" x-model="form.scope">
                                    <label class="form-check-label" :for="'scope-' + scope" x-text="scope"></label>
                                </div>
                            </template>
                        </div>
                        <small class="text-muted">read = GET, write = POST/PUT/PATCH/upload, delete = DELETE.</small>
                    </div>

                    <div class="mb-3">
                        <label class="form-label d-flex justify-content-between">
                            <span>Batasi ke Collection</span>
                            <small class="text-muted">Kosong = semua collection</small>
                        </label>
                        <div class="row g-2">
                            <template x-for="collection in collections" :key="'form-col-' + collection.slug">
                                <div class="col-md-4">
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox"
                                            :id="'col-' + collection.slug"
                                            :value="collection.slug" x-model="form.collections">
                                        <label class="form-check-label" :for="'col-' + collection.slug">
                                            <span x-text="collection.name"></span>
                                            <span class="badge text-bg-light" x-show="!collection.api">API off</span>
                                        </label>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </div>

                    <div class="mb-3" x-show="form.id">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" id="keyActive" x-model="form.is_active">
                            <label class="form-check-label" for="keyActive">Aktif</label>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Kedaluwarsa (opsional)</label>
                        <input type="datetime-local" class="form-control" x-model="form.expires_at">
                    </div>
                </div>
                <div class="modal-footer">
                    <button class="btn btn-outline-secondary" @click="formOpen = false">Batal</button>
                    <button class="btn btn-primary" @click="save()" :disabled="saving">
                        <span x-show="saving" class="spinner-border spinner-border-sm me-1"></span>
                        <span x-text="form.id ? 'Simpan' : 'Generate'"></span>
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Key reveal modal -->
    <div class="modal" tabindex="-1" style="background:rgba(0,0,0,.5)"
        :class="{ 'd-block': keyOpen }" x-show="keyOpen" x-cloak>
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">API Key Baru</h5>
                    <button type="button" class="btn-close" @click="keyOpen = false"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-warning">
                        Salin key ini sekarang. Key tidak akan ditampilkan lagi setelah modal ditutup.
                    </div>
                    <div class="input-group">
                        <input type="text" class="form-control font-monospace" :value="plainKey" readonly x-ref="keyInput">
                        <button class="btn btn-outline-primary" @click="copyKey()">
                            <i class="bi bi-clipboard"></i> Copy
                        </button>
                    </div>
                    <div class="mt-3 small text-muted">
                        Gunakan header <code>X-API-Key: &lt;key&gt;</code> atau
                        <code>Authorization: Bearer &lt;key&gt;</code>.
                    </div>
                </div>
                <div class="modal-footer">
                    <button class="btn btn-primary" @click="keyOpen = false">Selesai</button>
                </div>
            </div>
        </div>
    </div>

    <div id="apiKeyToast" class="toast-container position-fixed bottom-0 end-0 p-3" style="z-index:9999"></div>
</div>

<script>
function apiKeysApp() {
    return {
        rows:        [],
        collections: [],
        scopes:      [],
        loading:     true,
        saving:      false,
        formOpen:    false,
        formError:   '',
        form:        {},
        keyOpen:     false,
        plainKey:    '',

        init() {
            this.load();
        },

        async load() {
            this.loading = true;
            try {
                const res = await axios.get('<?= site_url('/panel/cms/apikey/data') ?>');
                this.rows = res.data.rows || [];
                this.collections = res.data.collections || [];
                this.scopes = res.data.scopes || [];
            } catch (e) {
                this.toast('Gagal memuat API key.', 'danger');
            } finally {
                this.loading = false;
            }
        },

        openCreate() {
            this.formError = '';
            this.form = {
                id: null,
                name: '',
                scope: ['read'],
                collections: [],
                is_active: true,
                expires_at: '',
            };
            this.formOpen = true;
        },

        openEdit(row) {
            this.formError = '';
            this.form = {
                id: row.id,
                name: row.name,
                scope: [...row.scope],
                collections: row.collections ? [...row.collections] : [],
                is_active: row.is_active,
                expires_at: this.toLocalInput(row.expires_at),
            };
            this.formOpen = true;
        },

        toLocalInput(value) {
            if (!value) return '';
            return String(value).replace(' ', 'T').slice(0, 16);
        },

        payload() {
            return {
                id:          this.form.id,
                name:        this.form.name,
                scope:       this.form.scope,
                collections: this.form.collections,
                is_active:   this.form.is_active,
                expires_at:  this.form.expires_at || null,
            };
        },

        async save() {
            this.formError = '';
            if (!this.form.name.trim()) {
                this.formError = 'Nama client wajib diisi.';
                return;
            }
            if (!this.form.scope.length) {
                this.formError = 'Pilih minimal satu scope.';
                return;
            }

            this.saving = true;
            try {
                const url = this.form.id
                    ? '<?= site_url('/panel/cms/apikey/update') ?>'
                    : '<?= site_url('/panel/cms/apikey/store') ?>';
                const res = await axios.post(url, this.payload());
                if (res.data.success) {
                    this.formOpen = false;
                    await this.load();
                    if (res.data.key) {
                        this.plainKey = res.data.key;
                        this.keyOpen = true;
                    } else {
                        this.toast(res.data.message || 'API key diperbarui.', 'success');
                    }
                } else {
                    this.formError = res.data.message || 'Gagal menyimpan API key.';
                }
            } catch (e) {
                this.formError = 'Gagal menyimpan API key.';
            } finally {
                this.saving = false;
            }
        },

        async toggleActive(row, active) {
            try {
                const res = await axios.post('<?= site_url('/panel/cms/apikey/update') ?>', {
                    id: row.id, is_active: active,
                });
                if (res.data.success) {
                    row.is_active = active;
                    this.toast('Status key diperbarui.', 'success');
                } else {
                    this.toast(res.data.message, 'danger');
                    await this.load();
                }
            } catch (e) {
                this.toast('Gagal memperbarui status.', 'danger');
                await this.load();
            }
        },

        async regenerate(row) {
            if (!confirm('Buat key baru untuk "' + row.name + '"? Key lama langsung tidak berlaku.')) return;
            try {
                const res = await axios.post('<?= site_url('/panel/cms/apikey/regenerate') ?>', { id: row.id });
                if (res.data.success) {
                    this.plainKey = res.data.key;
                    this.keyOpen = true;
                    await this.load();
                } else {
                    this.toast(res.data.message, 'danger');
                }
            } catch (e) {
                this.toast('Gagal membuat ulang key.', 'danger');
            }
        },

        async remove(row) {
            if (!confirm('Hapus API key "' + row.name + '"? Client akan kehilangan akses.')) return;
            try {
                const res = await axios.post('<?= site_url('/panel/cms/apikey/delete') ?>', { id: row.id });
                if (res.data.success) {
                    this.toast(res.data.message, 'success');
                    await this.load();
                } else {
                    this.toast(res.data.message, 'danger');
                }
            } catch (e) {
                this.toast('Gagal menghapus API key.', 'danger');
            }
        },

        collectionLabel(row) {
            if (!row.collections || row.collections.length === 0) return 'Semua collection';
            return row.collections.map(slug => {
                const found = this.collections.find(c => c.slug === slug);
                return found ? found.name : slug;
            }).join(', ');
        },

        isExpired(row) {
            if (!row.expires_at) return false;
            return new Date(String(row.expires_at).replace(' ', 'T')) < new Date();
        },

        copyKey() {
            const input = this.$refs.keyInput;
            if (!input) return;
            input.select();
            navigator.clipboard?.writeText(this.plainKey);
            this.toast('API key disalin.', 'success');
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
            document.getElementById('apiKeyToast').insertAdjacentHTML('beforeend', html);
            setTimeout(() => document.getElementById(id)?.remove(), 4500);
        },
    };
}
</script>
