export type PricingPlan = {
    id: string;
    name: string;
    installments: { amount: string; due_days: number }[];
};

export type PricingPeriod = {
    id: string;
    label: string;
    months: number;
    amount: string;
    plans: PricingPlan[];
};

export type PricingSchedule = {
    id: string;
    name: string;
    periods: PricingPeriod[];
};
export type PricingOption = {
    id: string;
    path: string[];
    schedule_id: string | null;
};
export type ProgrammePricing = {
    revision?: string;
    levels: string[];
    options: PricingOption[];
    schedules: PricingSchedule[];
    period_label: string;
    renewal: 'automatic' | 'manual';
    renewal_plan: 'same' | 'choose';
};

export type YearRoundProgramme = {
    id: number;
    name: string;
    currency: string;
    programme_pricing: ProgrammePricing;
    locations: { id: number; name: string }[];
};
