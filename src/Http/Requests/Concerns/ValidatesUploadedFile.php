<?php

declare(strict_types=1);

namespace Magna\Dms\Http\Requests\Concerns;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Validator;

/**
 * The upload rules every file-carrying request shares: required, size-capped
 * and free of the extensions this install refuses.
 */
trait ValidatesUploadedFile
{
    /** @return array<int, mixed> */
    protected function fileRules(): array
    {
        $max = config('dms.max_upload_kilobytes', 25600);

        return ['required', 'file', 'max:'.(is_numeric($max) ? (int) $max : 25600)];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $file = $this->file('file');

            if (! $file instanceof UploadedFile) {
                return;
            }

            $blocked = config('dms.blocked_upload_extensions', []);
            $extension = strtolower($file->getClientOriginalExtension());

            if (is_array($blocked) && in_array($extension, $blocked, true)) {
                $validator->errors()->add('file', 'Files of this type are not accepted.');
            }
        });
    }

    public function document(): UploadedFile
    {
        $file = $this->file('file');

        if (! $file instanceof UploadedFile) {
            throw new \LogicException('Validated request carries no file.');
        }

        return $file;
    }
}
