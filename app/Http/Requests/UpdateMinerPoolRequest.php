<?php

namespace App\Http\Requests;

use App\Rules\StratumUrl;
use Illuminate\Foundation\Http\FormRequest;

class UpdateMinerPoolRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Ownership is enforced earlier by the route's `can:update,miner` middleware,
        // which runs BEFORE validation, so a non-owner gets a 404 and never even learns
        // whether their input would have been valid.
        return true;
    }

    /**
     * Only pool_url is accepted. Any other field in the request (worker name,
     * user_id, ...) is ignored because the controller only uses validated().
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'pool_url' => ['required', 'string', new StratumUrl],
        ];
    }
}
