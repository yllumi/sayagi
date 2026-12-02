<div class="content">
    <?php $baseApiUrl = preg_replace('~/openapi\.json$~', '', (string) $specUrl); ?>

    <div class="page-heading mb-3">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <nav aria-label="breadcrumb">
                    <ol class="breadcrumb mb-1">
                        <li class="breadcrumb-item"><a href="<?= site_url('/panel/cms') ?>">Headless CMS</a></li>
                        <li class="breadcrumb-item active">API Docs</li>
                    </ol>
                </nav>
                <h3 class="mb-0">Dokumentasi REST API</h3>
            </div>
            <div class="d-flex gap-2">
                <a href="<?= site_url('/panel/cms/apikey') ?>" class="btn btn-outline-secondary btn-sm">
                    <i class="bi bi-key me-1"></i>API Keys
                </a>
                <a href="<?= site_url('/api/v1/openapi.json') ?>" target="_blank" class="btn btn-outline-secondary btn-sm">
                    <i class="bi bi-filetype-json me-1"></i>OpenAPI JSON
                </a>
            </div>
        </div>
    </div>

    <div class="page-content">
        <div class="card mb-3">
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-5">
                        <label class="form-label fw-semibold">Base URL</label>
                        <input type="text" class="form-control font-monospace" readonly
                            value="<?= htmlspecialchars($specUrl) ?>" onclick="this.select()">
                    </div>
                    <div class="col-md-7">
                        <label class="form-label fw-semibold">Contoh request</label>
                        <pre class="bg-light border rounded p-2 mb-0" style="font-size:12px"><code>curl -H "X-API-Key: cms_xxxxxxxx" \
  "<?= htmlspecialchars($baseApiUrl) ?>/articles?page=1&amp;per_page=10&amp;sort=-created_at"</code></pre>
                    </div>
                </div>
                <div class="mt-3 small text-muted">
                    Autentikasi: header <code>X-API-Key</code>, <code>Authorization: Bearer &lt;key&gt;</code>,
                    atau query <code>?api_key=</code>. Key dibuat di halaman
                    <a href="<?= site_url('/panel/cms/apikey') ?>">API Keys</a>.
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-body">
                <div id="swagger-ui"></div>
            </div>
        </div>
    </div>

    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/swagger-ui-dist@5/swagger-ui.css">
    <script src="https://cdn.jsdelivr.net/npm/swagger-ui-dist@5/swagger-ui-bundle.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/swagger-ui-dist@5/swagger-ui-standalone-preset.js"></script>
    <script>
        window.addEventListener('load', function () {
            if (typeof SwaggerUIBundle === 'undefined') return;

            SwaggerUIBundle({
                url: <?= json_encode($specUrl) ?>,
                dom_id: '#swagger-ui',
                deepLinking: true,
                docExpansion: 'list',
                defaultModelsExpandDepth: 1,
                presets: [
                    SwaggerUIBundle.presets.apis,
                    SwaggerUIStandalonePreset
                ],
                layout: 'BaseLayout',
            });
        });
    </script>
</div>
