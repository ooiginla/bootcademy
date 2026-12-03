<?php

namespace App\Http\Requests\Public;

use App\Academies\ApplicationIntakeAvailability;
use App\Academies\ProgrammePricing;
use App\Academies\PublicProgrammePaymentPlans;
use App\Enums\CustomFieldType;
use App\Models\Academy;
use App\Models\AcademyCustomField;
use App\Models\AcademyWebsite;
use App\Rules\PassesRecaptcha;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;

class StorePublicApplicationRequest extends FormRequest
{
    /** @var array<string, mixed>|null */
    public ?array $programmePricingSnapshot = null;

    protected function prepareForValidation(): void
    {
        foreach ([
            'middle_name', 'gender', 'phone', 'whatsapp_number', 'home_address', 'city', 'state_region',
            'guardian_first_name', 'guardian_last_name', 'guardian_email', 'guardian_phone',
            'guardian_whatsapp_number', 'guardian_relationship',
        ] as $key) {
            $value = trim((string) $this->input($key));
            $this->merge([$key => $value === '' ? null : $value]);
        }
        $this->merge([
            'first_name' => trim((string) $this->input('first_name')),
            'last_name' => trim((string) $this->input('last_name')),
            'email' => mb_strtolower(trim((string) $this->input('email'))),
            'country' => trim((string) $this->input('country')) ?: null,
            'application_intake_id' => $this->input('application_intake_id') ?: null,
            'programme_cycle_payment_plan_id' => $this->input('programme_cycle_payment_plan_id') ?: null,
            'preferred_branch_id' => $this->input('preferred_branch_id') ?: null,
            'custom_fields' => is_array($this->input('custom_fields')) ? $this->input('custom_fields') : [],
        ]);
    }

    public function authorize(): bool
    {
        return $this->academy() !== null;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $academy = $this->academyOrFail();
        $collectGuardian = $academy->collect_guardian_information;
        $forAcademy = fn ($query) => $query->where('academy_id', $academy->id);
        $rules = [
            'recaptcha_token' => [new PassesRecaptcha('apply', $this->ip())],
            'first_name' => ['required', 'string', 'max:100'], 'middle_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'], 'email' => ['required', 'email:rfc', 'max:254'],
            'date_of_birth' => ['nullable', 'date', 'before_or_equal:today'],
            'gender' => ['nullable', Rule::in(['Male', 'Female'])], 'phone' => ['nullable', 'string', 'max:32'],
            'whatsapp_number' => ['nullable', 'string', 'max:32'], 'home_address' => ['nullable', 'string', 'max:500'],
            'city' => ['nullable', 'string', 'max:100'], 'state_region' => ['nullable', 'string', 'max:100'],
            'country' => ['nullable', Rule::in(config('countries'))],
            'guardian_first_name' => $collectGuardian ? ['nullable', 'string', 'max:100'] : ['prohibited'],
            'guardian_last_name' => $collectGuardian ? ['required_with:guardian_first_name', 'nullable', 'string', 'max:100'] : ['prohibited'],
            'guardian_email' => $collectGuardian ? ['nullable', 'email:rfc', 'max:254'] : ['prohibited'],
            'guardian_phone' => $collectGuardian ? ['required_with:guardian_first_name', 'nullable', 'string', 'max:32'] : ['prohibited'],
            'guardian_whatsapp_number' => $collectGuardian ? ['nullable', 'string', 'max:32'] : ['prohibited'],
            'guardian_relationship' => $collectGuardian ? ['nullable', 'string', 'max:80'] : ['prohibited'],
            'guardian_signature' => $collectGuardian ? ['nullable', File::image()->types(['jpg', 'jpeg', 'png', 'webp'])->max(2 * 1024)] : ['prohibited'],
            'application_intake_id' => ['required_without:year_round_programme_id', 'prohibits:year_round_programme_id', 'nullable', 'integer', Rule::exists('application_intakes', 'id')->where($forAcademy)],
            'year_round_programme_id' => ['nullable', 'integer', Rule::exists('programmes', 'id')->where($forAcademy)],
            'pricing_option_id' => ['nullable', 'uuid'],
            'pricing_period_id' => ['nullable', 'uuid'],
            'pricing_plan_id' => ['nullable', 'uuid'],
            'pricing_revision' => ['nullable', 'string', 'size:64'],
            'programme_cycle_payment_plan_id' => [
                'nullable', 'integer', Rule::exists('programme_cycle_payment_plans', 'id')->withoutTrashed()->where($forAcademy),
            ],
            'preferred_branch_id' => [
                $academy->branches()->where('is_active', true)->exists() && ! $this->filled('year_round_programme_id') ? 'required' : 'nullable',
                'integer', Rule::exists('branches', 'id')->withoutTrashed()->where(fn ($query) => $query
                    ->where('academy_id', $academy->id)->where('is_active', true)),
            ],
            'consent_accepted' => ['required', 'accepted'],
            'custom_fields' => ['array'],
        ];
        foreach ($this->fields() as $field) {
            $rules["custom_fields.{$field->key}"] = [
                $field->is_required ? 'required' : 'nullable',
                ...match ($field->type) {
                    CustomFieldType::Text => ['string', 'max:500'], CustomFieldType::Textarea => ['string', 'max:5000'],
                    CustomFieldType::Number => ['numeric'], CustomFieldType::Date => ['date'],
                    CustomFieldType::Boolean => ['boolean'], CustomFieldType::Select => [Rule::in($field->options ?? [])],
                },
            ];
        }

