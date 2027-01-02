<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\NormalizesEmptyEmoji;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

class StoreSoundRequest extends FormRequest
{
    use NormalizesEmptyEmoji;

    public function authorize(): bool
    {
        return $this->user()->can('edit pages');
    }

    public function rules(): array
    {
        return [
            'title' => 'required|string|max:'.config('sounds.max_title_length'),
            'emoji' => 'nullable|string|max:'.config('sounds.max_emoji_length'),
            'audio' => [
                'required',
                'file',
                'max:'.config('sounds.max_kilobytes'),
                function (string $attribute, mixed $value, Closure $fail) {
                    if (! $value instanceof UploadedFile) {
                        return;
                    }
                    if ($this->isAllowedSoundUpload($value)) {
                        return;
                    }
                    $fail(__('messages.soundboard.audio_unreadable'));
                },
            ],
        ];
    }

    public function messages(): array
    {
        $tooBig = __('messages.soundboard.audio_big', [
            'max' => intdiv(config('sounds.max_kilobytes'), 1024),
        ]);

        return [
            'audio.required' => __('messages.soundboard.audio_required'),
            'audio.max' => $tooBig,
            // Over PHP's own limit for a file, if that's lower than ours.
            'audio.uploaded' => $tooBig,
        ];
    }

    protected function isAllowedSoundUpload(UploadedFile $file): bool
    {
        $mime = $file->getMimeType();
        if ($mime === '') {
            return $this->soundUploadAllowedByClientExtension($file);
        }

        $allowedMimes = [
            'audio/mpeg',
            'audio/mp4',
            'audio/aac',
            'audio/x-m4a',
            'audio/m4a',
            'audio/wav',
            'audio/x-wav',
            'audio/wave',
            'audio/vnd.wave',
            'audio/ogg',
            'application/ogg',
            'video/mp4',
            // What Chrome and Firefox record; sniffed, it's video/webm.
            'audio/webm',
            'video/webm',
        ];

        if (in_array($mime, $allowedMimes, true)) {
            return true;
        }

        if (in_array($mime, ['application/octet-stream', 'binary/octet-stream'], true)) {
            return $this->soundUploadAllowedByClientExtension($file);
        }

        return false;
    }

    protected function soundUploadAllowedByClientExtension(UploadedFile $file): bool
    {
        $ext = strtolower($file->getClientOriginalExtension());

        return in_array($ext, ['m4a', 'mp3', 'aac', 'wav', 'ogg', 'webm'], true);
    }
}
