<?php

namespace App\Http\Requests\Academies;

use App\Academies\AcademyContext;
use App\Models\AcademyWebsite;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAcademyWebsiteSubdomainRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $subdomain = $this->input('subdomain');

        if (is_string($subdomain)) {
            $this->merge(['subdomain' => mb_strtolower(trim($subdomain))]);
        }
    }

    public function authorize(): bool
    {
        return app(AcademyContext::class)->canManageAcademy();
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $websiteId = AcademyWebsite::query()->where('academy_id', app(AcademyContext::class)->id())->value('id');

        return [
            'subdomain' => [
                'bail', 'required', 'string', 'max:63', 'regex:/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/',
                Rule::notIn(['www', 'app', 'api', 'admin', 'platform', 'mail', 'support', 'status']),
                Rule::unique('academy_websites', 'subdomain')->ignore($websiteId),
            ],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'subdomain.regex' => 'Use only letters, numbers and hyphens. The subdomain cannot start or end with a hyphen.',
            'subdomain.not_in' => 'That subdomain is reserved by Bootcademy.',
            'subdomain.unique' => 'That subdomain is already in use.',
        ];
    }
}
