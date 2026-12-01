<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

/**
 * Alleen nieuwe, lege kolommen. quality_notes zijn de meldingen van
 * SeoTextQuality (dashed-seo); de rejected_*-kolommen leggen vast wie wanneer
 * en waarom een meta-voorstel afwees. Toepassen staat al in
 * dashed__content_apply_logs.
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::table('dashed__seo_audit_meta_suggestions', function (Blueprint $table) {
            if (! Schema::hasColumn('dashed__seo_audit_meta_suggestions', 'quality_notes')) {
                $table->json('quality_notes')->nullable()->after('reason');
            }

            if (! Schema::hasColumn('dashed__seo_audit_meta_suggestions', 'rejected_at')) {
                $table->timestamp('rejected_at')->nullable()->after('applied_at');
                $table->unsignedBigInteger('rejected_by')->nullable()->after('rejected_at');
                $table->text('rejection_reason')->nullable()->after('rejected_by');
            }
        });
    }

    public function down(): void
    {
        Schema::table('dashed__seo_audit_meta_suggestions', function (Blueprint $table) {
            $table->dropColumn(['quality_notes', 'rejected_at', 'rejected_by', 'rejection_reason']);
        });
    }
};
