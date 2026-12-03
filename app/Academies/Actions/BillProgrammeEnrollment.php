<?php

namespace App\Academies\Actions;

use App\Enums\AcademyCycleStatus;
use App\Enums\AcademyInvoicePurpose;
use App\Enums\AcademyInvoiceStatus;
use App\Enums\EnrollmentStatus;
use App\Models\AcademyInvoice;
use App\Models\Application;
use App\Models\Enrollment;
use App\Models\User;
use App\Notifications\ProgrammeBillingNotification;
use App\Platform\AuditLogger;
use App\Support\Money;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BillProgrammeEnrollment
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function initial(Application $application, ?User $actor, Request $request): AcademyInvoice
    {
        $existing = $application->invoices()->where('purpose', AcademyInvoicePurpose::Programme->value)->oldest('id')->first();

        return $existing ?? $this->issue($application, $application->pricing_snapshot, null, null, $actor, $request);
    }

    public function activate(Application $application, Enrollment $enrollment): void
    {
        $invoice = $application->invoices()->where('purpose', AcademyInvoicePurpose::Programme->value)->oldest('id')->firstOrFail();
        $starts = $enrollment->starts_on;
        $months = (int) $application->pricing_snapshot['period']['months'];
        $ends = $months === 0 ? null : $starts->copy()->addMonthsNoOverflow($months);
        $invoice->update(['billing_period_start' => $starts, 'billing_period_end' => $ends?->copy()->subDay()]);
        foreach ($invoice->installments()->whereNull('due_on')->get() as $installment) {
            $installment->update(['due_on' => $starts->copy()->addDays($installment->due_offset_days ?? 0)]);
        }
        $invoice->update(['due_on' => $invoice->installments()->min('due_on')]);
        $application->fill([
            'billing_enrollment_id' => $enrollment->id, 'renewal_on' => $ends,
            'pricing_snapshot' => [...$application->pricing_snapshot, 'anchor_on' => $starts->toDateString()],
        ]);
    }

    public function run(): void
    {
        Application::query()->whereNotNull('renewal_on')->whereDate('renewal_on', '<=', now('UTC')->addDay()->toDateString())
            ->select(['id', 'academy_id'])->chunkById(100, function ($applications): void {
                foreach ($applications as $application) {
                    try {
                        $this->renew($application, null);
                    } catch (\Throwable $exception) {
                        report($exception);
                    }
                }
            });
    }

    public function canRenew(Application $application): bool
    {
        $enrollment = $application->billingEnrollment;
        $starts = $application->renewal_on;
        if ($starts === null || $enrollment === null || $enrollment->status !== EnrollmentStatus::Active
            || $enrollment->academy_id !== $application->academy_id || $enrollment->player_id !== $application->converted_player_id
            || $enrollment->programme_id !== $application->programme_id
            || $enrollment->academy_cycle_id !== $application->programmeCycle?->academy_cycle_id
            || ($enrollment->academy_cycle_id !== null && $enrollment->cycle?->status !== AcademyCycleStatus::Active)) {
            return false;
        }

        return $enrollment->ends_on === null || $this->periodEnd($application)->lte($enrollment->ends_on);
    }

    /** @param array{date: string, plan: string}|null $confirmation */
    public function renew(Application $application, ?array $confirmation): void
    {
        DB::transaction(function () use ($application, $confirmation): void {
            $locked = Application::query()->where('academy_id', $application->academy_id)->whereKey($application->id)->lockForUpdate()->firstOrFail();
            $locked->setRelation('billingEnrollment', $locked->billingEnrollment()->lockForUpdate()->first());
            if (! $this->canRenew($locked)) {
                abort_if($confirmation !== null, 409, 'This enrolment is unavailable for renewal.');
                $locked->update(['renewal_on' => null]);

                return;
            }
            $today = now($locked->academy->timezone)->toDateString();
            $date = $locked->renewal_on->toDateString();
            if ($date > $today || ($confirmation !== null && $confirmation['date'] !== $date)) {
                abort_if($confirmation !== null, 409, 'Refresh the application to see the current renewal.');

                return;
            }

            $terms = $locked->pricing_snapshot;
            $choose = $terms['renewal_plan'] === 'choose';
            $requiresConfirmation = $terms['renewal'] === 'manual' || $choose;
            if ($confirmation === null && $requiresConfirmation) {
                if ($locked->renewal_prompted_for?->toDateString() !== $date && $this->notify($locked, true)) {
                    $locked->update(['renewal_prompted_for' => $date]);
                }

                return;
            }
            abort_if($confirmation !== null && ! $requiresConfirmation, 409, 'This enrolment renews automatically.');
            if ($choose) {
                $terms['plan_id'] = $confirmation['plan'];
                if (! in_array($terms['plan_id'], array_column($terms['period']['plans'], 'id'), true)) {
                    throw ValidationException::withMessages(['plan' => 'Choose an available payment plan.']);
                }
            }

            $end = $this->periodEnd($locked);
            $this->issue($locked, $terms, $locked->renewal_on, $end);
            $locked->update(['renewal_on' => $end->addDay()]);
            $this->notify($locked, false);
        });
    }

    public function validAccessToken(Application $application, string $token): bool
    {
        try {
            [$id, $hash, $expiry] = array_pad(explode('|', Crypt::decryptString($token), 3), 3, '');

            return (string) $application->id === $id && $hash !== '' && hash_equals((string) $application->public_access_token_hash, $hash)
                && ctype_digit($expiry) && (int) $expiry >= now()->timestamp;
        } catch (DecryptException) {
            return false;
        }
    }

    private function periodEnd(Application $application): Carbon
    {
        $starts = $application->renewal_on;
        $anchor = Carbon::parse($application->pricing_snapshot['anchor_on']);
        $months = (int) $application->pricing_snapshot['period']['months'];
        $elapsed = ($starts->year - $anchor->year) * 12 + $starts->month - $anchor->month;

        return $anchor->copy()->addMonthsNoOverflow($elapsed + $months)->subDay();
    }

    private function notify(Application $application, bool $confirmation): bool
    {
        $website = $application->academy->website;
        if ($website === null || ! $website->is_published || ! filled($application->email) || ! filled($application->public_access_token_hash)) {
            return false;
        }
        $token = Crypt::encryptString(implode('|', [$application->id, $application->public_access_token_hash, now()->addDays(30)->timestamp]));
        $route = config('branding.tenant_domain') ? 'public.tenant.application-fees' : 'public.academy.application-fees';
        $url = route($route, ['subdomain' => $website->subdomain, 'reference' => $application->reference, 'token' => $token]);
        Notification::route('mail', $application->email)->notify(new ProgrammeBillingNotification($url, $confirmation));

        return true;
    }

    /** @param array<string, mixed> $terms */
    private function issue(Application $application, array $terms, ?CarbonInterface $starts, ?CarbonInterface $ends, ?User $actor = null, ?Request $request = null): AcademyInvoice
    {
        $period = $terms['period'];
        $plan = array_find($period['plans'], fn (array $entry): bool => $entry['id'] === $terms['plan_id']);
        $total = Money::toMinor((string) $period['amount']);
        $label = Str::limit(implode(' · ', [...$terms['path'], $period['label'], $plan['name']]), 155);
        $number = 'INV-'.now()->format('Ym').'-'.Str::upper(Str::random(16));
        $invoice = $application->invoices()->create([
            'academy_id' => $application->academy_id, 'number' => $number, 'fee_name' => 'Programme fee',
            'programme_id' => $application->programme_id, 'programme_cycle_id' => $application->programme_cycle_id,
            'academy_cycle_id' => $application->programmeCycle?->academy_cycle_id, 'branch_id' => $application->branch_id,
            'player_id' => $application->converted_player_id, 'currency' => $terms['currency'],
            'purpose' => AcademyInvoicePurpose::Programme, 'status' => AcademyInvoiceStatus::Issued,
            'total_minor' => $total, 'issued_at' => now(), 'created_by_user_id' => $actor?->id,
            'billing_period_start' => $starts, 'billing_period_end' => $ends,
            'due_on' => $starts?->copy()->addDays((int) $plan['installments'][0]['due_days']),
        ]);
        $invoice->items()->create(['academy_id' => $application->academy_id, 'description' => $label, 'amount_minor' => $total, 'sort_order' => 0]);
        foreach ($plan['installments'] as $index => $installment) {
            $day = (int) $installment['due_days'];
            $invoice->installments()->create([
                'academy_id' => $application->academy_id, 'name' => count($plan['installments']) === 1 ? $plan['name'] : 'Instalment '.($index + 1),
                'amount_minor' => Money::toMinor((string) $installment['amount']), 'sequence' => $index + 1,
                'due_offset_days' => $day, 'due_on' => $starts?->copy()->addDays($day),
            ]);
        }
        $this->audit->record('academy.invoice.issued', $actor, $application->academy, $invoice, [
            'total_minor' => $total, 'purpose' => AcademyInvoicePurpose::Programme->value, 'billing_period_start' => $starts?->toDateString(),
        ], $request);

        return $invoice;
    }
}
