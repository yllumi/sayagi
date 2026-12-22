<?php

namespace Yllumi\Sayagi\app\controller\Concerns;

use Yllumi\Sayagi\libraries\AuditLogger;
use Yllumi\Sayagi\libraries\AvatarUploader;
use support\Db;
use support\Log;
use support\Request;
use Throwable;
use Webman\Http\UploadFile;

/**
 * Shared avatar handling for the self-service profile and the admin user
 * module, so both paths validate, store and clean up files the same way.
 */
trait HandlesUserAvatar
{
    /**
     * @return array{success:int,message:string,avatar?:string,avatar_url?:?string}
     */
    protected function storeUserAvatar(Request $request, object $user): array
    {
        $file = $request->file('avatar');
        if (is_array($file)) {
            $file = reset($file) ?: null;
        }

        if (! $file instanceof UploadFile) {
            return ['success' => 0, 'message' => 'Berkas avatar tidak ditemukan pada permintaan. Pilih gambar lalu unggah ulang.'];
        }

        try {
            $path = (new AvatarUploader())->store($file);
        } catch (\RuntimeException $exception) {
            return ['success' => 0, 'message' => $exception->getMessage()];
        } catch (Throwable $exception) {
            Log::error('[sayagi] avatar upload failed: ' . $exception->getMessage() . ' @ ' . $exception->getFile() . ':' . $exception->getLine());

            return ['success' => 0, 'message' => 'Avatar gagal diproses di server: ' . self::avatarExceptionMessage($exception)];
        }

        try {
            Db::table(panelTable('users'))->where('id', $user->id)->update([
                'avatar'     => $path,
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
        } catch (Throwable $exception) {
            AvatarUploader::delete($path);
            Log::error('[sayagi] avatar database update failed: ' . $exception->getMessage());

            return ['success' => 0, 'message' => self::avatarDatabaseMessage($exception)];
        }

        AvatarUploader::delete($user->avatar);

        if ((int) $user->id === $this->sessionUserId($request)) {
            $this->refreshUserSession($request, ['avatar' => $path]);
        }

        AuditLogger::record('user.avatar_updated', [
            'subject_type' => 'user',
            'subject_id'   => (int) $user->id,
            'request'      => $request,
            'metadata'     => ['avatar' => $path],
        ]);

        return [
            'success'    => 1,
            'message'    => 'Avatar berhasil diperbarui.',
            'avatar'     => $path,
            'avatar_url' => AvatarUploader::url($path),
        ];
    }

    /**
     * @return array{success:int,message:string}
     */
    protected function removeUserAvatar(Request $request, object $user): array
    {
        try {
            Db::table(panelTable('users'))->where('id', $user->id)->update([
                'avatar'     => null,
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
        } catch (Throwable $exception) {
            Log::error('[sayagi] avatar database delete failed: ' . $exception->getMessage());

            return ['success' => 0, 'message' => self::avatarDatabaseMessage($exception)];
        }

        AvatarUploader::delete($user->avatar);

        if ((int) $user->id === $this->sessionUserId($request)) {
            $this->refreshUserSession($request, ['avatar' => null]);
        }

        AuditLogger::record('user.avatar_deleted', [
            'subject_type' => 'user',
            'subject_id'   => (int) $user->id,
            'request'      => $request,
        ]);

        return ['success' => 1, 'message' => 'Avatar dihapus.'];
    }

    /**
     * Surface the underlying reason so the admin is not left with a generic
     * "upload failed" message when the host is misconfigured.
     */
    private static function avatarExceptionMessage(Throwable $exception): string
    {
        $detail = trim($exception->getMessage());

        return ($detail !== '' ? $detail : 'penyebab tidak diketahui') . ' (detail lengkap ada di log server).';
    }

    private static function avatarDatabaseMessage(Throwable $exception): string
    {
        $message = $exception->getMessage();
        $looksLikeMissingColumn = stripos($message, 'avatar') !== false
            && (stripos($message, 'column') !== false
                || stripos($message, 'unknown') !== false
                || stripos($message, 'no such') !== false);

        if ($looksLikeMissingColumn) {
            return 'Avatar gagal disimpan: kolom `avatar` belum ada pada tabel user. Jalankan `php webman migrate sayagi` lalu coba lagi.';
        }

        return 'Avatar gagal disimpan ke database: ' . ($message !== '' ? $message : 'kesalahan tidak diketahui') . ' (detail lengkap ada di log server).';
    }

    /**
     * @return array<string, mixed>
     */
    protected function sessionUser(Request $request): array
    {
        return (array) $request->session()->get('user', []);
    }

    protected function sessionUserId(Request $request): int
    {
        return (int) ($this->sessionUser($request)['user_id'] ?? 0);
    }

    /**
     * @param array<string, mixed> $changes
     */
    protected function refreshUserSession(Request $request, array $changes): void
    {
        $user = $this->sessionUser($request);
        if ($user === []) {
            return;
        }

        $request->session()->set('user', array_merge($user, $changes));
    }
}
