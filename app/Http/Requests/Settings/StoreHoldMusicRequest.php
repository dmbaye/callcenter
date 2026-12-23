<?php

namespace App\Http\Requests\Settings;

use Illuminate\Foundation\Http\FormRequest;

class StoreHoldMusicRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'max:'.(int) config('asterisk.moh.max_upload_kb', 20480), 'mimes:wav,mp3,ogg,oga,m4a,aac,flac'],
        ];
    }
}
