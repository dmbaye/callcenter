<?php

namespace App\Http\Requests\Settings;

use Illuminate\Foundation\Http\FormRequest;

class StoreTeamAudioFileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $maxKb = (int) config('asterisk.audio.max_upload_kb', 20480);

        return [
            'name' => ['nullable', 'string', 'max:120'],
            'kind' => ['required', 'string', 'in:ivr,moh,closed,holiday,announcement,general'],
            'file' => ['required', 'file', 'max:'.$maxKb, 'mimetypes:audio/mpeg,audio/wav,audio/x-wav,audio/ogg,audio/mp4,audio/aac,audio/x-m4a,video/mp4'],
        ];
    }
}
