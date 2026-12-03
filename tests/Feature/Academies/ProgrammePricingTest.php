<?php

namespace Tests\Feature\Academies;

use App\Academies\Actions\BillProgrammeEnrollment;
use App\Academies\ProgrammePricing;
use App\Enums\AcademyRole;
use App\Models\Academy;
use App\Models\AcademyCycle;
use App\Models\AcademyCycleFee;
use App\Models\AcademyMembership;
use App\Models\AcademyWebsite;
use App\Models\Application;
use App\Models\ApplicationIntake;
use App\Models\Cohort;
use App\Models\Programme;
use App\Models\ProgrammeCycle;
use App\Models\User;
use App\Notifications\ProgrammeBillingNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ProgrammePricingTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_save_each_pricing_level_before_publishing_an_option(): void
    {
        [$academy, $website, $programme, $owner, $pricing] = $this->programme();
        $this->actingAs($owner)->withSession(['active_academy_id' => $academy->id]);
        $this->get(route('academy.programmes.show', [$programme, 'tab' => 'levels']))
            ->assertInertia(fn (Assert $page) => $page->where('active_tab', 'levels')->where('pricing_setup.pricing', null));
        $publicForm = route('public.academy.application', $website->subdomain);
        $pricingService = app(ProgrammePricing::class);
        $oldVersion = $pricingService->adminRevision($programme);
        $save = function (array $catalogue, ?string $version = null) use ($programme, $pricingService) {
            return $this->put(route('academy.programmes.pricing.update', $programme), [
                'catalogue_version' => $version ?? $pricingService->adminRevision($programme->fresh()),
                'pricing' => $catalogue, 'accepts_year_round_applications' => true, 'offerings' => [],
            ]);
        };

        $draft = [...$pricing, 'options' => [], 'schedules' => []];
        $save($draft)->assertSessionHasNoErrors();
        $draft['options'] = [[...$pricing['options'][0], 'schedule_id' => null]];
        $save($draft, $oldVersion)->assertSessionHasErrors('pricing');
        $save($draft)->assertSessionHasNoErrors();
        $this->assertNull($programme->fresh()->pricing['options'][0]['schedule_id']);
        $this->get($publicForm)->assertInertia(fn (Assert $page) => $page->has('year_round_programmes', 0));

        $draft['options'][0]['schedule_id'] = $pricing['schedules'][0]['id'];
        $draft['schedules'] = [[...$pricing['schedules'][0], 'periods' => []]];
        $save($draft)->assertSessionHasNoErrors();
        $this->get($publicForm)->assertInertia(fn (Assert $page) => $page->has('year_round_programmes', 0));

        $period = $pricing['schedules'][0]['periods'][0];
        $draft['schedules'][0]['periods'] = [
            [...$period, 'plans' => []],
            ['id' => (string) Str::uuid(), 'label' => 'Quarterly', 'months' => 3, 'amount' => '4000', 'plans' => []],
        ];
        $save($draft)->assertSessionHasNoErrors();
        $this->get($publicForm)->assertInertia(fn (Assert $page) => $page->has('year_round_programmes', 0));

        $draft['schedules'][0]['periods'][0]['plans'] = $period['plans'];
        $save($draft)->assertSessionHasNoErrors();
        $this->get($publicForm)->assertInertia(fn (Assert $page) => $page
            ->has('year_round_programmes.0.programme_pricing.options', 1)
            ->has('year_round_programmes.0.programme_pricing.schedules.0.periods', 1)
            ->where('year_round_programmes.0.programme_pricing.schedules.0.periods.0.label', 'Monthly'));
    }

    public function test_year_round_application_preserves_terms_and_renews_once_per_period(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 31)->setTime(12, 0));
        Notification::fake();
        [$academy, $website, $programme, $owner, $pricing] = $this->programme();
        $this->actingAs($owner)->withSession(['active_academy_id' => $academy->id])
            ->put(route('academy.programmes.pricing.update', $programme), [
                'pricing' => $pricing, 'accepts_year_round_applications' => true, 'offerings' => [],
            ])->assertSessionHasNoErrors();
        $this->get(route('public.academy.application', $website->subdomain))->assertInertia(fn (Assert $page) => $page
            ->where('year_round_programmes.0.programme_pricing.levels', ['Category', 'Division', 'Lesson count']));

        $response = $this->post(route('public.academy.application.store', $website->subdomain), [
            ...$this->payload($pricing), 'year_round_programme_id' => $programme->id, 'total_minor' => 1,
            'pricing_revision' => app(ProgrammePricing::class)->available($programme->fresh())['revision'],
        ])->assertSessionHasNoErrors();
        $application = Application::query()->sole();
        $first = $application->invoices()->sole();
        $this->assertNull($first->academy_cycle_id);
        $this->assertSame(100000, $first->total_minor);
        $this->assertSame([60000, 40000], $first->installments()->orderBy('sequence')->pluck('amount_minor')->all());
        $this->get($response->headers->get('Location'))->assertInertia(fn (Assert $page) => $page
            ->where('offering.cycle_name', 'Year-round enrolment')
            ->where('payment_options.0.key', 'bill:'.$first->id.':1')
            ->where('payment_options.0.programme_amount', '600.00'));

        $this->patch(route('academy.applications.review', $application), ['decision' => 'accept'])->assertSessionHasNoErrors();
        $this->assertSame('2027-01-31', $application->fresh()->renewal_on->toDateString());
        $this->assertNull($application->fresh()->billingEnrollment->academy_cycle_id);
        $this->get(route('academy.players.show', $application->fresh()->converted_player_id))->assertInertia(fn (Assert $page) => $page
            ->where('player.cycles.0.name', 'Year-round enrolment'));

        $pricing['renewal'] = 'manual';
        $pricing['schedules'][0]['periods'][0]['amount'] = '2000';
        $programme->update(['pricing' => $pricing]);
        $this->travelTo(now()->setDate(2027, 1, 31));
        $billing = app(BillProgrammeEnrollment::class);
        $billing->run();
        $billing->run();
        $this->assertSame(2, $application->invoices()->count());
        $next = $application->invoices()->latest('id')->firstOrFail();
        $this->assertSame(100000, $next->total_minor);
        $this->assertSame('2027-01-31', $next->billing_period_start->toDateString());
        $this->assertSame('2027-02-27', $next->billing_period_end->toDateString());
        $this->assertSame('2027-02-28', $application->fresh()->renewal_on->toDateString());
    }

    public function test_renewal_waits_for_selection_and_rejects_a_replayed_confirmation(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 3)->setTime(12, 0));
        Notification::fake();
        [$academy, $website, $programme, $owner, $pricing] = $this->programme('choose');
        $programme->update(['pricing' => $pricing, 'accepts_year_round_applications' => true]);
        $response = $this->post(route('public.academy.application.store', $website->subdomain), [
            ...$this->payload($pricing), 'year_round_programme_id' => $programme->id,
            'pricing_revision' => app(ProgrammePricing::class)->available($programme->fresh())['revision'],
        ])->assertSessionHasNoErrors();
        $application = Application::query()->sole();
        $this->actingAs($owner)->withSession(['active_academy_id' => $academy->id])
            ->patch(route('academy.applications.review', $application), ['decision' => 'accept'])->assertSessionHasNoErrors();
        parse_str((string) parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);
        $this->travelTo(now()->setDate(2027, 1, 3));
        app(BillProgrammeEnrollment::class)->run();
        app(BillProgrammeEnrollment::class)->run();
        $this->assertSame(1, $application->invoices()->count());
        Notification::assertSentOnDemandTimes(ProgrammeBillingNotification::class, 1);
        $this->get($response->headers->get('Location'))->assertInertia(fn (Assert $page) => $page
            ->where('renewal.date', '2027-01-03')->has('renewal.plans', 2));
        $url = route('public.academy.application-renewal', [$website->subdomain, $application->reference]);
        $data = ['token' => $query['token'], 'date' => '2027-01-03', 'plan' => $pricing['schedules'][0]['periods'][0]['plans'][1]['id']];
        $this->post($url, $data)->assertSessionHasNoErrors();
        $this->post($url, $data)->assertConflict();
        $this->assertSame(2, $application->invoices()->count());
        $this->assertSame([100000], $application->invoices()->latest('id')->firstOrFail()->installments()->pluck('amount_minor')->all());
    }

    public function test_cycle_prices_are_limited_to_the_published_options_and_override(): void
    {
        Notification::fake();
        [$academy, $website, $programme, $owner, $pricing] = $this->programme();
        $cycle = AcademyCycle::query()->create([
            'academy_id' => $academy->id, 'name' => 'Term programme', 'type' => 'fixed',
            'starts_on' => '2026-12-01', 'ends_on' => '2027-03-31', 'status' => 'active',
        ]);
        $offering = ProgrammeCycle::query()->create([
            'academy_id' => $academy->id, 'academy_cycle_id' => $cycle->id, 'programme_id' => $programme->id,
            'branch_scope_id' => 0, 'currency' => 'NGN', 'payment_mode' => 'one_off',
            'enrollment_payment_rule' => 'full_payment', 'application_fee_minor' => 1000, 'is_active' => true,
        ]);
        $cohort = Cohort::query()->create([
            'academy_id' => $academy->id, 'programme_cycle_id' => $offering->id,
            'name' => 'Group', 'starts_on' => '2026-12-01', 'status' => 'open',
        ]);
        $intake = ApplicationIntake::query()->create([
            'academy_id' => $academy->id, 'programme_cycle_id' => $offering->id, 'cohort_id' => $cohort->id,
            'cohort_scope_id' => $cohort->id, 'branch_scope_id' => 0, 'is_enabled' => true,
        ]);
        $extraFee = AcademyCycleFee::query()->create([
            'academy_id' => $academy->id, 'academy_cycle_id' => $cycle->id,
            'name' => 'Learning materials', 'currency' => 'NGN', 'amount_minor' => 2500,
            'is_compulsory' => false, 'applies_to_all_programmes' => true, 'is_active' => true,
        ]);
        $pricing['schedules'][] = ['id' => (string) Str::uuid(), 'name' => 'Cycle price', 'periods' => [[
            'id' => (string) Str::uuid(), 'label' => 'Quarterly', 'months' => 3, 'amount' => '4000',
            'plans' => [['id' => (string) Str::uuid(), 'name' => 'Pay in full', 'installments' => [['amount' => '4000', 'due_days' => 0]]]],
        ]]];
        $override = $pricing['schedules'][1];
        $this->actingAs($owner)->withSession(['active_academy_id' => $academy->id])
            ->put(route('academy.programmes.pricing.update', $programme), [
                'pricing' => $pricing, 'accepts_year_round_applications' => false,
                'offerings' => [$offering->id => [$pricing['options'][0]['id'] => $override['id']]],
            ])->assertSessionHasNoErrors();
        $this->get(route('public.academy.application', $website->subdomain))->assertInertia(fn (Assert $page) => $page
            ->has('intakes.0.programme_pricing.options', 1)->where('intakes.0.programme_pricing.schedules.0.name', 'Cycle price'));

        $url = route('public.academy.application.store', $website->subdomain);
        $payload = [...$this->payload($pricing), 'application_intake_id' => $intake->id,
            'pricing_revision' => app(ProgrammePricing::class)->available($programme->fresh(), $offering->fresh())['revision']];
        $this->post($url, $payload)->assertSessionHasErrors('pricing_plan_id');
        $response = $this->post($url, [...$payload,
            'pricing_period_id' => $override['periods'][0]['id'],
            'pricing_plan_id' => $override['periods'][0]['plans'][0]['id'],
        ])->assertSessionHasNoErrors();
        $application = Application::query()->sole();
        $this->assertSame($offering->id, $application->programme_cycle_id);
        $this->assertSame([1000, 400000], $application->invoices()->orderBy('id')->pluck('total_minor')->all());
        parse_str((string) parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);
        $this->post(route('public.academy.application-fees.configure', [$website->subdomain, $application->reference]), [
            'token' => $query['token'], 'cycle_fee_ids' => [$extraFee->id],
        ])->assertSessionHasNoErrors();
        $this->get($response->headers->get('Location'))->assertInertia(fn (Assert $page) => $page
            ->where('payment_options.0.base_amount', '4035.00')
            ->where('payment_options.0.cycle_fee_amount', '25.00')
            ->where('payment_options.0.programme_amount', '4000.00'));
    }

    private function programme(string $renewalPlan = 'same'): array
    {
        $owner = User::factory()->create();
        $academy = Academy::factory()->for($owner, 'creator')->create();
        AcademyMembership::factory()->for($owner)->for($academy)->asRole(AcademyRole::OwnerAdmin)->create();
        $website = AcademyWebsite::query()->create([
            'academy_id' => $academy->id, 'subdomain' => 'maths-school', 'theme_key' => 'launch', 'is_published' => true, 'sections' => [],
        ]);
        $programme = Programme::factory()->for($academy)->create(['name' => 'Mathematics', 'is_active' => true]);
        $schedule = (string) Str::uuid();
        $pricing = [
            'levels' => ['Category', 'Division', 'Lesson count'], 'period_label' => 'Subscription',
            'renewal' => 'automatic', 'renewal_plan' => $renewalPlan,
            'options' => [
                ['id' => (string) Str::uuid(), 'path' => ['Early Years', 'Individual', '12 lessons'], 'schedule_id' => $schedule],
                ['id' => (string) Str::uuid(), 'path' => ['Upper Primary', 'Group', '12 lessons'], 'schedule_id' => $schedule],
            ],
            'schedules' => [['id' => $schedule, 'name' => '12 lessons', 'periods' => [[
                'id' => (string) Str::uuid(), 'label' => 'Monthly', 'months' => 1, 'amount' => '1000',
                'plans' => [
                    ['id' => (string) Str::uuid(), 'name' => 'Pay in two', 'installments' => [
                        ['amount' => '600', 'due_days' => 0], ['amount' => '400', 'due_days' => 15],
                    ]],
                    ['id' => (string) Str::uuid(), 'name' => 'Pay in full', 'installments' => [['amount' => '1000', 'due_days' => 0]]],
                ],
            ]]]],
        ];

        return [$academy, $website, $programme, $owner, $pricing];
    }

    private function payload(array $pricing): array
    {
        $period = $pricing['schedules'][0]['periods'][0];

        return [
            'first_name' => 'Test', 'last_name' => 'Applicant', 'email' => 'learner@example.test',
            'date_of_birth' => '2014-05-02', 'consent_accepted' => '1',
            'pricing_option_id' => $pricing['options'][0]['id'],
            'pricing_period_id' => $period['id'], 'pricing_plan_id' => $period['plans'][0]['id'],
        ];
    }
}
