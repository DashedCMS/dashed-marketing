<?php

namespace Dashed\DashedMarketing\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SeoAuditMetaSuggestion extends Model
{
    protected $table = 'dashed__seo_audit_meta_suggestions';

    protected $fillable = [
        'audit_id', 'field',
        'current_value', 'suggested_value',
        'reason', 'priority', 'status', 'applied_at',
        'quality_notes', 'rejected_at', 'rejected_by', 'rejection_reason',
    ];

    protected $casts = [
        'applied_at' => 'datetime',
        'rejected_at' => 'datetime',
        'quality_notes' => 'array',
    ];

    /** Afwijzen met wie, wanneer en eventueel waarom. Een toegepast voorstel draai je terug, niet af. */
    public function reject(?int $userId = null, ?string $reason = null): bool
    {
        if (! in_array($this->status, ['pending', 'edited'], true)) {
            return false;
        }

        $reason = trim((string) $reason);

        return $this->update([
            'status' => 'rejected',
            'rejected_at' => now(),
            'rejected_by' => $userId,
            'rejection_reason' => $reason === '' ? null : mb_substr($reason, 0, 1000),
        ]);
    }

    public function audit(): BelongsTo
    {
        return $this->belongsTo(SeoAudit::class, 'audit_id');
    }
}
