<?php

namespace App\Services;

use App\Models\Team;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class WrapUpOutcomesService
{
    /**
     * @param  list<array{label:string,value?:string|null}>  $items
     * @return list<array{value:string,label:string}>
     */
    public function normalize(array $items): array
    {
        $seen = [];
        $outcomes = [];

        foreach ($items as $item) {
            $label = trim((string) $item['label']);
            $value = Str::slug((string) ($item['value'] ?: $label), '_');

            if ($value === '' || isset($seen[$value])) {
                throw ValidationException::withMessages([
                    'outcomes' => __('Each outcome must have a unique name/value.'),
                ]);
            }

            $seen[$value] = true;
            $outcomes[] = ['value' => $value, 'label' => $label];
        }

        return $outcomes;
    }

    public function update(Team $team, array $items): void
    {
        $team->forceFill(['wrap_up_outcomes' => $this->normalize($items)])->save();
    }
}
