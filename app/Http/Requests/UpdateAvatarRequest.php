<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateAvatarRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * First line of defence only. `mimes` checks the type sniffed from the file's
     * bytes, not the name, and Laravel also refuses php/phtml/phar extensions.
     * AvatarProcessor then decodes and re-encodes the image regardless, so nothing
     * here is trusted on its own.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'avatar' => [
                'required',
                'file',
                'max:4096', // kilobytes
                'mimes:jpg,jpeg,png,webp',
                'dimensions:min_width=64,min_height=64,max_width=4096,max_height=4096',
            ],
        ];
    }
}
