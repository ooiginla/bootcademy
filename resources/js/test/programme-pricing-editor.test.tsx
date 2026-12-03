import { fireEvent, render, screen, within } from '@testing-library/react';
import type { ReactNode } from 'react';
import { beforeEach, expect, it, vi } from 'vitest';
import ProgrammePricingEditor from '@/components/programme-pricing-editor';
import type { PricingSetup } from '@/components/programme-pricing-editor';

const inertia = vi.hoisted(() => ({
    page: { url: '/app/programmes/1?tab=pricing' },
    put: vi.fn(),
    visit: vi.fn(),
}));
vi.mock('@inertiajs/react', () => ({
    usePage: () => inertia.page,
    router: { put: inertia.put, visit: inertia.visit },
    Link: ({ href, children }: { href: string; children: ReactNode }) => (
        <a href={href}>{children}</a>
    ),
}));

const setup: PricingSetup = {
    catalogue_version: 'revision',
    currency: 'NGN',
    accepts_year_round_applications: true,
    offerings: [],
    pricing: {
        levels: ['Category', 'Division', 'Lesson count'],
        period_label: 'Subscription',
        renewal: 'automatic',
        renewal_plan: 'same',
        options: [
            {
                id: 'early',
                path: ['Early Years', 'Individual', '8 lessons'],
                schedule_id: 'eight',
            },
        ],
        schedules: [
            {
                id: 'eight',
                name: '8 lessons per month',
                periods: [
                    {
                        id: 'monthly',
                        label: 'Monthly',
                        months: 1,
                        amount: '500',
                        plans: [
                            {
                                id: 'full',
                                name: 'Pay in full',
                                installments: [{ amount: '500', due_days: 0 }],
                            },
                        ],
                    },
                ],
            },
        ],
    },
};

beforeEach(() => {
    inertia.page.url = '/app/programmes/1?tab=pricing';
    vi.clearAllMocks();
});

it('shows only the resources at the current pricing level and links to each child', () => {
    const view = render(
        <ProgrammePricingEditor programmeId={1} setup={setup} />,
    );
    const option = screen.getByRole('link', { name: /Early Years/ });
    expect(option).toHaveAttribute(
        'href',
        '/app/programmes/1?tab=pricing&option=early',
    );
    expect(
        screen.queryByRole('button', { name: 'Add billing period' }),
    ).not.toBeInTheDocument();

    inertia.page.url = option.getAttribute('href')!;
    view.rerender(<ProgrammePricingEditor programmeId={1} setup={setup} />);
    const schedule = screen.getByRole('link', { name: /8 lessons per month/ });
    expect(schedule).toHaveAttribute(
        'href',
        '/app/programmes/1?tab=pricing&option=early&schedule=eight',
    );
    expect(screen.queryByText('Pay in full')).not.toBeInTheDocument();

    inertia.page.url = schedule.getAttribute('href')!;
    view.rerender(<ProgrammePricingEditor programmeId={1} setup={setup} />);
    const period = screen.getByRole('link', { name: /Monthly/ });
    expect(
        screen.getByRole('button', { name: 'Add billing period' }),
    ).toBeInTheDocument();
    expect(screen.queryByText('Pay in full')).not.toBeInTheDocument();

    inertia.page.url = period.getAttribute('href')!;
    view.rerender(<ProgrammePricingEditor programmeId={1} setup={setup} />);
    const plan = screen.getByRole('link', { name: /Pay in full/ });
    expect(
        screen.getByRole('button', { name: 'Add payment plan' }),
    ).toBeInTheDocument();
    expect(screen.queryByRole('table')).not.toBeInTheDocument();

    inertia.page.url = plan.getAttribute('href')!;
    view.rerender(<ProgrammePricingEditor programmeId={1} setup={setup} />);
    expect(screen.getByRole('table')).toBeInTheDocument();
    expect(
        screen.getByRole('button', { name: 'Edit plan' }),
    ).toBeInTheDocument();
});

it('saves a new option without a schedule and opens its detail', () => {
    render(<ProgrammePricingEditor programmeId={1} setup={setup} />);
    fireEvent.click(screen.getByRole('button', { name: 'Create option' }));
    const dialog = within(screen.getByRole('dialog'));
    fireEvent.change(dialog.getByLabelText('Category'), {
        target: { value: 'Upper Primary' },
    });
    fireEvent.change(dialog.getByLabelText('Division'), {
        target: { value: 'Group' },
    });
    fireEvent.change(dialog.getByLabelText('Lesson count'), {
        target: { value: '12 lessons' },
    });
    fireEvent.click(dialog.getByRole('button', { name: 'Create option' }));

    const [url, payload, callbacks] = inertia.put.mock.calls[0];
    expect(url).toBe('/app/programmes/1/pricing');
    expect(payload.pricing.options[1]).toMatchObject({
        path: ['Upper Primary', 'Group', '12 lessons'],
        schedule_id: null,
    });
    callbacks.onSuccess();
    expect(inertia.visit).toHaveBeenCalledWith(
        `/app/programmes/1?tab=pricing&option=${payload.pricing.options[1].id}`,
    );
});

it('keeps level names in their own view', () => {
    render(
        <ProgrammePricingEditor programmeId={1} setup={setup} mode="levels" />,
    );
    expect(screen.getByRole('textbox', { name: 'Level 1' })).toHaveValue(
        'Category',
    );
    expect(
        screen.getByRole('button', { name: 'Remove last level' }),
    ).toBeDisabled();
    expect(
        screen.queryByRole('button', { name: 'Create option' }),
    ).not.toBeInTheDocument();
});
