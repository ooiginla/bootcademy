<?php

namespace App\Academies;

use App\Models\Programme;
use App\Models\ProgrammeCycle;
use App\Support\Money;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProgrammePricing
{
    /** @return array<string, mixed> */
    public function validate(mixed $input): array
    {
        $amount = ['required', 'regex:/^\d{1,9}(?:\.\d{1,2})?$/'];
        $data = Validator::make(['pricing' => $input], [
            'pricing' => ['required', 'array:levels,options,schedules,period_label,renewal,renewal_plan'],
            'pricing.levels' => ['present', 'array', 'list', 'max:12'],
            'pricing.levels.*' => ['required', 'string', 'max:60', 'distinct:ignore_case'],
            'pricing.period_label' => ['required', 'string', 'max:60'],
            'pricing.renewal' => ['required', Rule::in(['automatic', 'manual'])],
            'pricing.renewal_plan' => ['required', Rule::in(['same', 'choose'])],
            'pricing.options' => ['present', 'array', 'list', 'max:150'],
            'pricing.options.*' => ['array:id,path,schedule_id'],
            'pricing.options.*.id' => ['required', 'uuid', 'distinct'],
            'pricing.options.*.path' => ['present', 'array', 'list', 'max:12'],
            'pricing.options.*.path.*' => ['required', 'string', 'max:80'],
            'pricing.options.*.schedule_id' => ['present', 'nullable', 'uuid'],
            'pricing.schedules' => ['present', 'array', 'list', 'max:30'],
            'pricing.schedules.*' => ['array:id,name,periods'],
            'pricing.schedules.*.id' => ['required', 'uuid', 'distinct'],
            'pricing.schedules.*.name' => ['required', 'string', 'max:100'],
            'pricing.schedules.*.periods' => ['present', 'array', 'list', 'max:12'],
            'pricing.schedules.*.periods.*' => ['array:id,label,months,amount,plans'],
            'pricing.schedules.*.periods.*.id' => ['required', 'uuid', 'distinct'],
            'pricing.schedules.*.periods.*.label' => ['required', 'string', 'max:80'],
            'pricing.schedules.*.periods.*.months' => ['required', 'integer', 'min:0', 'max:36'],
            'pricing.schedules.*.periods.*.amount' => $amount,
            'pricing.schedules.*.periods.*.plans' => ['present', 'array', 'list', 'max:10'],
            'pricing.schedules.*.periods.*.plans.*' => ['array:id,name,installments'],
            'pricing.schedules.*.periods.*.plans.*.id' => ['required', 'uuid', 'distinct'],
            'pricing.schedules.*.periods.*.plans.*.name' => ['required', 'string', 'max:80'],
            'pricing.schedules.*.periods.*.plans.*.installments' => ['required', 'array', 'list', 'max:36'],
            'pricing.schedules.*.periods.*.plans.*.installments.*' => ['array:amount,due_days'],
            'pricing.schedules.*.periods.*.plans.*.installments.*.amount' => $amount,
            'pricing.schedules.*.periods.*.plans.*.installments.*.due_days' => ['required', 'integer', 'min:0', 'max:1095'],
        ])->validate()['pricing'];

        $scheduleIds = array_column($data['schedules'], 'id');
        $paths = [];
        foreach ($data['options'] as $option) {
            $depth = count($option['path']);
            $path = json_encode(array_map(mb_strtolower(...), $option['path']), JSON_THROW_ON_ERROR);
            if ($depth > count($data['levels']) || isset($paths[$path])) {
                throw ValidationException::withMessages(['pricing' => 'Give each option a unique path through the configured levels.']);
            }
            if ($option['schedule_id'] !== null && ! in_array($option['schedule_id'], $scheduleIds, true)) {
                throw ValidationException::withMessages(['pricing' => 'Choose a price schedule that belongs to this programme.']);
            }
            $paths[$path] = true;
        }

        foreach ($data['schedules'] as $schedule) {
            $labels = [];
            foreach ($schedule['periods'] as $period) {
                $label = mb_strtolower($period['label']);
                $total = Money::toMinor((string) $period['amount']);
                if ($total <= 0 || isset($labels[$label])) {
                    throw ValidationException::withMessages(['pricing' => 'Give each billing period a unique label within its schedule and a positive price.']);
                }
                $labels[$label] = true;
                foreach ($period['plans'] as $plan) {
                    $sum = 0;
                    $previous = -1;
                    foreach ($plan['installments'] as $installment) {
                        $amountMinor = Money::toMinor((string) $installment['amount']);
                        $day = (int) $installment['due_days'];
                        if ($amountMinor <= 0 || $day < $previous || ((int) $period['months'] > 0 && $day >= 28 * (int) $period['months'])) {
                            throw ValidationException::withMessages(['pricing' => 'Use positive instalments in due-date order. For recurring billing, all instalments must fall within the billing period.']);
                        }
                        $previous = $day;
                        $sum += $amountMinor;
                    }
                    if ($sum !== $total) {
                        throw ValidationException::withMessages(['pricing' => 'Every payment plan must add up to its billing period price.']);
                    }
                }
            }
        }

        return $data;
    }

    /** @return array<string, mixed>|null */
    public function available(Programme $programme, ?ProgrammeCycle $offering = null): ?array
    {
        if (! $programme->is_active || $programme->pricing === null || ($offering === null && ! $programme->accepts_year_round_applications)
            || ($offering !== null && $offering->pricing_options === null)) {
            return null;
        }

        $pricing = $programme->pricing;
        if ($offering !== null) {
            $selected = $offering->pricing_options;
            $scheduleIds = array_column($pricing['schedules'], 'id');
            $pricing['options'] = array_values(array_filter(array_map(function (array $option) use ($selected, $scheduleIds): ?array {
                if (! array_key_exists($option['id'], $selected)) {
                    return null;
                }
                $override = $selected[$option['id']];

                return $override === null || in_array($override, $scheduleIds, true)
                    ? [...$option, 'schedule_id' => $override ?? $option['schedule_id']]
                    : null;
            }, $pricing['options'])));
        }
        $used = array_column($pricing['options'], 'schedule_id');
        $schedules = [];
        foreach ($pricing['schedules'] as $schedule) {
            if (! in_array($schedule['id'], $used, true)) {
                continue;
            }
            $periods = array_values(array_filter($schedule['periods'], fn (array $period): bool => $period['plans'] !== []));
            if ($periods !== []) {
                $schedules[] = [...$schedule, 'periods' => $periods];
            }
        }
        $readyIds = array_column($schedules, 'id');
        $pricing['schedules'] = $schedules;
        $pricing['options'] = array_values(array_filter($pricing['options'], fn (array $option): bool => in_array($option['schedule_id'], $readyIds, true)));

        return $pricing + ['revision' => hash('sha256', json_encode($pricing, JSON_THROW_ON_ERROR))];
    }

    public function adminRevision(Programme $programme): string
    {
        return hash('sha256', json_encode([$programme->pricing, $programme->accepts_year_round_applications], JSON_THROW_ON_ERROR));
    }

    /** @param array<string, mixed> $pricing
     * @return array<string, mixed>
     */
    public function snapshot(array $pricing, string $optionId, string $periodId, string $planId, string $currency): array
    {
        $option = array_find($pricing['options'], fn (array $entry): bool => $entry['id'] === $optionId);
        $schedule = $option === null ? null : array_find($pricing['schedules'], fn (array $entry): bool => $entry['id'] === $option['schedule_id']);
        $period = $schedule === null ? null : array_find($schedule['periods'], fn (array $entry): bool => $entry['id'] === $periodId);
        $plan = $period === null ? null : array_find($period['plans'], fn (array $entry): bool => $entry['id'] === $planId);
        if ($plan === null) {
            throw ValidationException::withMessages(['pricing_plan_id' => 'Choose an available programme option, billing period and payment plan.']);
        }

        return [
            'option_id' => $optionId,
            'path' => $option['path'],
            'period' => $period,
            'plan_id' => $planId,
            'currency' => $currency,
            'renewal' => $pricing['renewal'],
            'renewal_plan' => $pricing['renewal_plan'],
        ];
    }
}
