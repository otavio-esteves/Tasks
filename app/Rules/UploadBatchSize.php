<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

final class UploadBatchSize implements ValidationRule
{
    public const MAX_FILES = 5;

    public const MAX_FILE_SIZE_KB = 10240;

    public const MAX_BYTES = 30 * 1024 * 1024;

    public const MESSAGE = 'O total dos arquivos deve ser de até 30 MiB por envio.';

    public static function limits(): array
    {
        return [
            'maxFiles' => self::MAX_FILES,
            'maxFileBytes' => self::MAX_FILE_SIZE_KB * 1024,
            'maxBytes' => self::MAX_BYTES,
            'message' => self::MESSAGE,
        ];
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_array($value)) {
            return;
        }

        $bytes = 0;
        foreach ($value as $file) {
            if ($file instanceof UploadedFile && $file->isValid()) {
                $bytes += $file->getSize();
            }
        }

        if ($bytes > self::MAX_BYTES) {
            $fail(self::MESSAGE);
        }
    }
}