        return $rules;
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $allowed = $this->fields()->pluck('key')->all();
            foreach (array_diff(array_keys($this->input('custom_fields', [])), $allowed) as $key) {
                $validator->errors()->add("custom_fields.{$key}", 'This field is not available for this academy.');
            }
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $academy = $this->academyOrFail();
            $pricing = app(ProgrammePricing::class);
            if ($this->filled('year_round_programme_id')) {
                $programme = $academy->programmes()->where('is_active', true)->find($this->integer('year_round_programme_id'));
                $catalogue = $programme === null ? null : $pricing->available($programme);
                if ($catalogue === null) {
                    $validator->errors()->add('year_round_programme_id', 'This programme is not accepting year-round applications.');

                    return;
                }
                $branches = $programme->branches()->where('is_active', true);
                if (($this->filled('preferred_branch_id') || $branches->exists())
                    && ! $branches->whereKey($this->integer('preferred_branch_id'))->exists()) {
                    $validator->errors()->add('preferred_branch_id', 'Choose an available programme location.');

                    return;
                }
                $this->validatePricing($validator, $pricing, $catalogue, $academy->currency);

                return;
            }
            $intake = app(ApplicationIntakeAvailability::class)->query($academy)
                ->with('programmeCycle.programme')
                ->whereKey($this->input('application_intake_id'))->first();
            if ($intake === null) {
                $validator->errors()->add('application_intake_id', 'This application option is no longer accepting applications.');
            } elseif ($intake->branch_id !== null && $intake->branch_id !== $this->integer('preferred_branch_id')) {
                $validator->errors()->add('preferred_branch_id', 'The selected location is not available for this cohort.');
            } else {
                $offering = $intake->programmeCycle;
                if ($offering->pricing_options !== null) {
                    $this->validatePricing($validator, $pricing, $pricing->available($offering->programme, $offering) ?? [], $offering->currency);

                    return;
                }
                $plans = app(PublicProgrammePaymentPlans::class)
                    ->forOffering($intake->programmeCycle, $intake->cohort_id);
                $selectedPlanId = $this->integer('programme_cycle_payment_plan_id');
                if ($plans->isNotEmpty() && $selectedPlanId === 0) {
                    $validator->errors()->add('programme_cycle_payment_plan_id', 'Select a payment plan.');
                } elseif ($selectedPlanId !== 0 && ! $plans->contains('id', $selectedPlanId)) {
                    $validator->errors()->add('programme_cycle_payment_plan_id', 'This payment plan is not available for the selected programme.');
                }
            }
        });
    }

    /** @param array<string, mixed> $catalogue */
    private function validatePricing(Validator $validator, ProgrammePricing $pricing, array $catalogue, string $currency): void
    {
        if ($catalogue === [] || $this->filled('programme_cycle_payment_plan_id')) {
            $validator->errors()->add('pricing_plan_id', 'Choose an available programme payment plan.');

            return;
        }
        if ($catalogue['revision'] !== $this->input('pricing_revision')) {
            $validator->errors()->add('pricing_plan_id', 'Programme pricing has changed. Reload the page and review the current options before applying.');

            return;
        }
        try {
            $this->programmePricingSnapshot = $pricing->snapshot($catalogue, $this->string('pricing_option_id')->toString(),
                $this->string('pricing_period_id')->toString(), $this->string('pricing_plan_id')->toString(), $currency);
        } catch (ValidationException $exception) {
            $validator->errors()->merge($exception->errors());
        }
    }

    public function academyOrFail(): Academy
    {
        return $this->academy() ?? abort(404);
    }

    private function academy(): ?Academy
    {
        return AcademyWebsite::query()->where('subdomain', (string) $this->route('subdomain'))
            ->where('is_published', true)->with('academy')->first()?->academy;
    }

    /** @return Collection<int, AcademyCustomField> */
    private function fields(): Collection
    {
        return $this->academyOrFail()->customFields()->where('entity_type', 'player')->where('is_active', true)->get();
    }
}
