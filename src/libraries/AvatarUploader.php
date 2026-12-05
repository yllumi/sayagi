<?php

namespace Yllumi\Sayagi\libraries;

use Webman\Http\UploadFile;

/**
 * Stores user avatars as square WebP files under public/uploads/avatars.
 *
 * Every upload is re-encoded through GD, which strips EXIF metadata and any
 * embedded payload. The public path stored in the users table's `avatar`
 * column is the relative URL consumed directly by `<img src>`.
 */
final class AvatarUploader
{
    public const MAX_BYTES = 3 * 1024 * 1024;

    public const MAX_DIMENSION = 512;

    /** Largest source image accepted, so GD memory use stays bounded. */
    private const MAX_SOURCE_DIMENSION = 10000;

    private const MAX_SOURCE_PIXELS = 40_000_000;

    private const ALLOWED_MIME = ['image/jpeg', 'image/png', 'image/webp', 'image/avif'];

    private const QUALITY = 85;

    private const PATH_PATTERN = '~^/uploads/avatars/[A-Za-z0-9/_.-]+$~';

    /**
     * Validate, crop to a square and store the avatar.
     *
     * Every failure is reported with a message that names the actual cause,
     * because the panel shows it to the admin as-is.
     *
     * @return string Relative public path, e.g. /uploads/avatars/2026/11/abc.webp
     */
    public function store(UploadFile $file): string
    {
        $this->assertGdAvailable();

        if (! $file->isValid()) {
            throw new \RuntimeException(self::uploadErrorMessage($file->getUploadErrorCode()), 422);
        }

        $size = (int) $file->getSize();
        if ($size <= 0) {
            throw new \RuntimeException('Berkas avatar kosong atau tidak dapat dibaca dari folder sementara server.', 422);
        }
        if ($size > self::MAX_BYTES) {
            throw new \RuntimeException(
                'Ukuran avatar maksimal 3 MB, berkas yang diunggah ' . self::formatBytes($size) . '.',
                422
            );
        }

        $source = $file->getPathname();
        if (! is_file($source) || ! is_readable($source)) {
            throw new \RuntimeException('Berkas avatar tidak ditemukan di folder sementara server. Silakan unggah ulang.', 422);
        }

        $mime = $this->detectMime($source);
        if ($mime === null) {
            throw new \RuntimeException(
                'Server tidak dapat mendeteksi tipe berkas avatar. Aktifkan ekstensi PHP fileinfo (atau mime_content_type) lalu coba lagi.',
                500
            );
        }
        if (! in_array($mime, self::ALLOWED_MIME, true)) {
            throw new \RuntimeException(
                'Format avatar harus JPG, PNG, WebP, atau AVIF; berkas terdeteksi sebagai ' . $mime . '.',
                422
            );
        }

        $info = @getimagesize($source);
        if ($info === false) {
            throw new \RuntimeException(
                'Isi berkas bukan gambar yang valid atau format ' . strtoupper($mime) . ' tidak didukung GD di server ini. Gunakan JPG, PNG, atau WebP.',
                422
            );
        }

        [$width, $height] = $info;
        if ($width > self::MAX_SOURCE_DIMENSION || $height > self::MAX_SOURCE_DIMENSION || ($width * $height) > self::MAX_SOURCE_PIXELS) {
            throw new \RuntimeException(
                sprintf(
                    'Dimensi gambar terlalu besar (%d×%d px). Maksimal %d px per sisi dan %d megapiksel.',
                    $width,
                    $height,
                    self::MAX_SOURCE_DIMENSION,
                    (int) (self::MAX_SOURCE_PIXELS / 1_000_000)
                ),
                422
            );
        }

        $contents = @file_get_contents($source);
        if ($contents === false) {
            throw new \RuntimeException('Berkas avatar gagal dibaca dari folder sementara server. Silakan unggah ulang.', 422);
        }

        $image = @imagecreatefromstring($contents);
        if ($image === false) {
            throw new \RuntimeException(
                'Gambar tidak dapat diproses GD. Format ' . strtoupper($mime) . ' mungkin tidak didukung build GD server ini; coba JPG, PNG, atau WebP.',
                422
            );
        }

        try {
            if (function_exists('imagepalettetotruecolor') && ! imageistruecolor($image)) {
                imagepalettetotruecolor($image);
            }

            $image = $this->applyExifOrientation($image, $source);
            $image = $this->squareCrop($image, self::MAX_DIMENSION);

            $relativeDir = '/uploads/avatars/' . date('Y/m');
            $absoluteDir = public_path($relativeDir);
            if (! is_dir($absoluteDir) && ! @mkdir($absoluteDir, 0755, true) && ! is_dir($absoluteDir)) {
                throw new \RuntimeException(
                    'Folder avatar tidak dapat dibuat: public' . $relativeDir . '. Pastikan folder public/uploads dapat ditulis oleh user server.',
                    500
                );
            }
            if (! is_writable($absoluteDir)) {
                throw new \RuntimeException(
                    'Folder avatar tidak dapat ditulis: public' . $relativeDir . '. Periksa permission (0755) dan pemilik folder tersebut.',
                    500
                );
            }

            [$relativePath, $written] = $this->writeImage($image, $absoluteDir, $relativeDir);
            if (! $written) {
                throw new \RuntimeException(
                    'Avatar gagal disimpan ke public' . $relativeDir . '. Pastikan ekstensi GD mendukung WebP/JPEG dan folder dapat ditulis.',
                    500
                );
            }

            return $relativePath;
        } finally {
            imagedestroy($image);
            @unlink($source);
        }
    }

