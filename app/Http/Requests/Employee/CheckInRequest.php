<?php

namespace App\Http\Requests\Employee;

use Illuminate\Foundation\Http\FormRequest;

class CheckInRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            "selfie_image" => [
                "required",
                "file",
                "image",
                "mimetypes:image/jpeg,image/png,image/webp",
                "max:5120",
                "dimensions:min_width=480,min_height=480,max_width=4000,max_height=4000",
            ],
            "latitude" => ["required", "numeric", "between:-90,90"],
            "longitude" => ["required", "numeric", "between:-180,180"],
        ];
    }
}
