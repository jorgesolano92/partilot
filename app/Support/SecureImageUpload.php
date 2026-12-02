<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use InvalidArgumentException;

final class SecureImageUpload
{
    public const MAX_KB = 10240; // 10 MB: fondos PNG de imprenta suelen superar 2 MB

    public const LOGO_MAX_KB = 10240; // Acepta hasta 10 MB en entrada y lo optimiza a < 1 MB
    public const LOGO_MAX_DIMENSION = 800;
    public const LOGO_TARGET_BYTES = 900000; // ~880 KB (< 1 MB)

  /** @var list<string> */
    public const ALLOWED_MIMES = [
        'image/jpeg',
        'image/png',
        'image/gif',
        'image/webp',
    ];

  /** @var list<string> */
    public const ALLOWED_EXTENSIONS = [
        'jpg',
        'jpeg',
        'png',
        'gif',
        'webp',
    ];

    /**
     * @return array<string, list<string>>
     */
    public static function rules(string $field = 'image', bool $required = false): array
    {
        return [
            $field => [
                $required ? 'required' : 'nullable',
                'image',
                'mimes:jpeg,png,jpg,gif,webp',
                'max:'.self::MAX_KB,
            ],
        ];
    }

    /**
     * Reglas de validación para logotipos (se optimizan automáticamente a < 1 MB al guardar).
     *
     * @return array<string, list<string>>
     */
    public static function logoRules(string $field = 'image', bool $required = false): array
    {
        return [
            $field => [
                $required ? 'required' : 'nullable',
                'image',
                'mimes:jpeg,png,jpg,gif,webp',
                'max:'.self::LOGO_MAX_KB,
            ],
        ];
    }

    /**
     * Optimiza y redimensiona un logotipo para que pese menos de 1 MB (máx. 800x800 px),
     * manteniendo separado este flujo de los fondos de participaciones de imprenta.
     */
    public static function storeOptimizedLogo(UploadedFile $file, string $publicSubdir): string
    {
        $mime = (string) $file->getMimeType();
        if (! in_array($mime, self::ALLOWED_MIMES, true)) {
            throw new InvalidArgumentException('Tipo de archivo no permitido.');
        }

        $extension = strtolower((string) ($file->guessExtension() ?? ''));
        if (! in_array($extension, self::ALLOWED_EXTENSIONS, true)) {
            throw new InvalidArgumentException('Extensión no permitida.');
        }

        $destination = public_path($publicSubdir);
        if (! is_dir($destination)) {
            mkdir($destination, 0755, true);
        }

        $sourcePath = $file->getRealPath();
        if (! $sourcePath || ! function_exists('imagecreatetruecolor')) {
            return self::store($file, $publicSubdir);
        }

        $src = match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($sourcePath),
            'image/png' => @imagecreatefrompng($sourcePath),
            'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($sourcePath) : false,
            'image/gif' => @imagecreatefromgif($sourcePath),
            default => false,
        };

        if (! $src) {
            return self::store($file, $publicSubdir);
        }

        $origW = imagesx($src);
        $origH = imagesy($src);
        $maxDim = self::LOGO_MAX_DIMENSION;

        $scale = 1.0;
        if ($origW > $maxDim || $origH > $maxDim) {
            $scale = min($maxDim / max(1, $origW), $maxDim / max(1, $origH));
        }

        $targetW = max(1, (int) round($origW * $scale));
        $targetH = max(1, (int) round($origH * $scale));

        $dst = imagecreatetruecolor($targetW, $targetH);
        $preserveAlpha = in_array($mime, ['image/png', 'image/webp', 'image/gif'], true);
        if ($preserveAlpha) {
            imagealphablending($dst, false);
            imagesavealpha($dst, true);
            $transparent = imagecolorallocatealpha($dst, 0, 0, 0, 127);
            imagefilledrectangle($dst, 0, 0, $targetW, $targetH, $transparent);
        }
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $targetW, $targetH, $origW, $origH);
        unset($src);

        $baseName = pathinfo($file->hashName(), PATHINFO_FILENAME);

        // Si es PNG/WebP/GIF intentamos primero WebP/PNG optimizado; si es JPEG, calidad progresiva.
        if ($mime === 'image/png') {
            $outExt = 'png';
            $outPath = $destination . DIRECTORY_SEPARATOR . $baseName . '.' . $outExt;
            imagepng($dst, $outPath, 9);
            if (filesize($outPath) > self::LOGO_TARGET_BYTES && function_exists('imagewebp')) {
                @unlink($outPath);
                $outExt = 'webp';
                $outPath = $destination . DIRECTORY_SEPARATOR . $baseName . '.' . $outExt;
                foreach ([85, 75, 65, 50] as $q) {
                    imagewebp($dst, $outPath, $q);
                    if (filesize($outPath) <= self::LOGO_TARGET_BYTES) {
                        break;
                    }
                }
            }
        } elseif ($mime === 'image/webp' && function_exists('imagewebp')) {
            $outExt = 'webp';
            $outPath = $destination . DIRECTORY_SEPARATOR . $baseName . '.' . $outExt;
            foreach ([85, 75, 65, 50] as $q) {
                imagewebp($dst, $outPath, $q);
                if (filesize($outPath) <= self::LOGO_TARGET_BYTES) {
                    break;
                }
            }
        } else {
            $outExt = 'jpg';
            $outPath = $destination . DIRECTORY_SEPARATOR . $baseName . '.' . $outExt;
            foreach ([85, 75, 65, 55] as $q) {
                imagejpeg($dst, $outPath, $q);
                if (filesize($outPath) <= self::LOGO_TARGET_BYTES) {
                    break;
                }
            }
        }

        unset($dst);

        return $baseName . '.' . $outExt;
    }

    public static function store(UploadedFile $file, string $publicSubdir): string
    {
        $mime = (string) $file->getMimeType();
        if (! in_array($mime, self::ALLOWED_MIMES, true)) {
            throw new InvalidArgumentException('Tipo de archivo no permitido.');
        }

        $extension = strtolower((string) ($file->guessExtension() ?? ''));
        if (! in_array($extension, self::ALLOWED_EXTENSIONS, true)) {
            throw new InvalidArgumentException('Extensión no permitida.');
        }

        $destination = public_path($publicSubdir);
        if (! is_dir($destination)) {
            mkdir($destination, 0755, true);
        }

        $filename = $file->hashName();
        $file->move($destination, $filename);

        return $filename;
    }
}
