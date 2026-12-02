<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UploadCampaignRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'organization_id' => ['required', 'integer', 'exists:organizations,id'],
            'agent_id' => ['required', 'integer', 'exists:agents,id'],
            'name' => ['required', 'string', 'min:2', 'max:150'],
            'file' => ['required', 'file', 'mimes:csv,txt,xlsx', 'max:'.config('campaigns.max_upload_kilobytes')],
        ];
    }
}
