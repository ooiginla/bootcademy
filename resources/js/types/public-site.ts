export type PublicTheme = {
    primary: string;
    primary_foreground: string;
    secondary: string;
    secondary_foreground: string;
    heading: string;
};

export type PublicAcademy = {
    name: string;
    type: string;
    logo_url: string | null;
    member_singular: string;
    member_plural: string;
    guardian_singular?: string;
    guardian_plural?: string;
    collect_guardian_information?: boolean;
    currency: string;
    theme: PublicTheme;
};

export type PublicSection = Record<string, string | boolean | null> & {
    enabled: boolean;
    title: string;
};

export type PublicSite = {
    subdomain: string;
    theme_key: string;
    sections: Record<string, PublicSection>;
    seo?: {
        title: string;
        description: string;
        keywords: string;
        canonical_url: string;
        image_url: string | null;
        icon_url: string | null;
        robots: string;
        structured_data: Record<string, unknown>;
    };
};

export type PublicProgramme = {
    id: number;
    name: string;
    code: string;
    description: string | null;
    duration?: string | null;
    delivery_format?: string | null;
    programme_type?: string | null;
    public_timezone?: string | null;
    level?: string | null;
    outcomes_html?: string | null;
    skills_gained_html?: string | null;
    curriculum_html?: string | null;
    eligibility_html?: string | null;
    audience_html?: string | null;
    demand_html?: string | null;
    application_process_html?: string | null;
    tools_platforms?: Array<{ name: string; logo_url: string | null }>;
    faqs?: Array<{ question: string; answer_html: string }>;
    testimonials?: Array<{
        quote_html: string;
        name: string;
        role: string | null;
    }>;
    image_url?: string | null;
    url: string;
};

export type PublicOffering = {
    uses_programme_pricing?: boolean;
    id: number;
    cycle_id: number;
    cycle_name: string;
    programme_id: number;
    programme_name?: string;
    branch_id: number | null;
    branch_name: string;
    fee_name: string;
    currency: string;
    application_fee: string;
    /** Price of the default public plan, or null when no plan is shown publicly. */
    total: string | null;
    fee_items: Array<{
        name: string;
        description?: string | null;
        amount: string;
    }>;
    installments: Array<{
        name: string;
        amount: string;
        due_on: string | null;
        due_offset_days: number | null;
    }>;
    payment_plans: PublicPaymentPlan[];
};

export type PublicPaymentPlan = {
    id: number;
    name: string;
    description: string | null;
    sort_order?: number;
    total: string;
    is_default: boolean;
    items: Array<{
        name: string;
        description?: string | null;
        amount: string;
    }>;
    installments: Array<{
        name: string;
        amount: string;
        due_on: string | null;
        due_offset_days: number | null;
    }>;
};

export type PublicApplicationIntake = Omit<
    PublicOffering,
    'id' | 'branch_id' | 'branch_name'
> & {
    id: number;
    programme_cycle_id: number;
    cohort_id: number | null;
    cohort_name: string | null;
    branch_id: number | null;
    branch_name: string;
    opens_on: string | null;
    closes_on: string | null;
};
