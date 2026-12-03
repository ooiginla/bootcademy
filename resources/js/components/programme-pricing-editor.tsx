import { Link, router, usePage } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import {
    OptionFields,
    PeriodFields,
    PlanFields,
    PricingBlank,
    PricingDialog,
    PricingErrors,
    PricingRow,
    pricingField,
    pricingSelect,
    readOptionPath,
    textValue,
} from '@/components/programme-pricing-controls';
import type { SaveCallbacks } from '@/components/programme-pricing-controls';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatCurrency } from '@/lib/money';
import type {
    PricingOption,
    PricingPeriod,
    PricingPlan,
    PricingSchedule,
    ProgrammePricing,
} from '@/types/programme-pricing';

type OfferingChoices = Record<string, string | null>;
export type PricingSetup = {
    pricing: ProgrammePricing | null;
    catalogue_version: string;
    accepts_year_round_applications: boolean;
    currency: string;
    offerings: { id: number; label: string; options: OfferingChoices | null }[];
};
type SaveDraft = {
    pricing: ProgrammePricing;
    accepts_year_round_applications?: boolean;
    offerings?: Record<string, OfferingChoices | null>;
};
type Save = (
    draft: SaveDraft,
    callbacks: SaveCallbacks,
    destination?: string,
) => void;

const blankPricing: ProgrammePricing = {
    levels: [],
    options: [],
    schedules: [],
    period_label: 'Billing period',
    renewal: 'manual',
    renewal_plan: 'same',
};
const optionName = (option: PricingOption) =>
    option.path.join(' → ') || 'Standard option';
const periodLength = (period: PricingPeriod) =>
    Number(period.months) === 0
        ? 'One-off'
        : `${period.months} ${Number(period.months) === 1 ? 'month' : 'months'}`;
const periodReady = (period: PricingPeriod) => period.plans.length > 0;
const amountCount = (count: number, name: string) =>
    `${count} ${name}${count === 1 ? '' : 's'}`;
const replaceSchedule = (
    pricing: ProgrammePricing,
    schedule: PricingSchedule,
) => ({
    ...pricing,
    schedules: pricing.schedules.map((entry) =>
        entry.id === schedule.id ? schedule : entry,
    ),
});
const replacePeriod = (schedule: PricingSchedule, period: PricingPeriod) => ({
    ...schedule,
    periods: schedule.periods.map((entry) =>
        entry.id === period.id ? period : entry,
    ),
});

function Heading({
    title,
    description,
    actions,
}: {
    title: string;
    description?: string;
    actions?: ReactNode;
}) {
    return (
        <header className="flex flex-wrap items-start justify-between gap-3">
            <div className="min-w-0">
                <h2 className="text-xl font-semibold tracking-tight break-words">
                    {title}
                </h2>
                {description && (
                    <p className="mt-1 text-sm text-muted-foreground">
                        {description}
                    </p>
                )}
            </div>
            {actions && (
                <div className="flex flex-wrap items-center gap-2">
                    {actions}
                </div>
            )}
        </header>
    );
}

function Levels({ pricing, save }: { pricing: ProgrammePricing; save: Save }) {
    const [levels, setLevels] = useState(pricing.levels);
    const [errors, setErrors] = useState<string[]>([]);
    const [busy, setBusy] = useState(false);
    const inUseDepth = Math.max(
        0,
        ...pricing.options.map((option) => option.path.length),
    );
    const changed = JSON.stringify(levels) !== JSON.stringify(pricing.levels);

    return (
        <section className="max-w-2xl space-y-4">
            <Heading
                title="Option levels"
                description="Name the fields applicants see and set their order. Enter the values for each combination on the Options & Pricing tab."
            />
            <form
                className="space-y-4 rounded-lg border p-4 sm:p-5"
                onSubmit={(event) => {
                    event.preventDefault();
                    setBusy(true);
                    setErrors([]);
                    save(
                        {
                            pricing: {
                                ...pricing,
                                levels: levels.map((level) => level.trim()),
                            },
                        },
                        {
                            onSuccess: () => undefined,
                            onError: (messages) =>
                                setErrors(Object.values(messages)),
                            onFinish: () => setBusy(false),
                        },
                    );
                }}
            >
                <PricingErrors errors={errors} />
                {levels.length === 0 && (
                    <p className="text-sm text-muted-foreground">
                        This programme currently uses a standard option without
                        levels.
                    </p>
                )}
                {levels.map((level, index) => (
                    <div key={index} className="flex flex-wrap items-end gap-2">
                        <label className={`${pricingField} min-w-40 flex-1`}>
                            Level {index + 1}
                            <Input
                                required
                                maxLength={60}
                                placeholder="e.g. Category"
                                value={level}
                                onChange={(event) =>
                                    setLevels((current) =>
                                        current.map((entry, depth) =>
                                            depth === index
                                                ? event.target.value
                                                : entry,
                                        ),
                                    )
                                }
                            />
                        </label>
                        {index === levels.length - 1 && (
                            <Button
                                type="button"
                                variant="outline"
                                disabled={busy || inUseDepth > index}
                                onClick={() =>
                                    setLevels((current) => current.slice(0, -1))
                                }
                            >
                                Remove last level
                            </Button>
                        )}
                    </div>
                ))}
                {levels.length > 0 && inUseDepth === levels.length && (
                    <p className="text-xs text-muted-foreground">
                        The last level is in use. Shorten the options that use
                        it before you remove it.
                    </p>
                )}
                <div className="flex flex-wrap gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        disabled={busy || levels.length >= 12}
                        onClick={() => setLevels((current) => [...current, ''])}
                    >
                        Add level
                    </Button>
                    <Button type="submit" disabled={busy || !changed}>
                        Save levels
                    </Button>
                </div>
            </form>
        </section>
    );
}

