<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Infrastructure\Http\Requests;

use App\Modules\Auth\Application\DTOs\SignerInput;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Firma de recepción desde la sesión del propio receptor. Sin `received_by` se
 * usa su firma registrada; con él, firma en pantalla.
 */
class SignReceptionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'received_by'           => ['sometimes', 'array'],
            'received_by.name'      => ['required_with:received_by', 'string', 'max:150'],
            'received_by.document'  => ['required_with:received_by', 'string', 'max:50'],
            'received_by.signature' => ['required_with:received_by', 'string'],
        ];
    }

    public function receivedBy(): SignerInput
    {
        $received = $this->validated('received_by');

        return $received
            ? SignerInput::pad($received['name'], $received['document'], $received['signature'])
            : SignerInput::stored();
    }
}
