<?php

namespace Webgiciel2\AppUploadsBundle\Service;

use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\String\Slugger\SluggerInterface;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Maestroerror\HeicToJpg;

class AppUploads
{
    private Filesystem $filesystem;
    private string $projectDir;
    private string $publicDir;
    private string $uploadBasePath;      // ex: /docs/upload
    private int $maxPixelsOrdi = 1920;
    private int $maxPixelsIpad = 1024;
    private int $maxPixelsTel = 640;

    public function __construct(
        string $projectDir,
        string $publicDir = 'public',
        string $uploadBasePath = '/docs/upload',
        array $sizes = [] // optionnel : override tailles
    ) {
        $this->projectDir = rtrim($projectDir, '/');
        $this->publicDir = $publicDir;
        $this->uploadBasePath = $uploadBasePath;
        $this->filesystem = new Filesystem();

        if (!empty($sizes)) {
            $this->maxPixelsOrdi = $sizes['ordi'] ?? $this->maxPixelsOrdi;
            $this->maxPixelsIpad = $sizes['ipad'] ?? $this->maxPixelsIpad;
            $this->maxPixelsTel = $sizes['tel'] ?? $this->maxPixelsTel;
        }
    }

    /**
     * Traite un upload d'image : conversion WebP, redimensionnement en 3 tailles, gestion HEIC
     * @return array [$mainUrl, $resizedUrls] où $resizedUrls = ['ordi_' => url, 'ipad_' => url, 'port_' => url]
     */
    public function traitementImageUpload(UploadedFile $file, SluggerInterface $slugger): array
    {
        $uploadDir = $this->getDailyUploadDir();
        $this->filesystem->mkdir($uploadDir);

        $mimeType = $file->getMimeType() ?? 'application/octet-stream';
        $originalFilename = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
        $safeFilename = $slugger->slug($originalFilename);
        $dateUpload = date('YmdHis');
        $uniqueId = uniqid();

        // Gestion spécifique GIF : pas de conversion WebP
        if ($mimeType === 'image/gif') {
            $newFilename = $dateUpload . '-' . $safeFilename . '-' . $uniqueId . '.gif';
            $file->move($uploadDir, $newFilename);
            $publicUrl = $this->uploadBasePath . '/' . date('Y/m/d') . '/' . $newFilename;
            return [$publicUrl, []];
        }

        // Chargement de l'image via GD
        $tempPath = $file->getPathname();
        $image = $this->createImageFromFile($tempPath, $mimeType);

        if (!$image) {
            throw new BadRequestHttpException('Impossible de traiter l\'image (format non supporté ou corrompue).');
        }

        // Correction orientation EXIF (si fonction disponible)
        if (function_exists('exif_read_data') && in_array($mimeType, ['image/jpeg', 'image/heic'])) {
            $this->correctImageOrientation($tempPath, $image);
        }

        // Nom de base pour WebP
        $baseFilename = $dateUpload . '-' . $safeFilename . '-' . $uniqueId . '.webp';

        // Génère les 3 versions redimensionnées
        $resizedUrls = $this->generateResizedVersions($image, $uploadDir, $baseFilename);

        // Sauvegarde version "originale" en WebP ? (optionnel, ici on ne garde que les redimensionnées)
        // imagewebp($image, $uploadDir . '/' . $baseFilename, 90);

        imagedestroy($image);

        // URL principale : on retourne celle "ordi" comme principale
        $mainUrl = $resizedUrls['ordi_'] ?? $resizedUrls[array_key_first($resizedUrls)] ?? '';

        return [$mainUrl, $resizedUrls];
    }

    private function getDailyUploadDir(): string
    {
        return $this->projectDir . '/' . $this->publicDir . $this->uploadBasePath . '/' . date('Y/m/d');
    }

    private function createImageFromFile(string $path, string $mimeType): ?\GdImage
    {
        return match (true) {
            str_starts_with($mimeType, 'image/heic') => $this->convertHeicToGd($path),
            $mimeType === 'image/jpeg' => @imagecreatefromjpeg($path),
            $mimeType === 'image/png' => @imagecreatefrompng($path),
            $mimeType === 'image/webp' => @imagecreatefromwebp($path),
            default => null,
        };
    }

    private function convertHeicToGd(string $path): ?\GdImage
    {
        try {
            $converter = new HeicToJpg();
            $tempJpg = sys_get_temp_dir() . '/' . uniqid('heic_') . '.jpg';
            $converter->convert($path)->saveAs($tempJpg);
            $image = @imagecreatefromjpeg($tempJpg);
            unlink($tempJpg);
            return $image;
        } catch (\Exception $e) {
            return null;
        }
    }

    private function generateResizedVersions(\GdImage $source, string $uploadDir, string $baseFilename): array
    {
        $sizes = [
            'ordi_' => $this->maxPixelsOrdi,
            'ipad_' => $this->maxPixelsIpad,
            'port_' => $this->maxPixelsTel,
        ];

        $width = imagesx($source);
        $height = imagesy($source);
        $urls = [];

        foreach ($sizes as $prefix => $maxSide) {
            $ratio = min(1, $maxSide / max($width, $height));
            $newWidth = (int) round($width * $ratio);
            $newHeight = (int) round($height * $ratio);

            $resized = imagecreatetruecolor(max(1, $newWidth), max(1, $newHeight));
            imagealphablending($resized, false);
            imagesavealpha($resized, true);

            $transparent = imagecolorallocatealpha($resized, 0, 0, 0, 127);
            imagefill($resized, 0, 0, $transparent);

            imagecopyresampled($resized, $source, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

            $filename = $prefix . $baseFilename;
            $fullPath = $uploadDir . '/' . $filename;
            imagewebp($resized, $fullPath, 85);

            $urls[$prefix] = $this->uploadBasePath . '/' . date('Y/m/d') . '/' . $filename;

            imagedestroy($resized);
        }

        return $urls;
    }

    private function correctImageOrientation(string $filePath, &\GdImage $image): void
    {
        if (!function_exists('exif_read_data')) return;

        $exif = @exif_read_data($filePath);
        if (!$exif || !isset($exif['Orientation'])) return;

        $orientation = $exif['Orientation'];
        $degrees = match ($orientation) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };

        if ($degrees !== 0) {
            $image = imagerotate($image, $degrees, 0);
        }
    }

    // Tu peux ajouter les autres méthodes : traitementVideoEtPDFUpload, suppressionFichier, suppessionDocsInQuill, etc.
    // Je te les fournis sur demande pour ne pas alourdir.

    public function deleteFile(string $publicUrl): void
    {
        $fullPath = $this->projectDir . '/' . $this->publicDir . $publicUrl;
        if (is_file($fullPath)) {
            unlink($fullPath);
        }
    }

    // ... autres méthodes à ajouter progressivement
}