function Settings({
    pricing,
    setup,
    save,
}: {
    pricing: ProgrammePricing;
    setup: PricingSetup;
    save: Save;
}) {
    return (
        <div className="space-y-5">
            <Heading
                title="Enrolment & cycles"
                description="Manage year-round applications, renewals, and cycle-specific availability."
            />
            <section className="space-y-3 rounded-lg border p-4">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <h3 className="font-semibold">
                        Application and renewal settings
                    </h3>
                    <PricingDialog
                        trigger="Edit settings"
                        title="Application and renewal settings"
                        description="These settings apply to new applications."
                        onSubmit={(data, callbacks) =>
                            save(
                                {
                                    accepts_year_round_applications:
                                        data.has('year-round'),
                                    pricing: {
                                        ...pricing,
                                        period_label: textValue(
                                            data,
                                            'period-label',
                                        ),
                                        renewal:
                                            textValue(data, 'renewal') ===
                                            'automatic'
                                                ? 'automatic'
                                                : 'manual',
                                        renewal_plan:
                                            textValue(data, 'renewal-plan') ===
                                            'choose'
                                                ? 'choose'
                                                : 'same',
                                    },
                                },
                                callbacks,
                            )
                        }
                    >
                        <label className="flex items-center gap-2 text-sm">
                            <input
                                name="year-round"
                                type="checkbox"
                                defaultChecked={
                                    setup.accepts_year_round_applications
                                }
                            />
                            Accept year-round applications
                        </label>
                        <label className={pricingField}>
                            Billing period field label
                            <Input
                                name="period-label"
                                required
                                maxLength={60}
                                defaultValue={pricing.period_label}
                            />
                        </label>
                        <label className={pricingField}>
                            Renewal
                            <select
                                name="renewal"
                                className={pricingSelect}
                                defaultValue={pricing.renewal}
                            >
                                <option value="manual">
                                    Wait for confirmation
                                </option>
                                <option value="automatic">
                                    Automatically issue the next invoice
                                </option>
                            </select>
                        </label>
                        <label className={pricingField}>
                            Payment plan at renewal
                            <select
                                name="renewal-plan"
                                className={pricingSelect}
                                defaultValue={pricing.renewal_plan}
                            >
                                <option value="same">
                                    Use the current payment plan
                                </option>
                                <option value="choose">
                                    Ask the applicant to choose before invoicing
                                </option>
                            </select>
                        </label>
                    </PricingDialog>
                </div>
                <dl className="grid gap-3 text-sm sm:grid-cols-3">
                    <div>
                        <dt className="text-muted-foreground">
                            Year-round applications
                        </dt>
                        <dd>
                            {setup.accepts_year_round_applications
                                ? 'Enabled'
                                : 'Disabled'}
                        </dd>
                    </div>
                    <div>
                        <dt className="text-muted-foreground">Renewal</dt>
                        <dd>
                            {pricing.renewal === 'automatic'
                                ? 'Automatic invoicing'
                                : 'On confirmation'}
                        </dd>
                    </div>
                    <div>
                        <dt className="text-muted-foreground">
                            Payment plan at renewal
                        </dt>
                        <dd>
                            {pricing.renewal_plan === 'choose'
                                ? 'Applicant chooses'
                                : 'Reuse current plan'}
                        </dd>
                    </div>
                </dl>
            </section>
            <section className="space-y-3">
                <h3 className="font-semibold">Cycle offerings</h3>
                {setup.offerings.length === 0 && (
                    <PricingBlank>
                        This programme has no active cycle offerings.
                    </PricingBlank>
                )}
                {setup.offerings.map((offering) => (
                    <div
                        key={offering.id}
                        className="flex flex-wrap items-center justify-between gap-3 rounded-lg border p-4"
                    >
                        <div>
                            <p className="font-medium">{offering.label}</p>
                            <p className="text-sm text-muted-foreground">
                                {offering.options === null
                                    ? 'Uses cycle pricing'
                                    : amountCount(
                                          Object.keys(offering.options).length,
                                          'programme option',
                                      )}
                            </p>
                        </div>
                        <PricingDialog
                            trigger="Edit cycle options"
                            title={offering.label}
                            description="Choose which programme options are available in this cycle. You can assign a different schedule for an option here."
                            onSubmit={(data, callbacks) => {
                                const options: OfferingChoices | null =
                                    data.has('programme-pricing') ? {} : null;
                                if (options)
                                    for (const option of pricing.options) {
                                        const schedule = textValue(
                                            data,
                                            option.id,
                                        );
                                        if (
                                            schedule &&
                                            schedule !== 'unavailable'
                                        )
                                            options[option.id] =
                                                schedule === 'default'
                                                    ? null
                                                    : schedule;
                                    }
                                save(
                                    {
                                        pricing,
                                        offerings: { [offering.id]: options },
                                    },
                                    callbacks,
                                );
                            }}
                        >
                            <label className="flex items-center gap-2 text-sm">
                                <input
                                    name="programme-pricing"
                                    type="checkbox"
                                    defaultChecked={offering.options !== null}
                                />
                                Use programme pricing for this cycle
                            </label>
                            {pricing.options.map((option) => (
                                <label key={option.id} className={pricingField}>
                                    {optionName(option)}
                                    <select
                                        name={option.id}
                                        className={pricingSelect}
                                        defaultValue={
                                            offering.options &&
                                            Object.hasOwn(
                                                offering.options,
                                                option.id,
                                            )
                                                ? (offering.options[
                                                      option.id
                                                  ] ?? 'default')
                                                : 'unavailable'
                                        }
                                    >
                                        <option value="unavailable">
                                            Unavailable in this cycle
                                        </option>
                                        <option value="default">
                                            Use the option’s price schedule
                                        </option>
                                        {pricing.schedules.map((schedule) => (
                                            <option
                                                key={schedule.id}
                                                value={schedule.id}
                                            >
                                                {schedule.name}
                                            </option>
                                        ))}
                                    </select>
                                </label>
                            ))}
                        </PricingDialog>
                    </div>
                ))}
            </section>
        </div>
    );
}

