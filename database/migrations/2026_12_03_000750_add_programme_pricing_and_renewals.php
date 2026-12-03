<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('programmes', function (Blueprint $table): void {
            $table->json('pricing')->nullable();
            $table->boolean('accepts_year_round_applications')->default(false);
        });
        Schema::table('programme_cycles', function (Blueprint $table): void {
            $table->json('pricing_options')->nullable();
        });
        Schema::table('applications', function (Blueprint $table): void {
            $table->json('pricing_snapshot')->nullable();
            $table->foreignId('billing_enrollment_id')->nullable()->constrained('enrollments')->nullOnDelete();
            $table->date('renewal_on')->nullable()->index();
            $table->date('renewal_prompted_for')->nullable();
        });
        $this->setInvoiceCycleNullable(true);
        Schema::table('academy_invoices', function (Blueprint $table): void {
            $table->date('billing_period_start')->nullable();
            $table->date('billing_period_end')->nullable();
            $table->unique(['application_id', 'billing_period_start'], 'invoice_application_billing_period_unique');
        });
    }

    public function down(): void
    {
        throw_if(DB::table('academy_invoices')->whereNull('academy_cycle_id')->exists(), RuntimeException::class, 'Cycle-free invoices prevent rolling back programme pricing.');
        Schema::table('academy_invoices', function (Blueprint $table): void {
            $table->dropUnique('invoice_application_billing_period_unique');
            $table->dropColumn(['billing_period_start', 'billing_period_end']);
        });
        $this->setInvoiceCycleNullable(false);
        Schema::table('applications', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('billing_enrollment_id');
            $table->dropIndex(['renewal_on']);
            $table->dropColumn(['pricing_snapshot', 'renewal_on', 'renewal_prompted_for']);
        });
        Schema::table('programme_cycles', fn (Blueprint $table) => $table->dropColumn('pricing_options'));
        Schema::table('programmes', fn (Blueprint $table) => $table->dropColumn(['pricing', 'accepts_year_round_applications']));
    }

    private function setInvoiceCycleNullable(bool $nullable): void
    {
        $mysql = in_array(DB::getDriverName(), ['mysql', 'mariadb'], true);
        if ($mysql) {
            Schema::table('academy_invoices', fn (Blueprint $table) => $table->dropForeign('invoice_cycle_fk'));
        }
        Schema::table('academy_invoices', fn (Blueprint $table) => $table->foreignId('academy_cycle_id')->nullable($nullable)->change());
        if ($mysql) {
            Schema::table('academy_invoices', function (Blueprint $table): void {
                $table->foreign(['academy_id', 'academy_cycle_id'], 'invoice_cycle_fk')
                    ->references(['academy_id', 'id'])->on('academy_cycles')->restrictOnDelete();
            });
        }
    }
};
