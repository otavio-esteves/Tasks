<?php

namespace App\Infrastructure\Filesystem;

use App\Domain\Documents\Exceptions\DocumentArchiveTooLarge;
use App\Models\TeamDocument;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\HttpFoundation\File\Exception\FileNotFoundException;
use Throwable;
use ZipArchive;

class DocumentZipArchive
{
    private const MAX_FILES = 100;

    private const MAX_BYTES = 100 * 1024 * 1024;

    /** @param iterable<TeamDocument> $documents */
    public function create(iterable $documents): ?string
    {
        $path = tempnam(sys_get_temp_dir(), 'tasks-documents-');

        if ($path === false) {
            throw new RuntimeException('Não foi possível criar o arquivo temporário.');
        }

        $ready = false;

        try {
            $zip = new ZipArchive;

            if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Não foi possível abrir o arquivo ZIP.');
            }

            $disk = Storage::disk('local');
            $names = [];
            $totalBytes = 0;

            try {
                foreach ($documents as $document) {
                    $source = $disk->path($document->path);
                    if (! is_file($source) || ! is_readable($source)) {
                        throw new FileNotFoundException($source);
                    }

                    $size = filesize($source);
                    if ($size === false) {
                        throw new FileNotFoundException($source);
                    }

                    $totalBytes += max($size, $document->size);
                    if (count($names) >= self::MAX_FILES || $totalBytes > self::MAX_BYTES) {
                        throw new DocumentArchiveTooLarge;
                    }

                    $name = $this->uniqueFileName($document->name, $names);
                    if (! $zip->addFile($source, $name, 0, 0, ZipArchive::FL_ENC_UTF_8)) {
                        throw new RuntimeException('Não foi possível adicionar um documento ao ZIP.');
                    }
                    $names[mb_strtolower($name)] = true;
                }
            } catch (Throwable $exception) {
                $zip->unchangeAll();

                throw $exception;
            } finally {
                $closed = $zip->close();
            }

            if ($names === []) {
                return null;
            }
            if (! $closed) {
                throw new RuntimeException('Não foi possível finalizar o arquivo ZIP.');
            }

            $ready = true;

            return $path;
        } finally {
            if (! $ready && is_file($path)) {
                unlink($path);
            }
        }
    }

    /** @param array<string, true> $names */
    private function uniqueFileName(string $name, array $names): string
    {
        $name = trim((string) preg_replace('~[\x00-\x1F\x7F<>:"/\\\\|?*]~u', '_', $name), ' .');
        $name = $name === '' ? 'documento' : $name;
        $extension = pathinfo($name, PATHINFO_EXTENSION);
        $extension = $extension === '' ? '' : '.'.$extension;
        $stem = pathinfo($name, PATHINFO_FILENAME);

        if (preg_match('/^(?:CON|PRN|AUX|NUL|COM[1-9]|LPT[1-9])(?:\.|$)/i', $name)) {
            $stem = '_'.$stem;
        }

        $candidate = $stem.$extension;
        for ($index = 2; isset($names[mb_strtolower($candidate)]); $index++) {
            $candidate = $stem.' ('.$index.')'.$extension;
        }

        return $candidate;
    }
}
