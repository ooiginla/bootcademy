import { formatCurrency } from '@/lib/money';
import type { ProgrammePricing } from '@/types/programme-pricing';

export type PricingSelection = {
    choices: string[];
    periodId: string;
    planId: string;
};
export const emptyPricingSelection: PricingSelection = {
    choices: [],
    periodId: '',
    planId: '',
};

export function resolveProgrammePricing(
    pricing: ProgrammePricing,
    selection: PricingSelection,
) {
    const fields: {
        label: string;
        choices: { value: string; label: string }[];
        selected: string;
    }[] = [];
    let candidates = pricing.options;
    for (const [depth, label] of pricing.levels.entries()) {
        const values = Array.from(
            new Set(
                candidates.flatMap((option) =>
                    option.path[depth] === undefined
                        ? []
                        : [option.path[depth]],
                ),
            ),
        );
        if (values.length === 0) break;
        const choices = values.map((value) => ({
            value: JSON.stringify(value),
            label: value,
        }));
        const terminal = candidates.find(
            (option) => option.path.length === depth,
        );
        if (terminal)
            choices.unshift({
                value: 'finish',
                label: 'Continue with this selection',
            });
        const requested = selection.choices[depth];
        const selected =
            choices.find((choice) => choice.value === requested)?.value ??
            (choices.length === 1 ? choices[0].value : '');
        fields.push({ label, choices, selected });
        if (!selected) {
            candidates = [];
            break;
        }
        if (selected === 'finish') {
            candidates = terminal ? [terminal] : [];
            break;
        }
        candidates = candidates.filter(
            (option) => JSON.stringify(option.path[depth]) === selected,
        );
    }
    const option = candidates.length === 1 ? candidates[0] : undefined;
    const schedule = pricing.schedules.find(
        (entry) => entry.id === option?.schedule_id,
    );
    const periods = schedule?.periods ?? [];
    const period =
        periods.find((entry) => entry.id === selection.periodId) ??
        (periods.length === 1 ? periods[0] : undefined);
    const plans = period?.plans ?? [];
    const plan =
        plans.find((entry) => entry.id === selection.planId) ??
        (plans.length === 1 ? plans[0] : undefined);

    return { fields, option, periods, period, plans, plan };
}

export function ProgrammePricingFields({
    pricing,
    selection,
    onChange,
    currency,
    inputClass,
}: {
    pricing: ProgrammePricing;
    selection: PricingSelection;
    onChange: (selection: PricingSelection) => void;
    currency: string;
    inputClass: string;
}) {
    const { fields, option, periods, period, plans, plan } =
        resolveProgrammePricing(pricing, selection);
    return (
        <>
            {fields.map(({ label, choices, selected }, index) => (
                <label key={label} className="grid gap-2 text-sm font-bold">
                    {label}
                    <select
                        required
                        className={inputClass}
                        value={selected}
                        onChange={(event) =>
                            onChange({
                                choices: [
                                    ...fields
                                        .slice(0, index)
                                        .map((field) => field.selected),
                                    event.target.value,
                                ],
                                periodId: '',
                                planId: '',
                            })
                        }
                    >
                        <option value="">Select {label.toLowerCase()}</option>
                        {choices.map((choice) => (
                            <option key={choice.value} value={choice.value}>
                                {choice.label}
                            </option>
                        ))}
                    </select>
                </label>
            ))}
            {option && (
                <label className="grid gap-2 text-sm font-bold">
                    {pricing.period_label}
                    <select
                        required
                        className={inputClass}
                        value={period?.id ?? ''}
                        onChange={(event) =>
                            onChange({
                                ...selection,
                                periodId: event.target.value,
                                planId: '',
                            })
                        }
                    >
                        <option value="">
                            Select {pricing.period_label.toLowerCase()}
                        </option>
                        {periods.map((entry) => (
                            <option key={entry.id} value={entry.id}>
                                {entry.label} ·{' '}
                                {formatCurrency(currency, entry.amount)}
                            </option>
                        ))}
                    </select>
                </label>
            )}
            {period && (
                <label className="grid gap-2 text-sm font-bold">
                    Payment plan
                    <select
                        required
                        className={inputClass}
                        value={plan?.id ?? ''}
                        onChange={(event) =>
                            onChange({
                                ...selection,
                                planId: event.target.value,
                            })
                        }
                    >
                        <option value="">Select a payment plan</option>
                        {plans.map((entry) => (
                            <option key={entry.id} value={entry.id}>
                                {entry.name}
                            </option>
                        ))}
                    </select>
                </label>
            )}
            <input
                type="hidden"
                name="pricing_option_id"
                value={option?.id ?? ''}
            />
            <input
                type="hidden"
                name="pricing_period_id"
                value={period?.id ?? ''}
            />
            <input
                type="hidden"
                name="pricing_plan_id"
                value={plan?.id ?? ''}
            />
            <input
                type="hidden"
                name="pricing_revision"
                value={pricing.revision ?? ''}
            />
        </>
    );
}
