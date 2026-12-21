<?php

namespace App\Support;

use Illuminate\Http\Request;

class CommaSeparatedIntegerInput
{
    /**
     * @param list<string> $fields
     */
    public static function normalize(Request $request, array $fields): void
    {
        $normalized = [];
        foreach ($fields as $field) {
            $value = $request->input($field);
            if (is_string($value) && preg_match('/\A[0-9]{1,3}(?:,[0-9]{3})+\z/', $value) === 1) {
                $normalized[$field] = str_replace(',', '', $value);
            }
        }

        if ($normalized !== []) {
            $request->merge($normalized);
        }
    }
}