    /**
     * Only paths produced by this uploader may be passed back to delete().
     */
    public static function sanitizePath(?string $path): ?string
    {
        $path = trim((string) $path);

        if ($path === '' || str_contains($path, '..')) {
            return null;
        }

        return preg_match(self::PATH_PATTERN, $path) ? $path : null;
    }

    public static function delete(?string $path): bool
    {
        $path = self::sanitizePath($path);
        if ($path === null) {
            return false;
        }

        $root = realpath(public_path('/uploads/avatars'));
        $full = realpath(public_path($path));

        if ($root === false || $full === false || ! str_starts_with($full, $root . DIRECTORY_SEPARATOR)) {
            return false;
        }

        return @unlink($full);
    }

    /**
     * Absolute URL for a stored avatar path.
     */
    public static function url(?string $path): ?string
    {
        $path = self::sanitizePath($path);

        return $path !== null ? site_url($path) : null;
    }

    private function detectMime(string $path): ?string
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

        if (function_exists('mime_content_type')) {
            $mime = (string) @mime_content_type($path);

            return $mime !== '' ? $mime : null;
        }

        return null;
    }

    /**
     * Fail fast with a clear message instead of a generic 500 when the host
     * ships PHP without GD or with a GD build missing image functions.
     */
    private function assertGdAvailable(): void
    {
        if (! extension_loaded('gd')) {
            throw new \RuntimeException(
                'Ekstensi PHP GD tidak aktif di server, sehingga avatar tidak dapat diproses. Aktifkan ekstensi GD lalu coba lagi.',
                500
            );
        }

        foreach (['imagecreatefromstring', 'imagecreatetruecolor', 'imagecopyresampled', 'imagesx', 'imagesy'] as $function) {
            if (! function_exists($function)) {
                throw new \RuntimeException(
                    'Fungsi GD ' . $function . '() tidak tersedia di server. Periksa instalasi ekstensi GD.',
                    500
                );
            }
        }
    }

    private static function uploadErrorMessage(?int $code): string
    {
        return match ($code) {
            UPLOAD_ERR_INI_SIZE,
            UPLOAD_ERR_FORM_SIZE => 'Ukuran berkas melebihi batas upload server. Perkecil gambar lalu coba lagi.',
            UPLOAD_ERR_PARTIAL => 'Berkas hanya terunggah sebagian. Silakan unggah ulang.',
            UPLOAD_ERR_NO_FILE => 'Tidak ada berkas yang dikirim. Pilih gambar terlebih dahulu.',
            UPLOAD_ERR_NO_TMP_DIR => 'Folder sementara untuk upload tidak tersedia di server (upload_tmp_dir / sys_temp_dir). Hubungi administrator.',
            UPLOAD_ERR_CANT_WRITE => 'Server gagal menulis berkas sementara. Periksa permission folder temp server.',
            UPLOAD_ERR_EXTENSION => 'Upload dihentikan oleh ekstensi PHP di server.',
            default => 'Berkas avatar gagal diunggah ke folder sementara server (kode ' . var_export($code, true) . ').',
        };
    }

    private static function formatBytes(int $bytes): string
    {
        if ($bytes < 1024) {
            return $bytes . ' B';
        }
        if ($bytes < 1024 * 1024) {
            return round($bytes / 1024) . ' KB';
        }

        return round($bytes / (1024 * 1024), 1) . ' MB';
    }

    /**
     * Store as WebP, falling back to JPEG when the GD build has no WebP coders.
     *
     * @return array{0: string, 1: bool} [relative path, success]
     */
    private function writeImage(\GdImage $image, string $absoluteDir, string $relativeDir): array
    {
        $name = bin2hex(random_bytes(10));

        if (function_exists('imagewebp')) {
            $file = $absoluteDir . '/' . $name . '.webp';
            if (@imagewebp($image, $file, self::QUALITY)) {
                return [$relativeDir . '/' . $name . '.webp', true];
            }
        }

        $file = $absoluteDir . '/' . $name . '.jpg';
        if (function_exists('imagejpeg') && @imagejpeg($image, $file, 90)) {
            return [$relativeDir . '/' . $name . '.jpg', true];
        }

        return [$relativeDir . '/' . $name . '.webp', false];
    }

    private function applyExifOrientation(\GdImage $image, string $path): \GdImage
    {
        if (! function_exists('exif_read_data')) {
            return $image;
        }

        $exif     = @exif_read_data($path);
        $rotation = match ((int) ($exif['Orientation'] ?? 0)) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };

        if ($rotation === 0) {
            return $image;
        }

        $rotated = imagerotate($image, $rotation, 0);
        if ($rotated === false) {
            return $image;
        }

        imagedestroy($image);

        return $rotated;
    }

    private function squareCrop(\GdImage $source, int $maxDimension): \GdImage
    {
        $width  = imagesx($source);
        $height = imagesy($source);

        $side = min($width, $height, $maxDimension);
        $srcX = (int) (($width - $side) / 2);
        $srcY = (int) (($height - $side) / 2);

        $target = imagecreatetruecolor($side, $side);
        if ($target === false) {
            throw new \RuntimeException('Gagal membuat kanvas avatar di server (GD kehabisan memori). Coba gambar berukuran lebih kecil.', 500);
        }

        imagealphablending($target, false);
        imagesavealpha($target, true);
        if (! imagecopyresampled($target, $source, 0, 0, $srcX, $srcY, $side, $side, $side, $side)) {
            imagedestroy($target);
            throw new \RuntimeException('Gagal melakukan crop avatar di server. Coba gambar lain.', 500);
        }

        imagedestroy($source);

        return $target;
    }
}
