import { Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { formatCurrency } from '@/lib/money';
import type { PricingPeriod, PricingPlan } from '@/types/programme-pricing';

export const pricingField = 'grid gap-1.5 text-sm font-medium';
export const pricingSelect =
    'h-9 w-full rounded-md border border-input bg-background px-3 text-sm';
export function textValue(data: FormData, name: string) {
    const value = data.get(name);
    return typeof value === 'string' ? value.trim() : '';
}

export type SaveCallbacks = {
    onSuccess: () => void;
    onError: (errors: Record<string, string>) => void;
    onFinish: () => void;
};

export function PricingErrors({ errors }: { errors: string[] }) {
    if (errors.length === 0) return null;

    return (
        <div
            role="alert"
            className="space-y-1 rounded-md border border-destructive/30 p-3 text-sm text-destructive"
        >
            {Array.from(new Set(errors)).map((error) => (
                <p key={error}>{error}</p>
            ))}
        </div>
    );
}

export function PricingDialog({
    trigger,
    title,
    description,
    submitLabel = 'Save',
    variant = 'outline',
    disabled = false,
    children,
    onSubmit,
}: {
    trigger: string;
    title: string;
    description: string;
    submitLabel?: string;
    variant?: 'default' | 'outline' | 'destructive' | 'ghost';
    disabled?: boolean;
    children?: ReactNode;
    onSubmit: (data: FormData, callbacks: SaveCallbacks) => void;
}) {
    const [open, setOpen] = useState(false);
    const [busy, setBusy] = useState(false);
    const [errors, setErrors] = useState<string[]>([]);

    return (
        <Dialog
            open={open}
            onOpenChange={(value) => {
                if (busy) return;
                setOpen(value);
                if (value) setErrors([]);
            }}
        >
            <DialogTrigger asChild>
                <Button
                    type="button"
                    variant={variant}
                    disabled={disabled}
                    className={
                        variant === 'ghost' ? 'text-destructive' : undefined
                    }
                >
                    {trigger}
                </Button>
            </DialogTrigger>
            <DialogContent className="max-h-[85vh] overflow-y-auto sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle>{title}</DialogTitle>
                    <DialogDescription>{description}</DialogDescription>
                </DialogHeader>
                <form
                    className="space-y-4"
                    onSubmit={(event) => {
                        event.preventDefault();
                        setBusy(true);
                        setErrors([]);
                        onSubmit(new FormData(event.currentTarget), {
                            onSuccess: () => setOpen(false),
                            onError: (messages) =>
                                setErrors(Object.values(messages)),
                            onFinish: () => setBusy(false),
                        });
                    }}
                >
                    <PricingErrors errors={errors} />
                    {children}
                    <DialogFooter>
                        <DialogClose asChild>
                            <Button
                                type="button"
                                variant="outline"
                                disabled={busy}
                            >
                                Cancel
                            </Button>
                        </DialogClose>
                        <Button
                            type="submit"
                            variant={
                                variant === 'ghost' || variant === 'destructive'
                                    ? 'destructive'
                                    : 'default'
                            }
                            disabled={busy}
                        >
                            {submitLabel}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export function PricingRow({
    href,
    name,
    detail,
    end,
}: {
    href: string;
    name: string;
    detail?: string;
    end?: ReactNode;
}) {
    return (
        <Link
            href={href}
            className="flex items-center gap-3 rounded-lg border px-4 py-3 transition hover:border-primary/40 hover:bg-muted/50 focus-visible:ring-2 focus-visible:ring-ring"
        >
            <div className="min-w-0 flex-1">
                <p className="font-medium break-words">{name}</p>
                {detail && (
                    <p className="mt-0.5 text-sm text-muted-foreground">
                        {detail}
                    </p>
                )}
            </div>
            {end}
            <ChevronRight
                className="size-4 shrink-0 text-muted-foreground"
                aria-hidden
            />
        </Link>
    );
}

export function PricingBlank({ children }: { children: ReactNode }) {
    return (
        <p className="rounded-lg border border-dashed px-4 py-6 text-center text-sm text-muted-foreground">
            {children}
        </p>
    );
}

export function OptionFields({
    levels,
    path,
    existingPaths,
}: {
    levels: string[];
    path: string[];
    existingPaths: string[][];
}) {
    const [values, setValues] = useState(
        levels.map((_, index) => path[index] ?? ''),
    );

    if (levels.length === 0)
        return (
            <p className="text-sm text-muted-foreground">
                This programme has no option levels. The option will be called
                Standard option.
            </p>
        );

    return (
        <>
            <p className="text-sm text-muted-foreground">
                Reuse existing values or type new ones. Leave unused levels at
                the end blank.
            </p>
            {levels.map((level, index) => {
                const matchingValues = new Set(
                    existingPaths
                        .filter((candidate) =>
                            values
                                .slice(0, index)
                                .every(
                                    (value, depth) =>
                                        value.trim() === candidate[depth],
                                ),
                        )
                        .map((candidate) => candidate[index])
                        .filter(Boolean),
                );
                return (
                    <label key={level} className={pricingField}>
                        {level}
                        <Input
                            name={`level-${index}`}
                            maxLength={80}
                            list={`programme-option-values-${index}`}
                            value={values[index]}
                            onChange={(event) => {
                                const next = event.target.value;
                                setValues((current) =>
                                    current.map((value, depth) =>
                                        depth === index ? next : value,
                                    ),
                                );
                            }}
                        />
                        <datalist id={`programme-option-values-${index}`}>
                            {Array.from(matchingValues).map((value) => (
                                <option key={value} value={value} />
                            ))}
                        </datalist>
                    </label>
                );
            })}
        </>
    );
}

export function readOptionPath(data: FormData, levels: string[]): string[] {
    const values = levels.map((_, index) => textValue(data, `level-${index}`));
    const end = values.findLastIndex(Boolean);
    return values.slice(0, end + 1);
}

export function PeriodFields({
    period,
    currency,
}: {
    period?: PricingPeriod;
    currency: string;
}) {
    const [amount, setAmount] = useState(period?.amount ?? '');
    const splitPlans =
        period?.plans.filter((plan) => plan.installments.length > 1) ?? [];

    return (
        <>
            <label className={pricingField}>
                Period name
                <Input
                    name="label"
                    defaultValue={period?.label}
                    required
                    maxLength={80}
                    placeholder="e.g. Quarterly"
                />
            </label>
            <div className="grid gap-3 sm:grid-cols-2">
                <label className={pricingField}>
                    Duration in months
                    <Input
                        name="months"
                        type="number"
                        required
                        min={0}
                        max={36}
                        defaultValue={period?.months ?? 1}
                    />
                    <span className="text-xs font-normal text-muted-foreground">
                        Use 0 for a one-off purchase.
                    </span>
                </label>
                <label className={pricingField}>
                    Price ({currency})
                    <Input
                        name="amount"
                        inputMode="decimal"
                        required
                        value={amount}
                        onChange={(event) => setAmount(event.target.value)}
                    />
                </label>
            </div>
            {period &&
                Number(amount) !== Number(period.amount) &&
                period.plans.length > 0 && (
                    <div className="space-y-3 rounded-lg border p-3">
                        <p className="text-sm text-muted-foreground">
                            Single-payment plans follow the new price. Update
                            each split plan to match it.
                        </p>
                        {splitPlans.map((plan) => (
                            <fieldset key={plan.id} className="space-y-2">
                                <legend className="text-sm font-medium">
                                    {plan.name}
                                </legend>
                                <div className="grid gap-2 sm:grid-cols-2">
                                    {plan.installments.map((row, index) => (
                                        <label
                                            key={index}
                                            className={pricingField}
                                        >
                                            Instalment {index + 1}
                                            <Input
                                                name={`${plan.id}-amount-${index}`}
                                                inputMode="decimal"
                                                required
                                                defaultValue={row.amount}
                                            />
                                        </label>
                                    ))}
                                </div>
                            </fieldset>
                        ))}
                    </div>
                )}
        </>
    );
}

export function PlanFields({
    plan,
    period,
    currency,
}: {
    plan?: PricingPlan;
    period: PricingPeriod;
    currency: string;
}) {
    const [rows, setRows] = useState(() =>
        (plan?.installments ?? [{ amount: period.amount, due_days: 0 }]).map(
            (entry, key) => ({ ...entry, key }),
        ),
    );
    const [nextKey, setNextKey] = useState(rows.length);
    const total = rows.reduce(
        (sum, row) => sum + Math.round(Number(row.amount) * 100),
        0,
    );
    const expected = Math.round(Number(period.amount) * 100);
    return (
        <>
            <label className={pricingField}>
                Plan name
                <Input
                    name="name"
                    defaultValue={
                        plan?.name ??
                        (period.plans.length === 0 ? 'Pay in full' : '')
                    }
                    required
                    maxLength={80}
                />
            </label>
            <input type="hidden" name="installment-count" value={rows.length} />
            {rows.map((row, index) => (
                <div
                    key={row.key}
                    className="flex flex-wrap items-end gap-2 rounded-md border p-3"
                >
                    <label className={`${pricingField} min-w-28 flex-1`}>
                        Instalment {index + 1} ({currency})
                        <Input
                            name={`amount-${index}`}
                            inputMode="decimal"
                            required
                            value={row.amount}
                            onChange={(event) => {
                                const amount = event.target.value;
                                setRows((current) =>
                                    current.map((entry) =>
                                        entry.key === row.key
                                            ? { ...entry, amount }
                                            : entry,
                                    ),
                                );
                            }}
                        />
                    </label>
                    <label className={`${pricingField} min-w-36 flex-1`}>
                        Days after period starts
                        <Input
                            name={`days-${index}`}
                            required
                            type="number"
                            min={0}
                            max={1095}
                            defaultValue={row.due_days}
                        />
                    </label>
                    <Button
                        type="button"
                        variant="outline"
                        disabled={rows.length === 1}
                        onClick={() =>
                            setRows((current) =>
                                current.filter(
                                    (entry) => entry.key !== row.key,
                                ),
                            )
                        }
                    >
                        Remove
                    </Button>
                </div>
            ))}
            <div className="flex flex-wrap items-center justify-between gap-3">
                <Button
                    type="button"
                    variant="outline"
                    disabled={rows.length >= 36}
                    onClick={() => {
                        setRows((current) => [
                            ...current,
                            { amount: '', due_days: 0, key: nextKey },
                        ]);
                        setNextKey((key) => key + 1);
                    }}
                >
                    Add instalment
                </Button>
                <p
                    className={`text-sm ${total === expected ? 'text-muted-foreground' : 'text-destructive'}`}
                >
                    Total{' '}
                    {Number.isFinite(total)
                        ? formatCurrency(currency, (total / 100).toFixed(2))
                        : '—'}{' '}
                    of {formatCurrency(currency, period.amount)}
                </p>
            </div>
        </>
    );
}
