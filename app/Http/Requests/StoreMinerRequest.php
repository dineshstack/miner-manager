<?php

namespace App\Http\Requests;

use App\Rules\StratumUrl;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreMinerRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Any authenticated user may add miners to their own account (route is behind `auth`).
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'ip_address' => [
                'required',
                'ip',
                Rule::unique('miners', 'ip_address')->where('user_id', $this->user()->getKey()),
            ],
            'pool_url' => ['required', 'string', new StratumUrl],
            // Pools use the worker name as "account.rig"; keep it to a safe character set.
            'worker_name' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9][A-Za-z0-9._-]*$/'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'ip_address.unique' => 'You already have a miner with this IP address.',
            'worker_name.regex' => 'The worker name may only contain letters, numbers, dots, dashes and underscores.',
        ];
    }
}
