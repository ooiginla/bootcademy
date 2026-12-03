<?php

namespace App\Http\Controllers;

use App\Academies\ApplicationIntakeAvailability;
use App\Academies\ProgrammePricing;
use App\Academies\PublicProgrammePaymentPlans;
use App\Academies\PublicSiteSeo;
use App\Enums\AcademyCycleStatus;
use App\Models\AcademyCustomField;
use App\Models\AcademyWebsite;
use App\Models\ApplicationIntake;
use App\Models\Branch;
use App\Models\Cohort;
use App\Models\Programme;
use App\Models\ProgrammeCycle;
use App\Models\ProgrammeCyclePaymentPlan;
use App\Models\ProgrammeCyclePaymentPlanInstallment;
use App\Models\ProgrammeCyclePaymentPlanItem;
use App\Support\AccessibleColor;
use App\Support\Money;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PublicAcademyWebsiteController extends Controller
{
    public function home(Request $request, string $subdomain): Response
    {
        [$website, $common] = $this->common($request, $subdomain);
        $academy = $website->academy;

        return Inertia::render('public/home', $common + [
            'programmes' => $academy->programmes()->where('is_active', true)->orderBy('name')->get()
                ->map(fn (Programme $programme): array => $this->programmeData($programme, $common['base_url'])),
            'locations' => $academy->branches()->where('is_active', true)->orderBy('name')->get()
                ->map(fn ($branch): array => [
                    'id' => $branch->id,
                    'name' => $branch->name,
                    'address' => collect([$branch->address_line, $branch->city, $branch->state_region, $branch->country_code])->filter()->implode(', '),
                    'email' => $branch->contact_email,
                    'phone' => $branch->contact_phone,
                ]),
        ]);
    }

    public function programmes(Request $request, string $subdomain): Response
    {
        [$website, $common] = $this->common($request, $subdomain);
        $sectionTitle = data_get($common, 'site.sections.programmes.title') ?: 'Programmes';
        $common = $this->withPageSeo($request, $website, $common, ['title' => $sectionTitle.' · '.$website->academy->name]);

        return Inertia::render('public/programmes', $common + [
            'programmes' => $website->academy->programmes()->where('is_active', true)->orderBy('name')->get()
                ->map(fn (Programme $programme): array => $this->programmeData($programme, $common['base_url'])),
        ]);
    }

    public function programme(Request $request, string $subdomain, int $programme, PublicProgrammePaymentPlans $publicPlans, ProgrammePricing $pricing): Response
    {
        [$website, $common] = $this->common($request, $subdomain);
        $academy = $website->academy;
        $record = $academy->programmes()->where('is_active', true)->findOrFail($programme);
        $common = $this->withPageSeo($request, $website, $common, [
            'title' => $record->name.' · '.$academy->name,
            'description' => $record->description,
            'image_url' => $record->hero_image_path
                ? $common['base_url'].'/programmes/'.$record->id.'/image?v='.$record->updated_at->timestamp
                : null,
        ]);
        $offerings = $academy->programmeCycles()->where('programme_id', $record->id)->where('is_active', true)
            ->whereHas('cycle', fn ($query) => $query->where('status', AcademyCycleStatus::Active->value))
            ->with(['cycle', 'branch'])->get();

        return Inertia::render('public/programme', $common + [
            'programme' => $this->programmeData($record, $common['base_url']) + [
                'has_year_round_pricing' => ! empty($pricing->available($record)['options']),
                'offerings' => $offerings->map(function (ProgrammeCycle $offering) use ($pricing, $record, $publicPlans): ?array {
                    $usesProgrammePricing = $offering->pricing_options !== null;
                    if ($usesProgrammePricing && empty($pricing->available($record, $offering)['options'])) {
                        return null;
                    }

                    return $this->offeringData($offering, $usesProgrammePricing ? [] : $publicPlans->forOffering($offering, null)) + ['uses_programme_pricing' => $usesProgrammePricing];
                })->filter()->values(),
            ],
        ]);
    }

    public function application(
        Request $request,
        string $subdomain,
        ApplicationIntakeAvailability $availability,
        PublicProgrammePaymentPlans $publicPlans,
        ProgrammePricing $pricing,
    ): Response {
        [$website, $common] = $this->common($request, $subdomain);
        $academy = $website->academy;
        $common = $this->withPageSeo($request, $website, $common, ['title' => 'Apply · '.$academy->name]);
        $intakes = $availability->query($academy)
            ->with(['programmeCycle.cycle', 'programmeCycle.programme', 'programmeCycle.branch', 'cohort', 'branch'])
            ->orderBy('programme_cycle_id')->get();

        $plansByScope = [];

        return Inertia::render('public/application', $common + [
            'intakes' => $intakes->map(function (ApplicationIntake $intake) use ($publicPlans, $pricing, &$plansByScope): ?array {
                $offering = $intake->programmeCycle;
                $catalogue = $pricing->available($offering->programme, $offering);
                if ($offering->pricing_options !== null && empty($catalogue['options'])) {
                    return null;
                }
                $intakeBranch = $intake->getRelation('branch');
                $offeringBranch = $offering->getRelation('branch');
                $cohort = $intake->getRelation('cohort');
                $scopeKey = $offering->id.':'.(int) ($intake->cohort_id ?? 0);
                $plans = $catalogue !== null ? [] : ($plansByScope[$scopeKey] ??= $publicPlans->forOffering($offering, $intake->cohort_id));

                return $this->offeringData($offering, $plans) + [
                    'id' => $intake->id,
                    'programme_cycle_id' => $offering->id,
                    'programme_name' => $offering->programme->name,
                    'cohort_id' => $intake->cohort_id,
                    'cohort_name' => $cohort instanceof Cohort ? $cohort->name : null,
                    'branch_id' => $intake->branch_id,
                    'branch_name' => $intakeBranch instanceof Branch
                        ? $intakeBranch->name
                        : ($offeringBranch instanceof Branch ? $offeringBranch->name : 'All locations'),
                    'opens_on' => $intake->opens_on?->toDateString(),
                    'closes_on' => $intake->closes_on?->toDateString(),
                    'programme_pricing' => $catalogue,
                ];
            })->filter()->values(),
            'year_round_programmes' => $academy->programmes()->where('is_active', true)->where('accepts_year_round_applications', true)
                ->whereNotNull('pricing')->with(['branches' => fn ($query) => $query->where('is_active', true)->orderBy('name')])->orderBy('name')->get()
                ->map(function (Programme $programme) use ($pricing, $academy): ?array {
                    $catalogue = $pricing->available($programme);
                    if (empty($catalogue['options'])) {
                        return null;
                    }

                    return [
                        'id' => $programme->id, 'name' => $programme->name, 'programme_pricing' => $catalogue,
                        'locations' => $programme->branches->map(fn (Branch $branch): array => ['id' => $branch->id, 'name' => $branch->name])->values(),
                        'currency' => $academy->currency,
                    ];
                })->filter()->values(),
            'custom_fields' => AcademyCustomField::query()
                ->where('academy_id', $academy->id)->where('entity_type', 'player')->where('is_active', true)
                ->orderBy('sort_order')->orderBy('id')->get()
                ->map(fn (AcademyCustomField $field): array => [
                    'key' => $field->key,
                    'label' => $field->label,
                    'type' => $field->type->value,
                    'options' => $field->options ?? [],
                    'required' => $field->is_required,
                    'sensitive' => $field->is_sensitive,
                ]),
            'locations' => $academy->branches()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'countries' => config('countries'),
            'default_programme_id' => $request->integer('programme') ?: null,
        ]);
    }

    public function programmeImage(Request $request, string $subdomain, int $programme): StreamedResponse
    {
        [$website] = $this->common($request, $subdomain);
        $record = $website->academy->programmes()->where('is_active', true)->findOrFail($programme);
        abort_if($record->hero_image_path === null, 404);

        /** @var FilesystemAdapter $disk */
        $disk = Storage::disk('local');
        abort_unless($disk->exists($record->hero_image_path), 404);

        return $disk->response($record->hero_image_path, null, [
            'Cache-Control' => 'public, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function logo(string $subdomain): StreamedResponse
    {
        $website = AcademyWebsite::query()->where('subdomain', $subdomain)->where('is_published', true)
            ->with('academy:id,logo_path')->firstOrFail();
        $path = $website->academy->logo_path;
        abort_if($path === null, 404);

        /** @var FilesystemAdapter $disk */
        $disk = Storage::disk('local');
        abort_unless($disk->exists($path), 404);

        return $disk->response($path, null, [
            'Cache-Control' => 'public, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Replaces the site-wide SEO with values for one page.
     *
     * @param  array<string, mixed>  $common
     * @param  array{title?: string|null, description?: string|null, image_url?: string|null, indexable?: bool}  $page
     * @return array<string, mixed>
     */
    private function withPageSeo(Request $request, AcademyWebsite $website, array $common, array $page): array
    {
        $common['site']['seo'] = app(PublicSiteSeo::class)->for($request, $website, (string) $common['base_url'], $page);

        return $common;
    }

    /** @return array{AcademyWebsite, array<string, mixed>} */
    private function common(Request $request, string $subdomain): array
    {
        $website = AcademyWebsite::query()->where('subdomain', $subdomain)->where('is_published', true)
            ->with('academy')->firstOrFail();
        $academy = $website->academy;
        $baseUrl = $request->routeIs('public.tenant.*') ? '' : '/sites/'.$website->subdomain;
        $seo = app(PublicSiteSeo::class);
        $logoUrl = $seo->logoUrl($request, $website, $baseUrl);

        return [$website, [
            'academy' => [
                'name' => $academy->name,
                'type' => $academy->academy_type,
                'logo_url' => $logoUrl,
                'member_singular' => $academy->member_label_singular,
                'member_plural' => $academy->member_label_plural,
                'guardian_singular' => $academy->guardian_label_singular,
                'guardian_plural' => $academy->guardian_label_plural,
                'collect_guardian_information' => $academy->collect_guardian_information,
                'currency' => $academy->currency,
                'theme' => AccessibleColor::theme($academy->primary_color, $academy->secondary_color, $academy->heading_color),
            ],
            'site' => [
                'subdomain' => $website->subdomain,
                'theme_key' => $website->theme_key,
                'sections' => $website->resolvedSections(),
                'seo' => $seo->for($request, $website, $baseUrl),
            ],
            'base_url' => $baseUrl,
        ]];
    }

    /** @return array<string, mixed> */
    private function programmeData(Programme $programme, string $baseUrl): array
    {
        return [
            'id' => $programme->id,
            'name' => $programme->name,
            'code' => $programme->code,
            'description' => $programme->description,
            'duration' => $programme->duration,
            'delivery_format' => $programme->delivery_format,
            'programme_type' => $programme->programme_type,
            'public_timezone' => $programme->public_timezone,
            'level' => $programme->level,
            'outcomes_html' => $programme->outcomes_html,
            'skills_gained_html' => $programme->skills_gained_html,
            'curriculum_html' => $programme->curriculum_html,
            'eligibility_html' => $programme->eligibility_html,
            'audience_html' => $programme->audience_html,
            'demand_html' => $programme->demand_html,
            'application_process_html' => $programme->application_process_html,
            'tools_platforms' => $programme->tools_platforms ?? [],
            'faqs' => $programme->faqs ?? [],
            'testimonials' => $programme->testimonials ?? [],
            'image_url' => $programme->hero_image_path
                ? $baseUrl.'/programmes/'.$programme->id.'/image?v='.$programme->updated_at->timestamp
                : null,
            'url' => $baseUrl.'/programmes/'.$programme->id,
        ];
    }

    /**
     * @param  iterable<int, ProgrammeCyclePaymentPlan>  $paymentPlans
     * @return array<string, mixed>
     */
    private function offeringData(ProgrammeCycle $offering, iterable $paymentPlans = []): array
    {
        // Show the price of a plan the academy made public, never a hidden plan's price.
        $plans = collect($paymentPlans);
        $headlinePlan = $plans->firstWhere('is_default', true) ?? $plans->first();
        $headlineItems = $headlinePlan?->items->sortBy('sort_order')->values() ?? collect();
        $branch = $offering->getRelation('branch');

        return [
            'id' => $offering->id,
            'cycle_id' => $offering->academy_cycle_id,
            'cycle_name' => $offering->cycle->name,
            'programme_id' => $offering->programme_id,
            'branch_id' => $offering->branch_id,
            'branch_name' => $branch instanceof Branch ? $branch->name : 'All locations',
            'fee_name' => $offering->fee_name,
            'currency' => $offering->currency,
            'application_fee' => Money::fromMinor($offering->application_fee_minor),
            'total' => $headlinePlan === null ? null : Money::fromMinor((int) $headlinePlan->total_minor),
            'fee_items' => $headlineItems->map(fn (ProgrammeCyclePaymentPlanItem $item): array => [
                'name' => $item->name,
                'description' => $item->description,
                'amount' => Money::fromMinor($item->amount_minor),
            ]),
            'installments' => ($headlinePlan?->installments->sortBy('sequence')->values() ?? collect())->map(fn (ProgrammeCyclePaymentPlanInstallment $installment): array => [
                'name' => $installment->name,
                'amount' => Money::fromMinor($installment->amount_minor),
                'due_on' => $installment->due_on?->toDateString(),
                'due_offset_days' => $installment->due_offset_days,
            ]),
            'payment_plans' => $plans->map(fn (ProgrammeCyclePaymentPlan $plan): array => [
                'id' => $plan->id,
                'name' => $plan->name,
                'description' => $plan->description,
                'sort_order' => $plan->sort_order,
                'total' => Money::fromMinor($plan->total_minor),
                'is_default' => $plan->is_default,
                'items' => $plan->items->sortBy('sort_order')->values()->map(fn (ProgrammeCyclePaymentPlanItem $item): array => [
                    'name' => $item->name,
                    'description' => $item->description,
                    'amount' => Money::fromMinor($item->amount_minor),
                ]),
                'installments' => $plan->installments->sortBy('sequence')->values()->map(fn (ProgrammeCyclePaymentPlanInstallment $installment): array => [
                    'name' => $installment->name,
                    'amount' => Money::fromMinor($installment->amount_minor),
                    'due_on' => $installment->due_on?->toDateString(),
                    'due_offset_days' => $installment->due_offset_days,
                ]),
            ])->values(),
        ];
    }
}
