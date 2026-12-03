<?php

namespace App\Http\Requests\Academies;

use App\Academies\AcademyWebsiteDefaults;
use Illuminate\Validation\Rule;

class UpdateAcademyWebsiteRequest extends UpdateAcademyWebsiteSubdomainRequest
{
    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        $sections = $this->input('sections');
        if (is_array($sections)) {
            foreach (AcademyWebsiteDefaults::definitions() as $sectionKey => $definition) {
                if (! is_array($sections[$sectionKey] ?? null)) {
                    continue;
                }

                foreach ($definition['fields'] as $fieldKey => $field) {
                    if (! array_key_exists($fieldKey, $sections[$sectionKey])) {
                        continue;
                    }

                    if ($field['type'] === 'color') {
                        $sections[$sectionKey][$fieldKey] = strtoupper(trim((string) $sections[$sectionKey][$fieldKey]));
                    }
                }
            }
        }

        $this->merge([
            'is_published' => $this->boolean('is_published'),
            'sections' => $sections,
        ]);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $definitions = AcademyWebsiteDefaults::definitions();
        $rules = [
            'subdomain' => ['sometimes', ...parent::rules()['subdomain']],
            'theme_key' => ['required', Rule::in(['launch'])],
            'is_published' => ['required', 'boolean'],
            'sections' => ['required', 'array:'.implode(',', array_keys($definitions))],
        ];

        foreach ($definitions as $key => $section) {
            $fieldKeys = ['enabled', 'title', ...array_keys($section['fields'])];
            $rules["sections.$key"] = ['required', 'array:'.implode(',', $fieldKeys)];
            $rules["sections.$key.enabled"] = ['required', 'boolean'];
            $rules["sections.$key.title"] = ['required', 'string', 'max:160'];
            foreach ($section['fields'] as $fieldKey => $field) {
                $fieldRules = ['nullable', 'string', 'max:20000'];
                if ($field['type'] === 'select') {
                    $fieldRules[] = Rule::in(array_keys($field['options']));
                }
                if ($field['type'] === 'color') {
                    $fieldRules[] = 'regex:/^#[0-9A-F]{6}$/';
                }
                if ($field['type'] === 'toggle') {
                    $fieldRules = ['nullable', 'boolean'];
                }
                if ($field['type'] === 'number') {
                    $fieldRules = ['nullable', 'numeric', 'between:'.$field['min'].','.$field['max']];
                }
                if ($key === 'header' && $fieldKey === 'seo_title') {
                    $fieldRules = ['nullable', 'string', 'max:70'];
                }
                if ($key === 'header' && $fieldKey === 'seo_description') {
                    $fieldRules = ['nullable', 'string', 'max:160'];
                }
                if ($key === 'header' && $fieldKey === 'seo_keywords') {
                    $fieldRules = ['nullable', 'string', 'max:500'];
                }
                $rules["sections.$key.$fieldKey"] = $fieldRules;
            }
        }

        return $rules;
    }
}
