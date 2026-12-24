<?php

namespace App\Http\Requests\Media;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UploadAssetRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array|string>
     */
    public function rules(): array
    {
        return [
            'file' => [
                'required', 'file', 'max:51200', // ≤ 50 MB
                // Uploads are public, so nothing a browser would run: no HTML, SVG or scripts.
                'mimes:jpg,jpeg,png,gif,webp,avif,pdf,mp4,webm,mov,mp3,wav,doc,docx,xls,xlsx,ppt,pptx,csv,txt,zip',
            ],
            'directory_uuid' => ['nullable', 'uuid'],
            'alt' => ['nullable', 'string', 'max:255'],
        ];
    }
}
