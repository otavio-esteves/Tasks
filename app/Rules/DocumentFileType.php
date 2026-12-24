<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\File;
use Illuminate\Http\UploadedFile;
use Symfony\Component\Mime\MimeTypes;
use ZipArchive;

class DocumentFileType implements ValidationRule
{
    public const EXTENSIONS = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'odt', 'ods', 'odp', 'rtf', 'txt', 'csv', 'png', 'jpg', 'jpeg', 'webp'];

    private const OFFICE_PARTS = [
        'docx' => 'word/document.xml',
        'xlsx' => 'xl/workbook.xml',
        'pptx' => 'ppt/presentation.xml',
    ];

    private const OPEN_DOCUMENT_TYPES = [
        'odt' => 'application/vnd.oasis.opendocument.text',
        'ods' => 'application/vnd.oasis.opendocument.spreadsheet',
        'odp' => 'application/vnd.oasis.opendocument.presentation',
    ];

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile || ! is_file($value->getPathname())) {
            $fail('O arquivo não foi recebido. Selecione os arquivos novamente.');

            return;
        }

        $extension = strtolower($value->getClientOriginalExtension());

        if (! in_array($extension, self::EXTENSIONS, true)) {
            $fail('A extensão de um dos arquivos selecionados não é aceita.');

            return;
        }

        if (! $this->matchesExtension($value->getPathname(), $extension)) {
            $fail('O formato de um dos arquivos selecionados não corresponde à extensão.');
        }
    }

    private function matchesExtension(string $path, string $extension): bool
    {
        if (isset(self::OFFICE_PARTS[$extension]) || isset(self::OPEN_DOCUMENT_TYPES[$extension])) {
            return $this->matchesOfficePackage($path, $extension);
        }

        $mime = (new File($path))->getMimeType() ?? 'application/octet-stream';

        return in_array($extension, MimeTypes::getDefault()->getExtensions($mime), true)
            || ($extension === 'csv' && $mime === 'text/plain')
            || (in_array($extension, ['doc', 'xls', 'ppt'], true)
                && in_array($mime, ['application/x-ole-storage', 'application/vnd.ms-office', 'application/CDFV2'], true));
    }

    private function matchesOfficePackage(string $path, string $extension): bool
    {
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            return false;
        }

        try {
            if (isset(self::OFFICE_PARTS[$extension])) {
                return $zip->locateName('[Content_Types].xml') !== false
                    && $zip->locateName('_rels/.rels') !== false
                    && $zip->locateName(self::OFFICE_PARTS[$extension]) !== false;
            }

            return $zip->getFromName('mimetype', 128) === self::OPEN_DOCUMENT_TYPES[$extension]
                && $zip->locateName('content.xml') !== false;
        } finally {
            $zip->close();
        }
    }
}
