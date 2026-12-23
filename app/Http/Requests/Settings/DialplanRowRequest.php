<?php

namespace App\Http\Requests\Settings;

use Illuminate\Foundation\Http\FormRequest;

class DialplanRowRequest extends FormRequest
{
    private const CONTEXT_REGEX = '/^[\w-]+$/';

    private const EXTEN_REGEX = '/^[A-Za-z0-9*#+_\-.!\[\]]+$/';

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'context' => ['required', 'string', 'max:60', 'regex:'.self::CONTEXT_REGEX],
            'exten' => ['required', 'string', 'max:80', 'regex:'.self::EXTEN_REGEX],
            'priority' => ['required', 'integer', 'between:1,999'],
            'app' => ['required', 'string', 'max:40', 'regex:/^[A-Za-z]\w*$/'],
            'appdata' => ['nullable', 'string', 'max:512'],
        ];
    }

    /** @return array{context:string,exten:string,priority:int,app:string,appdata:string} */
    public function payload(): array
    {
        $data = $this->validated();
        $data['priority'] = (int) $data['priority'];
        $data['appdata'] = (string) ($data['appdata'] ?? '');

        return $data;
    }
}
