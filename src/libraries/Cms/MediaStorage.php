<?php

declare(strict_types=1);

namespace Yllumi\Sayagi\libraries\Cms;

use Webman\Http\UploadFile;

/**
 * Validates and stores CMS media uploads under public/uploads/cms.
 *
 * Only raster images and PDFs are accepted; SVG is rejected because it can
 * carry executable content when served from the same origin.
 */
final class MediaStorage
{
    private const ALLOWED_MIME = [
        'image/jpeg'      => '.jpg',
        'image/png'       => '.png',
        'image/webp'      => '.webp',
        'image/gif'       => '.gif',
        'image/avif'      => '.avif',
        'application/pdf' => '.pdf',
    ];

    public function __construct(private int $maxBytes = 10 * 1024 * 1024)
    {
        if ($this->maxBytes <= 0) {
            $this->maxBytes = 10 * 1024 * 1024;
        }
    }

    /**
     * @return array{url:string,path:string,mime:string,size:int,name:string}
     */
    public function store(UploadFile $file): array
    {
        if (!$file->isValid()) {
            throw new CmsValidationException('Berkas gagal diunggah.', ['file' => 'Berkas gagal diunggah.']);
        }

        $size = (int) $file->getSize();
        if ($size <= 0 || $size > $this->maxBytes) {
            throw new CmsValidationException(
                'Ukuran berkas maksimal ' . round($this->maxBytes / 1024 / 1024, 1) . ' MB.',
                ['file' => 'Ukuran berkas melebihi batas.']
            );
        }

        $mime = $this->detectMime($file->getPathname());
        if (!isset(self::ALLOWED_MIME[$mime])) {
            throw new CmsValidationException('Tipe berkas tidak diizinkan.', ['file' => 'Tipe berkas tidak diizinkan.']);
        }

        if ($mime === 'application/pdf') {
            $handle = fopen($file->getPathname(), 'rb');
            $header = $handle ? (string) fread($handle, 5) : '';
            if ($handle) {
                fclose($handle);
            }
            if (strncmp($header, '%PDF-', 5) !== 0) {
                throw new CmsValidationException('Berkas PDF tidak valid.', ['file' => 'Berkas PDF tidak valid.']);
            }
        } elseif (@getimagesize($file->getPathname()) === false) {
            throw new CmsValidationException('Berkas gambar tidak valid.', ['file' => 'Berkas gambar tidak valid.']);
        }

        $relativeDir = '/uploads/cms/' . date('Y/m');
        $absoluteDir = public_path($relativeDir);
        $name        = bin2hex(random_bytes(12)) . self::ALLOWED_MIME[$mime];

        $file->move($absoluteDir . '/' . $name);

        $path = $relativeDir . '/' . $name;

        return [
            'url'  => site_url($path),
            'path' => $path,
            'mime' => $mime,
            'size' => $size,
            'name' => (string) $file->getUploadName(),
        ];
    }

    private function detectMime(string $path): string
    {
        if (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo !== false) {
                $mime = (string) finfo_file($finfo, $path);
                finfo_close($finfo);
                if ($mime !== '') {
                    return $mime;
                }
            }
        }

        return (string) mime_content_type($path);
    }
}
