<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Infrastructure\Http\Requests;

use App\Modules\Auth\Application\DTOs\SignerInput;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Firma de entrega y asignación de quien recibe. Sin `delivered_by` se usa la
 * firma registrada del usuario autenticado.
 */
class SignDeliveryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'receiver_user_id'       => ['required', 'integer'],
            'delivered_by'           => ['sometimes', 'array'],
            'delivered_by.name'      => ['required_with:delivered_by', 'string', 'max:150'],
            'delivered_by.document'  => ['required_with:delivered_by', 'string', 'max:50'],
            'delivered_by.signature' => ['required_with:delivered_by', 'string'],
        ];
    }

    public function messages(): array
    {
        return ['receiver_user_id.required' => 'Seleccione quién recibe.'];
    }

    public function deliveredBy(): SignerInput
    {
        $delivered = $this->validated('delivered_by');

        return $delivered
            ? SignerInput::pad($delivered['name'], $delivered['document'], $delivered['signature'])
            : SignerInput::stored();
    }
}
