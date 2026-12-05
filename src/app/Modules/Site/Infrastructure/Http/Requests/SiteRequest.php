<?php

declare(strict_types=1);

namespace App\Modules\Site\Infrastructure\Http\Requests;

use App\Modules\Site\Application\DTOs\SiteData;
use Illuminate\Foundation\Http\FormRequest;

class SiteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name'      => ['required', 'string', 'max:120'],
            'address'   => ['nullable', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'El nombre de la sede es obligatorio.',
            'name.max'      => 'El nombre no puede tener más de 120 caracteres.',
            'address.max'   => 'La dirección no puede tener más de 255 caracteres.',
        ];
    }

    public function toData(): SiteData
    {
        return new SiteData(
            name:     $this->validated('name'),
            address:  $this->validated('address'),
            isActive: $this->has('is_active') ? $this->boolean('is_active') : null,
        );
    }
}
