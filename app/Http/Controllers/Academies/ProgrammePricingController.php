<?php

namespace App\Http\Controllers\Academies;

use App\Academies\AcademyContext;
use App\Academies\ProgrammePricing;
use App\Http\Controllers\Controller;
use App\Models\Programme;
use App\Platform\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class ProgrammePricingController extends Controller
{
    public function update(Request $request, Programme $programme, AcademyContext $context, ProgrammePricing $pricing, AuditLogger $audit): RedirectResponse
    {
        abort_unless($programme->academy_id === $context->id(), 404);
        abort_unless($context->canManageAcademy(), 403);
        $data = $request->validate([
            'accepts_year_round_applications' => ['required', 'boolean'],
            'catalogue_version' => ['sometimes', 'required', 'string', 'size:64'],
            'pricing' => ['required', 'array'],
            'offerings' => ['present', 'array'],
            'offerings.*' => ['nullable', 'array', 'max:150'],
            'offerings.*.*' => ['nullable', 'uuid'],
        ]);
        $catalogue = $pricing->validate($data['pricing']);
        $optionIds = array_column($catalogue['options'], 'id');
        $scheduleIds = array_column($catalogue['schedules'], 'id');

        DB::transaction(function () use ($request, $programme, $context, $pricing, $audit, $data, $catalogue, $optionIds, $scheduleIds): void {
            $locked = $context->academy()->programmes()->whereKey($programme->id)->lockForUpdate()->firstOrFail();
            if (isset($data['catalogue_version']) && $data['catalogue_version'] !== $pricing->adminRevision($locked)) {
                throw ValidationException::withMessages(['pricing' => 'Another update changed the programme pricing. Reload this page before saving.']);
            }
            foreach ($data['offerings'] as $id => $options) {
                $offering = $context->academy()->programmeCycles()->where('programme_id', $locked->id)
                    ->whereKey($id)->lockForUpdate()->firstOrFail();
                foreach ($options ?? [] as $optionId => $scheduleId) {
                    if (! in_array($optionId, $optionIds, true) || ($scheduleId !== null && ! in_array($scheduleId, $scheduleIds, true))) {
                        throw ValidationException::withMessages(['offerings' => 'Choose programme options and price schedules from this programme.']);
                    }
                }
                $offering->update(['pricing_options' => $options]);
            }
            $locked->update([
                'pricing' => $catalogue,
                'accepts_year_round_applications' => $data['accepts_year_round_applications'],
            ]);
            $audit->record('academy.programme.pricing_updated', $request->user(), $context->academy(), $locked, [
                'option_count' => count($optionIds), 'updated_offerings' => array_keys($data['offerings']),
            ], $request);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Programme pricing saved.']);

        return back();
    }
}
