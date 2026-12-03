import { fireEvent, render, screen } from '@testing-library/react';
import { useState } from 'react';
import { expect, it } from 'vitest';
import {
    emptyPricingSelection,
    ProgrammePricingFields,
} from '@/components/public-site/programme-pricing-fields';
import type { ProgrammePricing } from '@/types/programme-pricing';

const pricing: ProgrammePricing = {
    levels: ['Category', 'Division', 'Lesson count'],
    period_label: 'Subscription',
    renewal: 'automatic',
    renewal_plan: 'same',
    options: [
        {
            id: 'a',
            path: ['Early Years', 'Individual', '8 lessons'],
            schedule_id: 'standard',
        },
        {
            id: 'b',
            path: ['Early Years', 'Individual', '12 lessons'],
            schedule_id: 'standard',
        },
        { id: 'c', path: ['Upper Primary', 'Group'], schedule_id: 'standard' },
    ],
    schedules: [
        {
            id: 'standard',
            name: 'Standard',
            periods: [
                {
                    id: 'quarter',
                    label: 'Quarterly',
                    amount: '4000',
                    months: 3,
                    plans: [
                        {
                            id: 'full',
                            name: 'Pay in full',
                            installments: [{ amount: '4000', due_days: 0 }],
                        },
                    ],
                },
            ],
        },
    ],
};

function ApplicationOptions() {
    const [selection, setSelection] = useState(emptyPricingSelection);

    return (
        <form aria-label="Application">
            <ProgrammePricingFields
                pricing={pricing}
                selection={selection}
                onChange={setSelection}
                currency="NGN"
                inputClass=""
            />
        </form>
    );
}

it('shows only eligible descendants and clears or updates the selection when the path changes', () => {
    render(<ApplicationOptions />);
    const form = screen.getByRole<HTMLFormElement>('form', {
        name: 'Application',
    });
    expect(
        screen.queryByRole('combobox', { name: 'Division' }),
    ).not.toBeInTheDocument();
    fireEvent.change(screen.getByRole('combobox', { name: 'Category' }), {
        target: { value: '"Early Years"' },
    });
    expect(screen.getByRole('combobox', { name: 'Division' })).toHaveValue(
        '"Individual"',
    );
    expect(
        screen.queryByRole('option', { name: 'Group' }),
    ).not.toBeInTheDocument();
    expect(new FormData(form).get('pricing_option_id')).toBe('');
    fireEvent.change(screen.getByRole('combobox', { name: 'Lesson count' }), {
        target: { value: '"12 lessons"' },
    });
    expect(new FormData(form).get('pricing_option_id')).toBe('b');
    expect(new FormData(form).get('pricing_plan_id')).toBe('full');
    fireEvent.change(screen.getByRole('combobox', { name: 'Category' }), {
        target: { value: '"Upper Primary"' },
    });
    expect(screen.getByRole('combobox', { name: 'Division' })).toHaveValue(
        '"Group"',
    );
    expect(
        screen.queryByRole('combobox', { name: 'Lesson count' }),
    ).not.toBeInTheDocument();
    expect(new FormData(form).get('pricing_option_id')).toBe('c');
});
