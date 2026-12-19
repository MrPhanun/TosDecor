<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Image uploads (product photos, banners, logo, review and return photos). Only real images are accepted, stored
 * under a random name. The browser already shrinks photos to 1000 px; when PHP's GD extension is on, the server
 * also resizes anything larger and re-compresses it, so images sent by other clients are kept small too.
 */
class UploadController extends Controller
{
    public const MAX_SIDE = 1000;

    public function store(Request $request): JsonResponse
    {
        $request->validate(['file' => 'required|file|max:4096|mimes:jpg,jpeg,png,webp,gif|dimensions:max_width=6000,max_height=6000']);
        $file = $request->file('file');
        $ext = $file->guessExtension();
        $name = now()->format('Ym').'/'.Str::random(24);
        $resized = $ext === 'gif' ? null : self::shrink($file->getRealPath(), $ext);

        if ($resized) {
            [$bytes, $ext] = $resized;
            Storage::disk('uploads')->put("{$name}.{$ext}", $bytes);
        } else {
            Storage::disk('uploads')->putFileAs(dirname($name), $file, basename($name).".{$ext}");
        }

        return response()->json(['path' => "/uploads/{$name}.{$ext}", 'name' => $file->getClientOriginalName()], 201);
    }

    /** [bytes, extension] of a smaller copy, or null when GD is missing or the image is already small enough */
    public static function shrink(string $path, string $ext): ?array
    {
        if (! function_exists('imagecreatefromstring') || ! ($info = @getimagesize($path))) {
            return null;
        }
        [$w, $h] = $info;
        $scale = min(1, self::MAX_SIDE / max($w, $h));
        if ($scale === 1 && filesize($path) < 400 * 1024) {
            return null;
        }
        $src = @imagecreatefromstring((string) file_get_contents($path));
        if (! $src) {
            return null;
        }
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));
        $dst = imagecreatetruecolor($nw, $nh);
        $keepAlpha = $ext !== 'jpg' && $ext !== 'jpeg';
        if ($keepAlpha) {
            imagealphablending($dst, false);
            imagesavealpha($dst, true);
        }
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
        ob_start();
        if ($keepAlpha && function_exists('imagewebp')) {
            imagewebp($dst, null, 85);
            $out = 'webp';
        } elseif ($keepAlpha) {
            imagepng($dst, null, 8);
            $out = 'png';
        } else {
            imagejpeg($dst, null, 85);
            $out = 'jpg';
        }
        $bytes = (string) ob_get_clean();
        imagedestroy($src);
        imagedestroy($dst);

        // a re-compressed copy that is not smaller (and not resized) is pointless
        return $bytes !== '' && ($scale < 1 || strlen($bytes) < filesize($path)) ? [$bytes, $out] : null;
    }
}
