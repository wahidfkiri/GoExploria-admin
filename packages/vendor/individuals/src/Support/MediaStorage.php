<?php

namespace Vendor\Individuals\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Enregistrement des fichiers envoyés par un particulier.
 *
 * - Noms de fichiers générés (jamais le nom fourni), dossier par utilisateur.
 * - Les images sont ré-encodées (Intervention + GD) : cela supprime les
 *   métadonnées EXIF (position GPS) et tout contenu caché après l'image.
 *   Sans GD, l'original — déjà validé par les règles image/mimes — est gardé.
 * - Extension déduite du type MIME détecté, pas du nom du fichier.
 */
class MediaStorage
{
    private const IMAGE_EXT = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
    private const VIDEO_EXT = ['video/mp4' => 'mp4', 'video/webm' => 'webm', 'video/quicktime' => 'mov'];

    public static function disk(): \Illuminate\Contracts\Filesystem\Filesystem
    {
        return Storage::disk(config('individuals.disk', 'public'));
    }

    /**
     * @return array{path:string, size:int, mime:string, ext:string, width:?int, height:?int}
     */
    public static function storeImage(UploadedFile $file, int $userId, string $folder, int $maxSide = 2400): array
    {
        $mime = $file->getMimeType() ?: 'application/octet-stream';
        $dir = "individuals/{$userId}/{$folder}";

        if (class_exists(\Intervention\Image\ImageManager::class) && extension_loaded('gd')) {
            try {
                $manager = \Intervention\Image\ImageManager::gd();
                $image = $manager->read($file->getRealPath());
                $image->scaleDown(width: $maxSide, height: $maxSide);

                $ext = $mime === 'image/png' ? 'png' : 'webp';
                $encoded = $ext === 'png' ? $image->toPng() : $image->toWebp(82);
                $path = $dir . '/' . Str::uuid() . '.' . $ext;
                self::disk()->put($path, (string) $encoded);

                return [
                    'path' => $path,
                    'size' => strlen((string) $encoded),
                    'mime' => $ext === 'png' ? 'image/png' : 'image/webp',
                    'ext' => $ext,
                    'width' => $image->width(),
                    'height' => $image->height(),
                ];
            } catch (\Throwable $e) {
                Log::warning('individuals: ré-encodage image impossible, original conservé', ['error' => $e->getMessage()]);
            }
        }

        $ext = self::IMAGE_EXT[$mime] ?? 'jpg';
        $path = self::disk()->putFileAs($dir, $file, Str::uuid() . '.' . $ext);
        $dims = @getimagesize($file->getRealPath()) ?: [null, null];

        return ['path' => $path, 'size' => (int) $file->getSize(), 'mime' => $mime, 'ext' => $ext, 'width' => $dims[0], 'height' => $dims[1]];
    }

    /** @return array{path:string, size:int, mime:string, ext:string} */
    public static function storeVideo(UploadedFile $file, int $userId): array
    {
        $mime = $file->getMimeType() ?: 'video/mp4';
        $ext = self::VIDEO_EXT[$mime] ?? 'mp4';
        $path = self::disk()->putFileAs("individuals/{$userId}/videos", $file, Str::uuid() . '.' . $ext);

        return ['path' => $path, 'size' => (int) $file->getSize(), 'mime' => $mime, 'ext' => $ext];
    }

    public static function delete(?string $path): void
    {
        if ($path && ! preg_match('#^https?://#i', $path) && str_starts_with($path, 'individuals/')) {
            self::disk()->delete($path);
        }
    }

    public static function deleteUserFolder(int $userId): void
    {
        self::disk()->deleteDirectory("individuals/{$userId}");
    }
}