export default function ProgrammePricingEditor({
    programmeId,
    setup,
    mode = 'pricing',
}: {
    programmeId: number;
    setup: PricingSetup;
    mode?: 'levels' | 'pricing';
}) {
    const pricing = setup.pricing ?? blankPricing;
    const params = new URL(usePage().url, 'http://localhost').searchParams;
    const base = `/app/programmes/${programmeId}`;
    const href = (scope: Record<string, string> = {}) =>
        `${base}?${new URLSearchParams({ tab: 'pricing', ...scope })}`;
    const save: Save = (draft, callbacks, destination) => {
        router.put(
            `${base}/pricing`,
            {
                catalogue_version: setup.catalogue_version,
                accepts_year_round_applications:
                    setup.accepts_year_round_applications,
                offerings: {},
                ...draft,
            },
            {
                preserveScroll: true,
                onError: callbacks.onError,
                onFinish: callbacks.onFinish,
                onSuccess: () => {
                    callbacks.onSuccess();
                    if (destination) router.visit(destination);
                },
            },
        );
    };
    if (mode === 'levels')
        return (
            <Levels
                key={setup.catalogue_version}
                pricing={pricing}
                save={save}
            />
        );

    const option = pricing.options.find(
        (entry) => entry.id === params.get('option'),
    );
    const assigned = pricing.schedules.find(
        (entry) => entry.id === option?.schedule_id,
    );
    const schedule = option
        ? pricing.schedules.find((entry) => entry.id === params.get('schedule'))
        : undefined;
    const period = schedule?.periods.find(
        (entry) => entry.id === params.get('period'),
    );
    const plan = period?.plans.find((entry) => entry.id === params.get('plan'));
    const settings = params.get('section') === 'settings';
    const optionScope: Record<string, string> = option
        ? { option: option.id }
        : {};
    const scheduleScope: Record<string, string> = schedule
        ? { ...optionScope, schedule: schedule.id }
        : optionScope;
    const periodScope: Record<string, string> = period
        ? { ...scheduleScope, period: period.id }
        : scheduleScope;
    const breadcrumbs = [
        ...(option
            ? [{ name: optionName(option), to: href(optionScope) }]
            : []),
        ...(schedule ? [{ name: schedule.name, to: href(scheduleScope) }] : []),
        ...(period ? [{ name: period.label, to: href(periodScope) }] : []),
        ...(plan
            ? [{ name: plan.name, to: href({ ...periodScope, plan: plan.id }) }]
            : []),
        ...(settings
            ? [
                  {
                      name: 'Enrolment & cycles',
                      to: href({ section: 'settings' }),
                  },
              ]
            : []),
    ];
    const pathFields = (path: string[]) => (
        <OptionFields
            levels={pricing.levels}
            existingPaths={pricing.options.map((entry) => entry.path)}
            path={path}
        />
    );

    const saveOption = (
        data: FormData,
        callbacks: SaveCallbacks,
        existing?: PricingOption,
    ) => {
        const entry = {
            id: existing?.id ?? crypto.randomUUID(),
            path: readOptionPath(data, pricing.levels),
            schedule_id: existing?.schedule_id ?? null,
        };
        if (entry.path.includes('')) {
            callbacks.onError({
                path: 'Fill the earlier levels before adding a deeper value.',
            });
            callbacks.onFinish();
            return;
        }
        save(
            {
                pricing: {
                    ...pricing,
                    options: existing
                        ? pricing.options.map((item) =>
                              item.id === existing.id ? entry : item,
                          )
                        : [...pricing.options, entry],
                },
            },
            callbacks,
            existing ? undefined : href({ option: entry.id }),
        );
    };
    const assignSchedule = (id: string | null) =>
        pricing.options.map((entry) =>
            entry.id === option?.id ? { ...entry, schedule_id: id } : entry,
        );
    const optionUseCount = (id: string) =>
        pricing.options.filter((entry) => entry.schedule_id === id).length;
    const cycleUseCount = (id: string) =>
        setup.offerings.filter((offering) =>
            Object.values(offering.options ?? {}).includes(id),
        ).length;

    function renderPlan(
        current: PricingPlan,
        currentPeriod: PricingPeriod,
        currentSchedule: PricingSchedule,
    ) {
        return (
            <>
                <Heading
                    title={current.name}
                    description={`${currentPeriod.label} · ${formatCurrency(setup.currency, currentPeriod.amount)} per invoice`}
                    actions={
                        <>
                            <PricingDialog
                                trigger="Edit plan"
                                title="Edit payment plan"
                                description={currentPeriod.label}
                                onSubmit={(data, callbacks) =>
                                    savePlan(
                                        currentPeriod,
                                        currentSchedule,
                                        data,
                                        callbacks,
                                        current,
                                    )
                                }
                            >
                                <PlanFields
                                    plan={current}
                                    period={currentPeriod}
                                    currency={setup.currency}
                                />
                            </PricingDialog>
                            <PricingDialog
                                trigger="Remove plan"
                                title="Remove this payment plan?"
                                description={
                                    currentPeriod.plans.length === 1
                                        ? 'This is the last payment plan. The period will be hidden from new applicants until you add a plan.'
                                        : 'New applicants will no longer be able to select this payment plan.'
                                }
                                submitLabel="Remove plan"
                                variant="ghost"
                                onSubmit={(_, callbacks) =>
                                    save(
                                        {
                                            pricing: replaceSchedule(
                                                pricing,
                                                replacePeriod(currentSchedule, {
                                                    ...currentPeriod,
                                                    plans: currentPeriod.plans.filter(
                                                        (entry) =>
                                                            entry.id !==
                                                            current.id,
                                                    ),
                                                }),
                                            ),
                                        },
                                        callbacks,
                                        href(periodScope),
                                    )
                                }
                            />
                        </>
                    }
                />
                <div className="overflow-x-auto rounded-lg border">
                    <table className="w-full text-left text-sm">
                        <thead className="bg-muted/50 text-muted-foreground">
                            <tr>
                                <th className="px-4 py-3">Instalment</th>
                                <th className="px-4 py-3">Due</th>
                                <th className="px-4 py-3 text-right">Amount</th>
                            </tr>
                        </thead>
                        <tbody>
                            {current.installments.map((entry, index) => (
                                <tr key={index} className="border-t">
                                    <td className="px-4 py-3 font-medium">
                                        {index + 1}
                                    </td>
                                    <td className="px-4 py-3">
                                        {Number(entry.due_days) === 0
                                            ? 'When the period starts'
                                            : `${amountCount(Number(entry.due_days), 'day')} after the period starts`}
                                    </td>
                                    <td className="px-4 py-3 text-right">
                                        {formatCurrency(
                                            setup.currency,
                                            entry.amount,
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </>
        );
    }

    function savePlan(
        current: PricingPeriod,
        currentSchedule: PricingSchedule,
        data: FormData,
        callbacks: SaveCallbacks,
        existing?: PricingPlan,
    ) {
        const entry = {
            id: existing?.id ?? crypto.randomUUID(),
            name: textValue(data, 'name'),
            installments: Array.from(
                { length: Number(data.get('installment-count')) },
                (_, index) => ({
                    amount: textValue(data, `amount-${index}`),
                    due_days: Number(data.get(`days-${index}`)),
                }),
            ),
        };
        const next = {
            ...current,
            plans: existing
                ? current.plans.map((item) =>
                      item.id === entry.id ? entry : item,
                  )
                : [...current.plans, entry],
        };
        save(
            {
                pricing: replaceSchedule(
                    pricing,
                    replacePeriod(currentSchedule, next),
                ),
            },
            callbacks,
            existing ? undefined : href({ ...periodScope, plan: entry.id }),
        );
    }

    function renderPeriod(
        current: PricingPeriod,
        currentSchedule: PricingSchedule,
    ) {
        return (
            <>
                <Heading
                    title={current.label}
                    description={`${periodLength(current)} · ${formatCurrency(setup.currency, current.amount)}`}
                    actions={
                        <>
                            <PricingDialog
                                trigger="Edit period"
                                title="Edit billing period"
                                description="Set the duration and price for this period."
                                onSubmit={(data, callbacks) => {
                                    const amount = textValue(data, 'amount');
                                    const next = {
                                        ...current,
                                        label: textValue(data, 'label'),
                                        months: Number(data.get('months')),
                                        amount,
                                        plans:
                                            Number(amount) ===
                                            Number(current.amount)
                                                ? current.plans
                                                : current.plans.map(
                                                      (entry) => ({
                                                          ...entry,
                                                          installments:
                                                              entry.installments.map(
                                                                  (
                                                                      row,
                                                                      index,
                                                                  ) => ({
                                                                      ...row,
                                                                      amount:
                                                                          entry
                                                                              .installments
                                                                              .length ===
                                                                          1
                                                                              ? amount
                                                                              : textValue(
                                                                                    data,
                                                                                    `${entry.id}-amount-${index}`,
                                                                                ),
                                                                  }),
                                                              ),
                                                      }),
                                                  ),
                                    };
                                    save(
                                        {
                                            pricing: replaceSchedule(
                                                pricing,
                                                replacePeriod(
                                                    currentSchedule,
                                                    next,
                                                ),
                                            ),
                                        },
                                        callbacks,
                                    );
                                }}
                            >
                                <PeriodFields
                                    period={current}
                                    currency={setup.currency}
                                />
                            </PricingDialog>
                            <PricingDialog
                                trigger="Remove period"
                                title="Remove this billing period?"
                                description="This removes the period and its payment plans from this schedule for new applications."
                                submitLabel="Remove period"
                                variant="ghost"
                                onSubmit={(_, callbacks) =>
                                    save(
                                        {
                                            pricing: replaceSchedule(pricing, {
                                                ...currentSchedule,
                                                periods:
                                                    currentSchedule.periods.filter(
                                                        (entry) =>
                                                            entry.id !==
                                                            current.id,
                                                    ),
                                            }),
                                        },
                                        callbacks,
                                        href(scheduleScope),
                                    )
                                }
                            />
                        </>
                    }
                />
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <h3 className="font-semibold">Payment plans</h3>
                    <PricingDialog
                        trigger="Add payment plan"
                        title="Add payment plan"
                        description={`Instalments must add up to ${formatCurrency(setup.currency, current.amount)}.`}
                        submitLabel="Create payment plan"
                        variant="default"
                        onSubmit={(data, callbacks) =>
                            savePlan(current, currentSchedule, data, callbacks)
                        }
                    >
                        <PlanFields
                            period={current}
                            currency={setup.currency}
                        />
                    </PricingDialog>
                </div>
                {current.plans.map((entry) => (
                    <PricingRow
                        key={entry.id}
                        href={href({ ...periodScope, plan: entry.id })}
                        name={entry.name}
                        detail={amountCount(
                            entry.installments.length,
                            'instalment',
                        )}
                    />
                ))}
                {current.plans.length === 0 && (
                    <PricingBlank>
                        Add a payment plan to make this billing period available
                        to applicants.
                    </PricingBlank>
                )}
            </>
        );
    }

    function renderSchedule(current: PricingSchedule) {
        const optionCount = optionUseCount(current.id);
        const cycleCount = cycleUseCount(current.id);
        const assignedHere = current.id === assigned?.id;
        return (
            <>
                <Heading
                    title={current.name}
                    description={`Used by ${amountCount(optionCount, 'programme option')}${cycleCount ? ` and ${amountCount(cycleCount, 'cycle offering')}` : ''}.`}
                    actions={
                        <>
                            <PricingDialog
                                trigger="Rename schedule"
                                title="Rename price schedule"
                                description="Give this schedule a name the academy can recognise."
                                onSubmit={(data, callbacks) =>
                                    save(
                                        {
                                            pricing: replaceSchedule(pricing, {
                                                ...current,
                                                name: textValue(data, 'name'),
                                            }),
                                        },
                                        callbacks,
                                    )
                                }
                            >
                                <label className={pricingField}>
                                    Schedule name
                                    <Input
                                        name="name"
                                        defaultValue={current.name}
                                        required
                                        maxLength={100}
                                    />
                                </label>
                            </PricingDialog>
                            {!assignedHere && (
                                <PricingDialog
                                    trigger="Assign to this option"
                                    title="Assign this schedule?"
                                    description="This schedule will set the prices for new applications to this option."
                                    submitLabel="Assign schedule"
                                    variant="default"
                                    disabled={
                                        !current.periods.some(periodReady)
                                    }
                                    onSubmit={(_, callbacks) =>
                                        save(
                                            {
                                                pricing: {
                                                    ...pricing,
                                                    options: assignSchedule(
                                                        current.id,
                                                    ),
                                                },
                                            },
                                            callbacks,
                                        )
                                    }
                                />
                            )}
                            {optionCount === (assignedHere ? 1 : 0) &&
                                cycleCount === 0 && (
                                    <PricingDialog
                                        trigger="Remove schedule"
                                        title="Remove this price schedule?"
                                        description={
                                            assignedHere
                                                ? 'Its periods and payment plans will be removed. This option will need another schedule.'
                                                : 'This removes the unassigned schedule, its periods and payment plans.'
                                        }
                                        submitLabel="Remove schedule"
                                        variant="ghost"
                                        onSubmit={(_, callbacks) =>
                                            save(
                                                {
                                                    pricing: {
                                                        ...pricing,
                                                        options: assignedHere
                                                            ? assignSchedule(
                                                                  null,
                                                              )
                                                            : pricing.options,
                                                        schedules:
                                                            pricing.schedules.filter(
                                                                (entry) =>
                                                                    entry.id !==
                                                                    current.id,
                                                            ),
                                                    },
                                                },
                                                callbacks,
                                                href(optionScope),
                                            )
                                        }
                                    />
                                )}
                        </>
                    }
                />
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <h3 className="font-semibold">Billing periods</h3>
                    <PricingDialog
                        trigger="Add billing period"
                        title="Add billing period"
                        description="Set the price for this period. You’ll add its payment plans next."
                        submitLabel="Create billing period"
                        variant="default"
                        onSubmit={(data, callbacks) => {
                            const entry = {
                                id: crypto.randomUUID(),
                                label: textValue(data, 'label'),
                                months: Number(data.get('months')),
                                amount: textValue(data, 'amount'),
                                plans: [],
                            };
                            save(
                                {
                                    pricing: replaceSchedule(pricing, {
                                        ...current,
                                        periods: [...current.periods, entry],
                                    }),
                                },
                                callbacks,
                                href({ ...scheduleScope, period: entry.id }),
                            );
                        }}
                    >
                        <PeriodFields currency={setup.currency} />
                    </PricingDialog>
                </div>
                {current.periods.map((entry) => (
                    <PricingRow
                        key={entry.id}
                        href={href({ ...scheduleScope, period: entry.id })}
                        name={entry.label}
                        detail={`${periodLength(entry)} · ${formatCurrency(setup.currency, entry.amount)} · ${amountCount(entry.plans.length, 'payment plan')}`}
                        end={
                            !periodReady(entry) && (
                                <Badge variant="secondary">Draft</Badge>
                            )
                        }
                    />
                ))}
                {current.periods.length === 0 && (
                    <PricingBlank>
                        Add the first billing period, such as Monthly or
                        Quarterly.
                    </PricingBlank>
                )}
            </>
        );
    }

    function renderOption(current: PricingOption) {
        const unassigned = pricing.schedules.filter(
            (entry) =>
                optionUseCount(entry.id) === 0 && cycleUseCount(entry.id) === 0,
        );
        const reusable = pricing.schedules.filter(
            (entry) =>
                entry.id !== assigned?.id &&
                (!assigned?.periods.some(periodReady) ||
                    entry.periods.some(periodReady)),
        );
        return (
            <>
                <Heading
                    title={optionName(current)}
                    description="Manage the price schedule for this option."
                    actions={
                        <>
                            <PricingDialog
                                trigger="Edit option"
                                title="Edit programme option"
                                description="Change the values for this option."
                                onSubmit={(data, callbacks) =>
                                    saveOption(data, callbacks, current)
                                }
                            >
                                {pathFields(current.path)}
                            </PricingDialog>
                            <PricingDialog
                                trigger="Remove option"
                                title="Remove this option?"
                                description="This option will no longer appear for new applications. Its price schedule remains available to other options."
                                submitLabel="Remove option"
                                variant="ghost"
                                onSubmit={(_, callbacks) => {
                                    const offerings: Record<
                                        string,
                                        OfferingChoices
                                    > = {};
                                    for (const offering of setup.offerings) {
                                        if (
                                            offering.options &&
                                            Object.hasOwn(
                                                offering.options,
                                                current.id,
                                            )
                                        ) {
                                            offerings[offering.id] =
                                                Object.fromEntries(
                                                    Object.entries(
                                                        offering.options,
                                                    ).filter(
                                                        ([id]) =>
                                                            id !== current.id,
                                                    ),
                                                );
                                        }
                                    }
                                    save(
                                        {
                                            pricing: {
                                                ...pricing,
                                                options: pricing.options.filter(
                                                    (entry) =>
                                                        entry.id !== current.id,
                                                ),
                                            },
                                            offerings,
                                        },
                                        callbacks,
                                        href(),
                                    );
                                }}
                            />
                        </>
                    }
                />
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <h3 className="font-semibold">Price schedule</h3>
                    <div className="flex flex-wrap gap-2">
                        {reusable.length > 0 && (
                            <PricingDialog
                                trigger={
                                    assigned
                                        ? 'Change assigned schedule'
                                        : 'Use existing schedule'
                                }
                                title="Use an existing schedule"
                                description="Link this option to a schedule already used in the programme."
                                submitLabel="Assign schedule"
                                onSubmit={(data, callbacks) =>
                                    save(
                                        {
                                            pricing: {
                                                ...pricing,
                                                options: assignSchedule(
                                                    textValue(data, 'schedule'),
                                                ),
                                            },
                                        },
                                        callbacks,
                                    )
                                }
                            >
                                <label className={pricingField}>
                                    Price schedule
                                    <select
                                        name="schedule"
                                        className={pricingSelect}
                                        required
                                        defaultValue=""
                                    >
                                        <option value="">
                                            Select a schedule
                                        </option>
                                        {reusable.map((entry) => (
                                            <option
                                                key={entry.id}
                                                value={entry.id}
                                            >
                                                {entry.name}
                                            </option>
                                        ))}
                                    </select>
                                </label>
                            </PricingDialog>
                        )}
                        <PricingDialog
                            trigger={
                                assigned
                                    ? 'Create draft schedule'
                                    : 'Create price schedule'
                            }
                            title="Create price schedule"
                            description={
                                assigned
                                    ? 'Build the draft before assigning it to this option. The current schedule stays in use until you assign the replacement.'
                                    : 'Name the schedule. You’ll add its billing periods next.'
                            }
                            submitLabel="Create schedule"
                            variant={assigned ? 'outline' : 'default'}
                            onSubmit={(data, callbacks) => {
                                const entry = {
                                    id: crypto.randomUUID(),
                                    name: textValue(data, 'name'),
                                    periods: [],
                                };
                                save(
                                    {
                                        pricing: {
                                            ...pricing,
                                            options: assigned
                                                ? pricing.options
                                                : assignSchedule(entry.id),
                                            schedules: [
                                                ...pricing.schedules,
                                                entry,
                                            ],
                                        },
                                    },
                                    callbacks,
                                    href({
                                        ...optionScope,
                                        schedule: entry.id,
                                    }),
                                );
                            }}
                        >
                            <label className={pricingField}>
                                Schedule name
                                <Input
                                    name="name"
                                    required
                                    maxLength={100}
                                    placeholder="e.g. 8 lessons per month"
                                />
                            </label>
                        </PricingDialog>
                    </div>
                </div>
                {assigned ? (
                    <PricingRow
                        href={href({ ...optionScope, schedule: assigned.id })}
                        name={assigned.name}
                        detail={amountCount(
                            assigned.periods.length,
                            'billing period',
                        )}
                        end={
                            !assigned.periods.some(periodReady) && (
                                <Badge variant="secondary">Draft</Badge>
                            )
                        }
                    />
                ) : (
                    <PricingBlank>
                        Create or assign a schedule to price this option.
                    </PricingBlank>
                )}
                {unassigned.length > 0 && (
                    <details className="space-y-2 rounded-lg border p-3">
                        <summary className="cursor-pointer text-sm font-medium">
                            Unassigned schedules
                        </summary>
                        {unassigned.map((entry) => (
                            <PricingRow
                                key={entry.id}
                                href={href({
                                    ...optionScope,
                                    schedule: entry.id,
                                })}
                                name={entry.name}
                                detail={amountCount(
                                    entry.periods.length,
                                    'billing period',
                                )}
                                end={
                                    <Badge variant="secondary">
                                        Unassigned
                                    </Badge>
                                }
                            />
                        ))}
                    </details>
                )}
            </>
        );
    }

    return (
        <div className="space-y-4">
            <nav
                aria-label="Pricing breadcrumb"
                className="flex flex-wrap items-center gap-2 text-sm text-muted-foreground"
            >
                <Link
                    href={href()}
                    className="font-medium hover:text-foreground"
                >
                    Options
                </Link>
                {breadcrumbs.map(({ name, to }, index) => (
                    <span className="inline-flex items-center gap-2" key={to}>
                        <ChevronRight className="size-3" aria-hidden />
                        {index === breadcrumbs.length - 1 ? (
                            <span
                                aria-current="page"
                                className="font-medium text-foreground"
                            >
                                {name}
                            </span>
                        ) : (
                            <Link href={to} className="hover:text-foreground">
                                {name}
                            </Link>
                        )}
                    </span>
                ))}
            </nav>
            {schedule &&
                (optionUseCount(schedule.id) > 1 ||
                    cycleUseCount(schedule.id) > 0) && (
                    <p className="rounded-lg border bg-muted/40 px-4 py-3 text-sm">
                        Changes to this shared schedule apply wherever it is
                        used for new applications.
                    </p>
                )}
            {settings ? (
                <Settings pricing={pricing} setup={setup} save={save} />
            ) : plan && period && schedule ? (
                renderPlan(plan, period, schedule)
            ) : period && schedule ? (
                renderPeriod(period, schedule)
            ) : schedule ? (
                renderSchedule(schedule)
            ) : option ? (
                renderOption(option)
            ) : (
                <>
                    <Heading
                        title="Programme options"
                        description="Open an option to manage its schedule, billing periods and payment plans."
                        actions={
                            <>
                                <Button asChild variant="outline">
                                    <Link href={href({ section: 'settings' })}>
                                        Enrolment &amp; cycles
                                    </Link>
                                </Button>
                                <PricingDialog
                                    trigger="Create option"
                                    title="Create programme option"
                                    description="Save the option first, then set up or assign its price schedule."
                                    submitLabel="Create option"
                                    variant="default"
                                    disabled={
                                        pricing.levels.length === 0 &&
                                        pricing.options.length > 0
                                    }
                                    onSubmit={(data, callbacks) =>
                                        saveOption(data, callbacks)
                                    }
                                >
                                    {pathFields([])}
                                </PricingDialog>
                            </>
                        }
                    />
                    {pricing.options.map((entry) => {
                        const entrySchedule = pricing.schedules.find(
                            (item) => item.id === entry.schedule_id,
                        );
                        const ready = entrySchedule?.periods.some(periodReady);
                        return (
                            <PricingRow
                                key={entry.id}
                                href={href({ option: entry.id })}
                                name={optionName(entry)}
                                detail={
                                    entrySchedule
                                        ? `${entrySchedule.name} · ${amountCount(entrySchedule.periods.length, 'billing period')}`
                                        : 'No price schedule'
                                }
                                end={
                                    <Badge
                                        variant={
                                            ready ? 'outline' : 'secondary'
                                        }
                                    >
                                        {ready ? 'Pricing ready' : 'Draft'}
                                    </Badge>
                                }
                            />
                        );
                    })}
                    {pricing.options.length === 0 && (
                        <PricingBlank>
                            Create an option to start setting up prices.
                        </PricingBlank>
                    )}
                </>
            )}
        </div>
    );
}
