<?php

namespace App\Support;

use App\Exceptions\StorageException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class SupabaseStorage
{
    public static function upload(UploadedFile $file, string $folder): string
    {
        $disk = config('filesystems.disks.supabase', []);

        $url = rtrim((string) ($disk['url'] ?? ''), '/');
        $key = (string) ($disk['key'] ?? '');
        $bucket = (string) ($disk['bucket'] ?? 'pawonsync');

        if ($url === '' || $key === '' || $bucket === '') {
            return self::simpanLokal($file, $folder);
        }

        $contents = @file_get_contents($file->getRealPath());

        if ($contents === false) {
            throw new StorageException('Foto tidak bisa dibaca. Coba unggah ulang.');
        }

        $path = $folder.'/'.Str::uuid().'.'.$file->getClientOriginalExtension();

        try {
            $response = Http::withToken($key)
                ->withHeaders(['x-upsert' => 'true'])
                ->timeout(30)
                ->attach('file', $contents, $path, [
                    'Content-Type' => $file->getMimeType() ?? 'application/octet-stream',
                ])
                ->post("{$url}/storage/v1/object/{$bucket}/{$path}");
        } catch (ConnectionException $exception) {
            report($exception);

            throw new StorageException('Tidak dapat terhubung ke penyimpanan foto. Periksa koneksi lalu coba lagi.');
        }

        if ($response->failed()) {
            report(new RuntimeException(
                'Supabase Storage upload gagal: HTTP '.$response->status().' '.$response->body()
            ));

            throw new StorageException(
                'Gagal mengunggah foto ke penyimpanan (HTTP '.$response->status().'). Periksa bucket dan kunci Supabase lalu coba lagi.'
            );
        }

        return "{$url}/storage/v1/object/public/{$bucket}/{$path}";
    }

    private static function simpanLokal(UploadedFile $file, string $folder): string
    {
        $path = $file->store($folder, 'public');

        if ($path === false) {
            throw new StorageException('Gagal menyimpan foto.');
        }

        return Storage::disk('public')->url($path);
    }
}
