# yllumi/sayagi

Panel administrasi siap pakai untuk framework [Webman](https://www.workerman.net/webman). Menyediakan autentikasi, manajemen pengguna, role & privilege berbasis YAML, **headless CMS** (schema builder + REST API otomatis), dynamic entry CRUD, manajemen menu, pengaturan aplikasi, **audit log** (MySQL/SQLite bulanan), Redis browser, dan email sender — semua terintegrasi dalam satu package.

> Dokumentasi arsitektur internal: [ARCHITECTURE.md](ARCHITECTURE.md)

---

## Fitur

- **Autentikasi** — login, logout, lupa/reset password, registrasi opsional, CAPTCHA
- **Audit Log** — jejak aksi sensitif dengan penyimpanan **MySQL** atau **SQLite per bulan** (`2026-11.sqlite` / `2026-12.db`)
- **Manajemen User & Role** — CRUD lengkap dengan filter status/role, pencarian, dan sorting kolom
- **Privilege berbasis YAML** — definisi `feature.action` + guard deklaratif `#[RequirePrivilege]`
- **Headless CMS** — schema builder GUI, tabel database otomatis, entry CRUD, dan REST API per collection
- **Dynamic Entry CRUD** — CRUD generik dari schema YAML tanpa menulis controller
- **Menu Panel** — konfigurasi sidebar menu via UI, difilter berdasarkan privilege
- **Settings** — pengaturan aplikasi/tema/emailer via YAML + UI (tersimpan di DB + cache)
- **Redis Browser** — kelola key Redis langsung dari panel
- **Email Sender** — PHPMailer + template OTP bawaan
- **FormBuilder** — pembuat form dinamis (13 tipe field)
- **Override Template Admin** — ganti partial/layout panel per-file dari project tanpa menyentuh vendor
- **Starter Page Template** — halaman publik `basic` (Pinecone SSR/SPA) & `mobile` (Framework7)

---

## Persyaratan

- PHP >= 8.1, [Webman](https://www.workerman.net/webman) >= 2.1, MySQL/MariaDB
- `ext-pdo_sqlite` (opsional — diperlukan bila `audit_logs.driver` memakai `sqlite`)
- Redis (opsional — untuk Redis Browser & cache)

---

## Instalasi

```bash
# 1. Install package
composer require yllumi/sayagi

# 2. Publish config, aset tema, dan pilih starter page template (non-database)
php webman sayagi:install

# 3. Setup database: migrasi + seeder + buat user admin pertama
php webman sayagi:install-admin
```

`sayagi:install-admin` akan menanyakan **nama, username, email, dan password** untuk user admin pertama (status `active`, role `Super`). User tambahan dibuat dengan `sayagi:user:create`.

> Config & aset sudah otomatis ter-publish oleh Composer saat `require`/`update`. `sayagi:install` tetap dijalankan sekali untuk: mengganti `config/view.php` ke handler Raw, memilih starter page template, dan merename `IndexController` bawaan.

### Akses Panel

```
http://localhost:8778/panel
```

> Port mengikuti `listen` di `config/process.php` project (default: 8778).

---

## Konfigurasi Awal

File utama setelah instalasi:

```
config/plugin/panel/menu.yml              # menu sidebar
config/plugin/panel/privileges.yml        # definisi privilege
config/plugin/panel/settings/*.yml        # schema group setting
config/plugin/yllumi/sayagi/app.php       # konfigurasi plugin + nama tabel panel
app/view/overrides/                       # override template panel (opsional)
```

`config/plugin/yllumi/sayagi/app.php` (hasil publish dari `vendor/yllumi/sayagi/src/config/app.php`):

```php
return [
    'enable' => true,
    'site_title' => 'HeroicAdmin',
    'enable_registration' => getenv('app.enable_registration') === 'true' ? true : false,

    // Nama tabel user/role/privilege — ubah bila skema database berbeda.
    'tables' => [
        'users'           => 'mein_users',
        'user_profile'    => 'mein_user_profile',
        'roles'           => 'mein_roles',
        'role_privileges' => 'mein_role_privileges',
        'audit_logs'      => 'audit_logs',
    ],

    // Audit log: driver mysql atau sqlite (file terpisah per tahun-bulan).
    'audit_logs' => [
        'enabled' => true,
        'driver'  => getenv('AUDIT_LOGS_DRIVER') ?: 'mysql',
        'mysql' => [
            'connection' => null, // null = koneksi default config/database.php
        ],
        'sqlite' => [
            'path'      => 'runtime/audit_logs', // relatif base_path() atau absolut
            'extension' => 'sqlite',             // sqlite | db
        ],
    ],
];
```

Semua query, migrasi, dan seeder memakai helper `panelTable('users'|'user_profile'|'roles'|'role_privileges'|'audit_logs')`,
jadi cukup ubah `tables` — kode tidak perlu disentuh. Key yang tidak diisi memakai default `mein_*` di atas,
kecuali `audit_logs` yang default-nya `audit_logs`.

> `sayagi:update` menyalin ulang seluruh `src/config/*.php` ke `config/plugin/yllumi/sayagi/`,
> jadi catat nilai `tables` custom sebelum update.

Aktifkan registrasi via `.env`:

```env
app.enable_registration=true
```

---

## Perintah CLI

| Perintah | Deskripsi |
|---|---|
| `php webman sayagi:install` | Publish config & pilih starter template ke `app/pages/` (non-database) |
| `php webman sayagi:install-admin` | Migrasi + seeder + buat user admin pertama |
| `php webman sayagi:publish-template [basic\|mobile]` | Publish ulang starter template (`--force` untuk menimpa) |
| `php webman sayagi:user:create` | Buat user tambahan (interaktif atau via argumen) |
| `php webman sayagi:update` | Update plugin ke versi terbaru |
| `php webman make:migration Nama` | Buat file migrasi Phinx |
| `php webman migrate` | Jalankan migrasi yang belum dijalankan |
| `php webman migrate -a` | Jalankan migrasi SEMUA plugin + core sayagi |
| `php webman migrate:rollback` | Rollback migrasi terakhir |
| `php webman db:seed` | Jalankan database seeder |

Contoh user via argumen:

```bash
php webman sayagi:user:create "Budi Santoso" "budi" "budi@example.com" "secret123" \
  --role=1 --phone="081234567890" --status=active
```

Contoh membuat migrasi:

```bash
php webman make:migration CreateProductsTable
```

---

## Fitur & Penggunaan

### Autentikasi

Semua route `/panel/*` dilindungi `PanelAuthMiddleware`; user yang belum login diarahkan ke halaman login.

| Method | URL | Fungsi |
|---|---|---|
| GET/POST | `/panel/auth/login` | Login |
| GET | `/panel/auth/logout` | Logout |
| GET/POST | `/panel/auth/forgot` | Lupa password |
| GET/POST | `/panel/auth/reset` | Reset password |
| POST | `/panel/auth/register` | Registrasi (jika diaktifkan) |
| GET | `/panel/auth/captcha` | CAPTCHA |

Password diverifikasi dengan **Phpass** (portable PHP password hashing). Setelah login, data user disimpan ke session.

### Profil User & Avatar

Setiap user yang login bisa mengubah profilnya sendiri di **`/panel/profile`** (juga lewat dropdown user → *Profil Saya*): nama, username, email, HP, bio singkat, avatar, dan ganti password (wajib verifikasi password lama). Halaman ini tidak memakai `#[RequirePrivilege]` karena hanya menyentuh baris user di session; role dan status tetap dikelola modul **Users** (`user.write`).

| Method | URL | Fungsi |
|---|---|---|
| GET | `/panel/profile` | Halaman profil |
| POST | `/panel/profile/update` | Simpan identitas |
| POST | `/panel/profile/password` | Ganti password (password lama wajib) |
| POST | `/panel/profile/avatar` | Unggah avatar sendiri |
| POST | `/panel/profile/avatar/delete` | Hapus avatar sendiri |
| POST | `/panel/user/avatar` | Unggah avatar user lain (`user.write`, kirim `id`) |
| POST | `/panel/user/avatar/delete` | Hapus avatar user lain (`user.write`, kirim `id`) |

Avatar diproses `Yllumi\Sayagi\libraries\AvatarUploader`: validasi MIME (JPG/PNG/WebP/AVIF, maks 3 MB), re-encode GD untuk membuang EXIF, center-crop persegi maks 512 px, lalu disimpan sebagai WebP di `public/uploads/avatars/{Y}/{m}/` (otomatis fallback ke JPEG bila build GD tidak punya encoder WebP). Path relatif disimpan di `mein_users.avatar`.

> Aset panel (`public/panel_theme/app-ext.css`, `avatar-uploader.js`, dst.) adalah berkas milik package dan **disegarkan otomatis** saat `composer update yllumi/sayagi` — file yang isinya berubah akan ditimpa. Simpan kustomisasi tampilan project di `public/theme/`, bukan `public/panel_theme/`.

#### Troubleshooting upload avatar

Server mengembalikan pesan penyebab yang spesifik (bukan "terjadi kesalahan" generik). Beberapa kasus yang umum di project lain:

| Pesan / gejala | Penyebab | Solusi |
|---|---|---|
| `Ekstensi PHP GD tidak aktif di server...` | ekstensi GD belum terpasang | install & aktifkan `ext-gd` |
| `Format ... tidak didukung GD di server ini` | build GD tanpa decoder AVIF/WebP | unggah JPG/PNG, atau build GD lengkap |
| `Folder avatar tidak dapat dibuat/ditulis...` | permission `public/uploads` | `chmod -R 755 public/uploads` (pemilik = user server) |
| `Folder sementara untuk upload tidak tersedia...` | `upload_tmp_dir` / `sys_temp_dir` tidak valid | perbaiki konfigurasi PHP |
| `kolom avatar belum ada pada tabel user` | migrasi belum dijalankan | `php webman migrate sayagi` |
| HTTP 413 / koneksi terputus | body melebihi `max_package_size` | sesuaikan `max_package_size` di `config/server.php` |

Untuk form sendiri, gunakan partial siap pakai (preview, drag-drop, hapus, fallback inisial):

```php
<?= cell('_partials/avatar-uploader', [
    'config' => [
        'url'         => site_url('/panel/user/avatar'),
        'remove_url'  => site_url('/panel/user/avatar/delete'),
        'extra'       => ['id' => (int) $user->id],
        'name'        => (string) $user->name,
        'url_current' => \Yllumi\Sayagi\libraries\AvatarUploader::url($user->avatar ?? null),
    ],
], 'yllumi/sayagi') ?>
```

### Audit Log

Aksi sensitif (login/logout, perubahan user/role/privilege, settings, menu panel, dan operasi CMS) dicatat ke `audit_logs` melalui `Yllumi\Sayagi\libraries\AuditLogger`. Penyimpanan dipilih lewat konfigurasi `audit_logs.driver` di `config/plugin/yllumi/sayagi/app.php`:

| Driver | Penyimpanan | Keterangan |
|---|---|---|
| `mysql` (default) | Tabel `audit_logs` di koneksi `config/database.php` | Jalankan `php webman migrate sayagi` untuk membuat tabel. Nama tabel mengikuti `tables.audit_logs`. |
| `sqlite` | Satu file database per tahun-bulan di `audit_logs.sqlite.path` | Nama file `YYYY-MM.sqlite` (atau `YYYY-MM.db` bila `extension => 'db'`), mis. `2026-11.sqlite` / `2026-12.db`. Direktori, tabel, dan index dibuat otomatis saat penulisan pertama. |

`driver` juga dapat diatur lewat `.env`:

```env
AUDIT_LOGS_DRIVER=sqlite
```

Contoh konfigurasi SQLite:

```php
'audit_logs' => [
    'enabled' => true,
    'driver'  => 'sqlite',
    'mysql' => [
        'connection' => null,
    ],
    'sqlite' => [
        // Relatif terhadap base_path(), path absolut, atau placeholder {base}/{runtime}.
        'path'      => 'runtime/audit_logs',
        // sqlite → 2026-11.sqlite | db → 2026-11.db
        'extension' => 'sqlite',
    ],
],
```

Apabila `config/database.php` default-nya bukan MySQL, daftarkan koneksi bernama (mis. `audit_mysql`) lalu arahkan `audit_logs.mysql.connection` ke nama koneksi tersebut.

**Mencatat audit log:**

```php
use Yllumi\Sayagi\libraries\AuditLogger;

AuditLogger::record('user.created', [
    'actor_id'     => 1,               // default: user_id dari session
    'subject_type' => 'user',
    'subject_id'   => 42,
    'status'       => 'success',       // success | failed | ...
    'metadata'     => ['source' => 'panel'],
    'request'      => $request,        // mengisi ip, user_agent otomatis
]);

// Helper global (setara):
auditLog('invoice.deleted', [
    'subject_type' => 'invoice',
    'subject_id'   => 123,
    'request'      => $request,
]);
```

Field yang disimpan: `trace_id`, `actor_id`, `actor_type`, `action`, `subject_type`, `subject_id`, `status`, `ip`, `user_agent`, `metadata` (JSON), `created_at`. `actor_id` otomatis diambil dari `session('user')` bila tidak diisi. Kegagalan menulis audit log tidak pernah membatalkan aksi utama — error hanya dicatat ke log server.

Aksi yang sudah dicatat otomatis oleh panel antara lain: `auth.login`, `auth.login_failed`, `auth.logout`, `auth.register`, `auth.password_forgot`, `auth.password_reset`, `profile.updated`, `profile.password_changed`, `user.created/updated/deleted`, `user.avatar_updated/deleted`, `role.created/updated/deleted`, `privilege.created/updated/deleted`, `setting.updated`, `panelmenu.created/updated/reordered/deleted`, `cms.collection.*`, `cms.apikey.*`, `cms.entry.*`, dan `cms.api.*`.

**Membaca & membersihkan audit log:**

```php
// Filter: action (string|array), status, actor_id, actor_type, subject_type,
// subject_id, month (YYYY-MM), from, to, search, limit, offset.
$rows = AuditLogger::query([
    'month'  => '2026-11',
    'action' => 'auth.login',
    'limit'  => 50,
    'offset' => 0,
]);

$total = AuditLogger::count(['status' => 'failed', 'from' => '2026-11-01', 'to' => '2026-11-30']);

// Hapus record lebih lama dari tanggal tertentu; pada SQLite file bulan yang
// kosong ikut dihapus.
$deleted = AuditLogger::prune('2026-06-01 00:00:00');
```

> **Upgrade:** `audit_logs` adalah tabel/migrasi baru. Setelah update package, pastikan blok `audit_logs` ada di `config/plugin/yllumi/sayagi/app.php` (atau jalankan `php webman sayagi:update`), lalu jalankan `php webman migrate sayagi` untuk driver `mysql`. Driver `sqlite` tidak memerlukan migrasi.

### Guard Privilege dengan Attribute

```php
use Yllumi\Sayagi\attributes\RequirePrivilege;

class ProductController extends AdminController
{
    #[RequirePrivilege('product.read')]
    public function index(Request $request) { ... }

    #[RequirePrivilege('product.write')]
    #[RequirePrivilege('inventory.manage')]   // semua harus terpenuhi
    public function store(Request $request) { ... }

    #[RequirePrivilege('report.export', whitelistIds: [1, 2])]
    public function export(Request $request) { ... }
}
```

Format privilege `feature.action` (mis. `user.read`, `role.write`). User dengan `role_id = 1` (Super) lolos semua pemeriksaan. Cek manual di kode: `isAllow('user.write')`.

### Dynamic Entry CRUD (schema YAML)

> Untuk collection baru, gunakan **Headless CMS** di bawah — schema disimpan di database, tabel dibuat otomatis, dan API tersedia. Schema YAML tetap didukung untuk kompatibilitas.

Buat CRUD lengkap cukup dengan schema YAML di `plugin/{nama}/panel/entry/{slug}.yml`:

```yaml
name: Mahasiswa
table: mahasiswas
fields:
  - field: name
    label: Nama Lengkap
    type: text
    searchable: true
    table_display: true
  - field: jurusan_id
    label: Jurusan
    type: select
    table_display: true
    relation:
      table: jurusans
      value: id
      display: nama_jurusan
```

Field dengan `relation` otomatis di-LEFT JOIN saat menampilkan data. Route otomatis tersedia:

```
/panel/entry/mahasiswa          → daftar
/panel/entry/mahasiswa/data     → data JSON
/panel/entry/mahasiswa/create   → form tambah
/panel/entry/mahasiswa/store    → simpan
/panel/entry/mahasiswa/edit     → form edit
/panel/entry/mahasiswa/update   → update
/panel/entry/mahasiswa/delete   → hapus
```

### Headless CMS

Fitur CMS headless lengkap: definisikan collection dan field lewat GUI, tabel database dibuat otomatis, data dikelola dari panel, dan REST API langsung tersedia untuk setiap collection.

#### Schema Builder

Buka `/panel/cms` → **Tambah Collection**.

- **Collection** — nama, slug (dipakai di URL panel & API), deskripsi, icon, sort default.
- **Field** — nama kolom, label, tipe form, tipe DB, length/scale, default, placeholder, deskripsi, `required`, `unique`, `index`, `searchable`, `table_display`, `showif`.
- **Opsi** — untuk `select`, `radio`, `checkbox`, `switch` (key → label).
- **Relasi** — pilih collection tujuan + field display; nilai relasi disimpan sebagai ID dan di-LEFT JOIN saat listing.
- **API/Soft delete/Timestamps** — bisa diaktifkan per collection.
- **Tampil di sidebar** — menampilkan atau menyembunyikan menu entry collection di sidebar panel.

Saat disimpan, tabel fisik `cms_{slug}` dibuat/diubah otomatis memakai schema builder Illuminate:

| Perubahan | Aksi DDL |
|---|---|
| Collection baru | `CREATE TABLE` + kolom + index |
| Field baru | `ADD COLUMN` |
| Tipe/length/default berubah | `MODIFY COLUMN` |
| Field dihapus | `DROP COLUMN` — hanya setelah konfirmasi |
| Kolom hilang secara manual | tombol **Sync** menambahkan kembali |

Semua kolom dibuat *nullable*; aturan `required` divalidasi di aplikasi agar perubahan schema aman untuk data existing. Slug, nama field, dan nama tabel tidak dapat diubah setelah collection dibuat.

**Tipe form:** `text`, `textarea`, `email`, `number`, `select`, `radio`, `checkbox`, `switch`, `date`, `color`, `image`, `mask`, `code`, `relation`.

**Tipe DB:** `string`, `text`, `longtext`, `integer`, `bigint`, `decimal`, `boolean`, `date`, `datetime`, `time`, `json`.

#### Entry CRUD di Panel

Menu **Collections** menampilkan collection yang boleh diakses user. Halaman `/panel/entry/{slug}` menyediakan list, pencarian, pagination, tambah, edit, hapus (soft delete), dan upload gambar.

Setiap collection punya opsi **Tampilkan menu entry di sidebar**. Bila dimatikan, menu entry collection tidak muncul di sidebar tetapi halaman `/panel/entry/{slug}` tetap dapat diakses langsung.

| Privilege | Fungsi |
|---|---|
| `cms.schema` | Kelola collection, field, tabel, import/export YAML |
| `cms.apikey` | Kelola API key client |
| `cms.{slug}.read` | Lihat & cari entry collection |
| `cms.{slug}.write` | Tambah/ubah entry + upload media |
| `cms.{slug}.delete` | Hapus entry |

Privilege per collection dibuat otomatis dan muncul di editor Role. Super admin (`role_id = 1`) melewati semua pemeriksaan.

#### REST API

Base URL: `/api/v1`. API key dibuat di `/panel/cms/apikey` (per client).

```http
GET    /api/v1/{slug}          # list + pagination/filter/sort
GET    /api/v1/{slug}/{id}     # detail
POST   /api/v1/{slug}          # create
PUT    /api/v1/{slug}/{id}     # replace
PATCH  /api/v1/{slug}/{id}     # partial update
DELETE /api/v1/{slug}/{id}     # soft delete (force=1 untuk permanen)
POST   /api/v1/uploads         # upload media (multipart, field "file")
GET    /api/v1/openapi.json    # OpenAPI 3.0 (publik)
```

**Autentikasi** — header `X-API-Key: <key>`, `Authorization: Bearer <key>`, atau `?api_key=<key>`.

Setiap key memiliki:

- **Scope** — `read`, `write`, `delete` (bisa dipilih sebagian).
- **Collection** — semua collection atau dibatasi ke collection tertentu.
- **Expiry** — opsional; key bisa dinonaktifkan/di-regenerate kapan saja.
- Key disimpan sebagai hash SHA-256; plaintext hanya ditampilkan sekali saat generate/regenerate.

**Query parameter list:**

| Parameter | Contoh | Keterangan |
|---|---|---|
| `page`, `per_page` | `page=2&per_page=25` | Maksimal 200 per halaman |
| `q` | `q=webman` | Cari di field `searchable` |
| `sort`, `dir` | `sort=-created_at` | `-` = descending |
| `fields` | `fields=id,title` | Batasi atribut response |
| `expand` | `expand=kategori` | Relasi menjadi object |
| `include_deleted` | `include_deleted=1` | Sertakan soft-deleted |
| `filter` | `filter[status]=published` | Operator: `eq, neq, gt, gte, lt, lte, like, in, not_in, null, not_null` |

Contoh:

```bash
curl -H "X-API-Key: cms_xxxxxxxx" \
  "http://localhost:8787/api/v1/artikel?filter[status]=published&sort=-created_at&expand=kategori&per_page=5"
```

Response list:

```json
{
  "success": true,
  "data": [{ "id": 1, "title": "…", "kategori": { "id": 2, "name": "Teknologi" } }],
  "meta": { "current_page": 1, "per_page": 5, "total": 1, "last_page": 1 }
}
```

Error memakai status HTTP yang sesuai (`401`, `403`, `404`, `422`, `500`) dengan body `{"success": false, "error": "validation_error", "message": "…", "errors": {…}}`.

**OpenAPI & dokumentasi** — `GET /api/v1/openapi.json` dan halaman Swagger UI di `/panel/cms/apidoc`.

**Upload media** — endpoint `POST /api/v1/uploads` menerima `multipart/form-data` field `file`. Format yang diizinkan: JPEG, PNG, WebP, GIF, AVIF, PDF (maksimal 10 MB, dapat diubah via config). File disimpan di `public/uploads/cms/{Y}/{m}/` dengan nama acak. SVG ditolak.

#### Import / Export YAML

- Schema DB dapat diunduh sebagai YAML (`/panel/cms/export?slug=...`) untuk version control.
- YAML lama dapat diimpor lewat tombol **Import YAML** atau `POST /panel/cms/import`, lalu dikelola sebagai collection DB.
- Selama belum diimpor, schema YAML lama tetap muncul di daftar (badge **YAML**), CRUD panel tetap berjalan, tetapi API belum aktif untuk collection tersebut (set `api: true` lalu import). Key YAML `show_in_menu: false` menyembunyikan menu entry dari sidebar.

#### Tabel & Konfigurasi

Migrasi `20261202090000_create_cms_tables.php` membuat:

| Tabel | Isi |
|---|---|
| `mein_cms_collections` | Definisi collection (slug, tabel, opsi API/soft delete/timestamps) |
| `mein_cms_fields` | Definisi field + opsi JSON, relasi, showif |
| `mein_cms_api_keys` | Hash API key per client, scope, collection, expiry |

Nama tabel dapat diubah lewat `panelTable()` (`config/plugin/yllumi/sayagi/app.php` → `tables.cms_*`). Opsi CMS lain:

```php
'cms' => [
    'table_prefix'     => 'cms_',
    'api_prefix'       => '/api/v1',
    'cors_origin'      => '*',
    'upload_max_bytes' => 10 * 1024 * 1024,
],
```

> **Upgrade dari versi sebelumnya:** file `config/plugin/yllumi/sayagi/route.php` yang sudah ter-publish tidak ditimpa otomatis. Salin/merge blok route CMS dari `vendor/yllumi/sayagi/src/config/route.php`, lalu jalankan `php webman migrate sayagi`.

#### Keamanan

- DDL hanya dijalankan pada tabel ber-prefix `cms_`; tabel legacy tidak pernah diubah otomatis.
- Nama tabel collection tidak boleh bertabrakan dengan tabel panel/core.
- Upload memverifikasi MIME sebenarnya (finfo), bukan ekstensi, dan memakai nama file acak.
- Semua endpoint API di-rate-limit oleh reverse proxy bila diperlukan; API key dapat dibatasi per collection dan kedaluwarsa.

### FormBuilder

```php
use Yllumi\Sayagi\libraries\FormBuilder\FormBuilder;

$form = new FormBuilder();
$html = $form->schemaArray([
    ['name' => 'nama', 'type' => 'text', 'label' => 'Nama Lengkap'],
    ['name' => 'role', 'type' => 'select', 'label' => 'Role', 'options' => [1 => 'Admin', 2 => 'User']],
])->render($currentValues);
```

Tipe field: `text`, `number`, `email`, `textarea`, `select`, `radio`, `checkbox`, `switcher`, `date`, `color`, `image`, `mask`, `code`.

### Redis Browser & Email Sender

- **Redis Browser** di `/panel/redis` — lihat/buat/edit/hapus/rename/flush key (tipe `string`, `list`, `set`, `zset`, `hash`).
- **Email Sender** — kirim email via SMTP (konfigurasi dari settings/`.env` `mail.*`):

```php
use Yllumi\Sayagi\libraries\EmailSender;

$sender = new EmailSender();
$sender->sendEmail('user@example.com', 'Subject', '<p>Isi email</p>');

$html = EmailSender::otpTemplate('Nama User', '123456', 'Nama Aplikasi');
$sender->sendEmail('user@example.com', 'Kode OTP Anda', $html);
```

---

## Override Template Admin

View panel bisa dioverride per-file dari project tanpa mengubah file package.
Resolver `render()` / `cell()` mencari file dengan urutan prioritas:

1. **Override project** — `app/view/overrides/{plugin}/{path}.php`
2. **Plugin lokal** — `plugin/{name}/app/view/{path}.php`
3. **Package vendor** — `vendor/yllumi/sayagi/src/app/view/{path}.php`

Untuk panel admin, `{plugin}` adalah `yllumi/sayagi`.

### Contoh: override sidebar

```bash
mkdir -p app/view/overrides/yllumi/sayagi/_partials
cp vendor/yllumi/sayagi/src/app/view/_partials/sidebar.php \
   app/view/overrides/yllumi/sayagi/_partials/sidebar.php
```

Edit file hasil salinan tersebut. Selama file override ada, file itu yang dipakai;
partial lain tetap memakai versi package. Contoh menambah banner di atas menu:

```php
<div class="sidebar-menu">
    <div class="text-center px-3 mb-3">
        <img src="<?= site_url('/panel_theme/banner.png') ?>" alt="Banner" class="img-fluid rounded">
    </div>

    <ul class="menu">
        <!-- loop sidebarMenus() bawaan tetap di sini -->
    </ul>
</div>
```

### Partial & layout yang bisa dioverride

| File package | Path override |
|---|---|
| `_partials/sidebar.php` | `app/view/overrides/yllumi/sayagi/_partials/sidebar.php` |
| `_partials/header.php` | `app/view/overrides/yllumi/sayagi/_partials/header.php` |
| `_partials/footer.php` | `app/view/overrides/yllumi/sayagi/_partials/footer.php` |
| `_partials/alerts.php` | `app/view/overrides/yllumi/sayagi/_partials/alerts.php` |
| `_partials/bottommenu.php` | `app/view/overrides/yllumi/sayagi/_partials/bottommenu.php` |
| `_partials/avatar-uploader.php` | `app/view/overrides/yllumi/sayagi/_partials/avatar-uploader.php` |
| `_layouts/admin.php` | `app/view/overrides/yllumi/sayagi/_layouts/admin.php` |
| `_layouts/auth.php` | `app/view/overrides/yllumi/sayagi/_layouts/auth.php` |

### Override milik plugin

Plugin lokal maupun vendor memakai nama plugin yang sama seperti yang dipakai
saat memanggil `render()`, misalnya:

```
app/view/overrides/article/_layouts/admin.php
app/view/overrides/yllumi/package/_partials/sidebar.php
```

Bila plugin tidak menyediakan layout sendiri, layout otomatis fallback ke
`_layouts/admin.php` milik panel `yllumi/sayagi`.

### Menu vs markup

- **Isi menu** (item, urutan, label, icon, privilege) → ubah
  `config/plugin/panel/menu.yml` atau lewat UI **Development → Panel Menu**.
- **Markup/desain** (banner, class CSS, struktur sidebar) → override template
  seperti contoh di atas.

> Jangan mengedit langsung file di `vendor/yllumi/sayagi/src/app/view/`; perubahan
> akan hilang saat package di-update. Jalankan `php webman restart` setelah
> mengubah template bila OPcache aktif.

---

## Starter Page Template

| Template | Deskripsi | Isi bawaan |
|---|---|---|
| `basic` | Web desktop: router Pinecone + SSR/ISR/SPA | `home/`, `docs/`, `notfound/`, `offline/` |
| `mobile` | Aplikasi mobile Framework7: page stack, tabbar | `home/`, `books/`, `notfound/` |

Template disalin ke **`app/pages/`**; setiap folder otomatis menjadi route publik:

```
app/pages/
├── home/                 # route /
│   ├── PageController.php
│   └── template.php
├── books/                # route /books/
│   ├── PageController.php
│   └── template.php
└── books/detail/         # route /books/:id/ (via #[FrontendRoute])
    └── PageController.php
```

```php
use Yllumi\Sayagi\attributes\FrontendRoute;

#[FrontendRoute(route: '/books/', template: '/books/template')]
class PageController extends BaseController
{
    public function getData(Request $request)
    {
        $this->data = ['books' => /* ... */];
        return json($this->data);
    }
}
```

`BaseController` menangani SSR (`getIndex`), fragmen async (`getTemplate`), dan data JSON (`getData`). Route dinamis (mis. `/books/{id}`) didaftarkan eksplisit di `config/route.php`.

---

## Arsitektur

Untuk detail internal — struktur package, request lifecycle, routing, autentikasi & privilege, settings, database, dan sistem migrasi — lihat [ARCHITECTURE.md](ARCHITECTURE.md).

---

## Lisensi

MIT License. Lihat file [LICENSE](LICENSE) untuk detail.
