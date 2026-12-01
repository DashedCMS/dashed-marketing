<?php

namespace Dashed\DashedMarketing\Jobs;

use Throwable;
use Illuminate\Bus\Queueable;
use Dashed\DashedAi\Facades\Ai;
use Illuminate\Support\Facades\Log;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Dashed\DashedMarketing\Models\Keyword;
use Dashed\DashedMarketing\Models\SeoAudit;
use Dashed\DashedCore\Models\BackgroundTask;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Dashed\DashedMarketing\Support\MarketingTask;
use Dashed\DashedMarketing\Support\FaqHeadingDetector;
use Dashed\DashedCore\Jobs\Concerns\HandlesQueueFailures;
use Dashed\DashedMarketing\Services\SocialContextBuilder;
use Dashed\DashedMarketing\Services\LinkCandidatesService;
use Dashed\DashedMarketing\Filament\Resources\SeoAuditResource;
use Dashed\DashedMarketing\Services\Prompts\SeoAuditPromptBuilder;

class GenerateSeoAuditJob implements ShouldQueue
{
    use Dispatchable;
    use HandlesQueueFailures;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 2;

    public int $backoff = 30;

    public int $timeout = 600;

    public const TASK_TYPE = 'seo-audit';

    /** Het aantal stappen van runStep(), voor de voortgang in het takenicoon. */
    protected const TASK_STEPS = 7;

    protected ?BackgroundTask $task = null;

    /** De samenvatting uit het eerste meta-antwoord met een samenvatting. */
    protected ?string $metaSummary = null;

    protected int $taskStep = 0;

    public function __construct(
        public string $subjectType,
        public int|string $subjectId,
        public ?int $userId = null,
        public ?string $instruction = null,
        public ?string $locale = null,
    ) {
    }

    public function handle(): void
    {
        $audit = $this->bootstrapAudit();
        if ($audit === null) {
            return;
        }

        // In het takenicoon van dashed-core. De sleutel is het uuid van de
        // job, zodat een tweede poging en failed() dezelfde taak vinden.
        $this->task = MarketingTask::open(
            self::TASK_TYPE,
            __('SEO audit: :naam', ['naam' => $this->taskSubjectName($audit)]),
            MarketingTask::jobKey($this),
            self::TASK_STEPS,
            $this->userId,
            notify: true,
        );
        $this->task?->progress(0, self::TASK_STEPS);

        try {
            $context = $this->buildContext($audit);
        } catch (Throwable $e) {
            $audit->update([
                'status' => 'failed',
                'error_message' => 'Context build failed: '.$e->getMessage(),
            ]);
            $this->task?->fail($e);

            return;
        }

        $this->runStep($audit, 'page_analysis', fn () => $this->analysePage($audit, $context));
        $this->runStep($audit, 'keywords', fn () => $this->suggestKeywords($audit, $context));
        $this->runStep($audit, 'meta', fn () => $this->suggestMeta($audit, $context));
        $this->runStep($audit, 'outline', fn () => $this->generateOutline($audit, $context));
        $this->runStep($audit, 'faqs', fn () => $this->suggestFaqs($audit, $context));
        $this->runStep($audit, 'structured_data', fn () => $this->suggestStructuredData($audit, $context));
        $this->runStep($audit, 'internal_links', fn () => $this->suggestInternalLinks($audit, $context));

        $audit->refresh();
        $audit->update([
            'status' => 'ready',
            'progress_message' => null,
            'overall_score' => $this->calcScore($audit),
            'score_breakdown' => $audit->score_breakdown ?? [],
        ]);

        $this->task?->finish(
            __('Score: :score', ['score' => $audit->overall_score]),
            MarketingTask::url(SeoAuditResource::class, 'review', ['record' => $audit]),
            __('Bekijk audit'),
        );
    }

    public function failed(Throwable $exception): void
    {
        SeoAudit::where('subject_type', $this->subjectType)
            ->where('subject_id', $this->subjectId)
            ->where('status', 'analyzing')
            ->update([
                'status' => 'failed',
                'progress_message' => null,
                'error_message' => 'Job gefaald: '.$exception->getMessage(),
            ]);

        MarketingTask::fail(self::TASK_TYPE, MarketingTask::jobKey($this), $exception);

        $this->reportFailure($exception);
    }

    protected function bootstrapAudit(): ?SeoAudit
    {
        if (! class_exists($this->subjectType)) {
            return null;
        }
        $subject = ($this->subjectType)::find($this->subjectId);
        if (! $subject) {
            return null;
        }

        SeoAudit::query()
            ->where('subject_type', $this->subjectType)
            ->where('subject_id', $this->subjectId)
            ->whereNotIn('status', ['archived', 'failed'])
            ->update(['status' => 'archived', 'archived_at' => now()]);

        return SeoAudit::create([
            'subject_type' => $this->subjectType,
            'subject_id' => (int) $this->subjectId,
            'status' => 'analyzing',
            'locale' => $this->locale ?? $subject->locale ?? app()->getLocale(),
            'instruction' => $this->instruction,
            'created_by' => $this->userId,
            'progress_message' => 'Audit start',
            'score_breakdown' => [],
        ]);
    }

    protected function taskSubjectName(SeoAudit $audit): string
    {
        return (string) rescue(function () use ($audit) {
            $subject = $audit->subject;
            $name = $subject?->name ?? $subject?->title ?? null;
            if (is_array($name)) {
                $name = $name[$audit->locale] ?? reset($name);
            }

            return $name ?: class_basename($this->subjectType).' #'.$this->subjectId;
        }, class_basename($this->subjectType).' #'.$this->subjectId, report: false);
    }

    protected function buildContext(SeoAudit $audit): array
    {
        $subject = $audit->subject;
        $locale = $audit->locale;

        $name = $this->readTranslatable($subject, 'name', $locale)
            ?? $this->readTranslatable($subject, 'title', $locale)
            ?? '';
        $slug = $this->readTranslatable($subject, 'slug', $locale) ?? '';
        $url = '';
        if (method_exists($subject, 'getUrl')) {
            try {
                $url = (string) $subject->getUrl();
            } catch (Throwable) {
                $url = '';
            }
        }

        $metaTitle = '';
        $metaDescription = '';
        if (method_exists($subject, 'metadata') && $subject->metadata) {
            try {
                $metaTitle = (string) $subject->metadata->getTranslation('title', $locale);
                $metaDescription = (string) $subject->metadata->getTranslation('description', $locale);
            } catch (Throwable) {
                //
            }
        }

        $blocks = [];
        if (method_exists($subject, 'customBlocks') && $subject->customBlocks) {
            try {
                $raw = $subject->customBlocks->getTranslation('blocks', $locale);
                if (is_string($raw)) {
                    $raw = json_decode($raw, true) ?: [];
                }
                foreach ((array) $raw as $i => $b) {
                    $blocks[] = [
                        'index' => $i,
                        'type' => $b['type'] ?? 'unknown',
                        'data' => $b['data'] ?? [],
                    ];
                }
            } catch (Throwable) {
                //
            }
        }

        $brand = '';

        try {
            $brand = app(SocialContextBuilder::class)->build('seo');
        } catch (Throwable) {
            //
        }

        $routePool = [];

        try {
            $routePool = app(LinkCandidatesService::class)->allForLocale($locale, 200);
        } catch (Throwable) {
            //
        }

        $existingFaqs = [];
        foreach ($blocks as $b) {
            $type = $b['type'];
            if (in_array($type, (array) config('dashed-marketing.seo_faq_block_types', ['faq']), true)) {
                $items = $b['data']['questions'] ?? $b['data']['faqs'] ?? [];
                foreach ((array) $items as $item) {
                    $existingFaqs[] = [
                        'question' => $item['question'] ?? $item['title'] ?? '',
                        'answer' => $item['description'] ?? $item['content'] ?? $item['answer'] ?? '',
                    ];
                }
            }
        }

        return [
            'subject' => [
                'type' => class_basename($this->subjectType),
                'id' => $audit->subject_id,
                'name' => $name,
                'slug' => $slug,
                'url' => $url,
            ],
            'locale' => $locale,
            'brand' => $brand,
            'user_instruction' => $this->instruction,
            'current_meta' => ['title' => $metaTitle, 'description' => $metaDescription],
            'current_blocks' => $blocks,
            'block_whitelist' => (array) config('dashed-marketing.seo_block_whitelist', []),
            'route_pool' => $routePool,
            'existing_faqs' => $existingFaqs,
        ];
    }

    protected function runStep(SeoAudit $audit, string $step, callable $fn): void
    {
        $audit->update(['progress_message' => "Stap: {$step}"]);

        try {
            $fn();
            $this->markStep($audit, $step, true);
        } catch (Throwable $e) {
            Log::error("GenerateSeoAuditJob: {$step} failed", [
                'audit_id' => $audit->id,
                'error' => $e->getMessage(),
            ]);
            $this->markStep($audit, $step, false);
        }

        $this->task?->progress(++$this->taskStep, self::TASK_STEPS);
    }

    protected function markStep(SeoAudit $audit, string $step, bool $ok): void
    {
        $breakdown = $audit->score_breakdown ?? [];
        if (! $ok) {
            $breakdown[$step] = null;
        }
        $audit->update(['score_breakdown' => $breakdown]);
    }

    protected function calcScore(SeoAudit $audit): int
    {
        $analysis = $audit->pageAnalysis;

        $pieces = [];
        $pieces['content'] = $analysis->readability_score ?? 60;
        $pieces['meta'] = max(20, 100 - ($audit->metaSuggestions()->count() * 10));
        $pieces['structure'] = max(20, 100 - ($audit->blockSuggestions()->count() * 5));
        $pieces['faqs'] = $audit->faqSuggestions()->count() === 0 ? 85 : 60;
        $pieces['schema'] = $audit->structuredDataSuggestions()->count() === 0 ? 90 : 50;
        $pieces['links'] = $audit->internalLinkSuggestions()->count() >= 3 ? 90 : 60;

        $audit->score_breakdown = $pieces;
        $audit->save();

        return (int) round(array_sum($pieces) / count($pieces));
    }

    private function readTranslatable($model, string $attr, string $locale): ?string
    {
        if (method_exists($model, 'getTranslation')) {
            try {
                $v = $model->getTranslation($attr, $locale);

                return is_string($v) ? $v : null;
            } catch (Throwable) {
                //
            }
        }
        $v = $model->{$attr} ?? null;
        if (is_array($v)) {
            return (string) ($v[$locale] ?? reset($v) ?? '');
        }

        return is_string($v) ? $v : null;
    }

    // Step stubs - implemented in Tasks 3.4-3.10. For now they just consume the Ai::json call
    // so the test that stubs it 7 times works and the skeleton is fully exercised.

    protected function analysePage(SeoAudit $audit, array $context): void
    {
        $response = Ai::json(SeoAuditPromptBuilder::pageAnalysis($context)) ?? [];

        $audit->pageAnalysis()->updateOrCreate(
            ['audit_id' => $audit->id],
            [
                'headings_structure' => is_array($response['headings_structure'] ?? null) ? $response['headings_structure'] : null,
                'content_length' => is_numeric($response['content_length'] ?? null) ? (int) $response['content_length'] : null,
                'keyword_density' => is_array($response['keyword_density'] ?? null) ? $response['keyword_density'] : null,
                'alt_text_coverage' => is_array($response['alt_text_coverage'] ?? null) ? $response['alt_text_coverage'] : null,
                'readability_score' => is_numeric($response['readability_score'] ?? null)
                    ? (int) max(0, min(100, $response['readability_score']))
                    : null,
                'notes' => is_string($response['notes'] ?? null) ? $response['notes'] : null,
            ]
        );

        if (! empty($response['summary']) && empty($audit->analysis_summary)) {
            $audit->update(['analysis_summary' => $response['summary']]);
        }
    }

    protected function suggestKeywords(SeoAudit $audit, array $context): void
    {
        $audit->keywords()->delete();
        $types = ['primary', 'secondary', 'longtail', 'lsi', 'gap'];
        $volumes = ['high', 'medium', 'low'];
        $intents = ['informational', 'commercial', 'transactional', 'navigational'];
        $seeded = [];

        // Primary source: non-rejected keywords from the keyword-research table for this locale.
        // These are manually curated, so we trust them over AI invention.
        try {
            $research = Keyword::query()
                ->where('locale', $audit->locale)
                ->where(function ($q) {
                    $q->whereNull('status')->orWhere('status', '!=', 'rejected');
                })
                ->get();

            foreach ($research as $kw) {
                $type = in_array($kw->type, $types, true) ? $kw->type : 'secondary';
                $volume = in_array($kw->volume_indication, $volumes, true) ? $kw->volume_indication : null;
                $notes = $kw->volume_exact ? "Uit zoekwoordonderzoek, {$kw->volume_exact}/mnd" : 'Uit zoekwoordonderzoek';

                $audit->keywords()->create([
                    'keyword' => (string) $kw->keyword,
                    'type' => $type,
                    'intent' => null,
                    'volume_indication' => $volume,
                    'priority' => 'medium',
                    'notes' => $notes,
                ]);

                $seeded[mb_strtolower(trim((string) $kw->keyword))] = true;
            }
        } catch (Throwable) {
            //
        }

        // Secondary: AI augments with LSI + gap keywords that aren't in the research.
        // The prompt knows which keywords are already seeded so it can focus on gaps.
        $response = Ai::json(SeoAuditPromptBuilder::keywords(array_merge($context, [
            'seeded_keywords' => array_values(array_map('trim', array_keys($seeded))),
        ]))) ?? [];

        foreach ((array) ($response['suggestions'] ?? []) as $k) {
            if (! is_array($k)) {
                continue;
            }
            $keyword = trim((string) ($k['keyword'] ?? ''));
            $type = $k['type'] ?? null;
            if ($keyword === '' || ! in_array($type, $types, true)) {
                continue;
            }
            // Skip duplicates of the seeded keywords.
            if (isset($seeded[mb_strtolower($keyword)])) {
                continue;
            }
            // Only accept AI augmentation for LSI + gap types. Primary/secondary/longtail
            // come from the curated research and should not be inflated by AI.
            if (! in_array($type, ['lsi', 'gap'], true)) {
                continue;
            }

            $audit->keywords()->create([
                'keyword' => $keyword,
                'type' => $type,
                'intent' => in_array($k['intent'] ?? null, $intents, true) ? $k['intent'] : null,
                'volume_indication' => in_array($k['volume_indication'] ?? null, $volumes, true) ? $k['volume_indication'] : null,
                'priority' => $this->normalisePriority($k['priority'] ?? null),
                'notes' => is_string($k['notes'] ?? null) ? $k['notes'] : null,
            ]);
        }
    }

    protected function suggestMeta(SeoAudit $audit, array $context): void
    {
        // Het meta-prompt vroeg om "het primaire keyword" zonder het mee te
        // geven. De keywords-stap draait hiervoor, dus ze staan er al.
        $keyword = $this->primaryKeyword($audit);
        $siteId = $this->siteIdFor($audit);
        $context['primary_keyword'] = $keyword;
        $context['brand_rules'] = self::qualityAvailable()
            ? \Dashed\DashedSeo\Quality\SeoTextQuality::brandPromptLines($siteId)
            : [];

        $prompt = SeoAuditPromptBuilder::meta($context);
        $suggestions = $this->metaSuggestionsFrom(Ai::json($prompt) ?? []);
        $notes = $this->qualityNotesFor($suggestions, $keyword, $siteId);

        // Eén herkansing voor alles wat niet door de controle kwam. Per veld
        // telt de versie met de minste meldingen.
        $failing = array_filter($notes);

        if ($failing !== []) {
            $issues = [];
            foreach ($failing as $field => $fieldNotes) {
                foreach ($fieldNotes as $note) {
                    $issues[] = "{$field}: {$note}";
                }
            }

            $retry = $this->metaSuggestionsFrom(Ai::json(
                \Dashed\DashedSeo\Quality\SeoTextQuality::retryPrompt($prompt, $issues)
            ) ?? []);
            $retryNotes = $this->qualityNotesFor($retry, $keyword, $siteId);

            foreach (array_keys($failing) as $field) {
                if (isset($retry[$field]) && count($retryNotes[$field] ?? []) < count($notes[$field])) {
                    $suggestions[$field] = $retry[$field];
                    $notes[$field] = $retryNotes[$field] ?? [];
                }
            }
        }

        foreach ($suggestions as $field => $s) {
            $current = $this->currentMetaValue($audit, $field, $context);

            $audit->metaSuggestions()->updateOrCreate(
                ['field' => $field],
                [
                    'current_value' => $current,
                    'suggested_value' => $s['value'],
                    'reason' => $s['reason'],
                    'priority' => $this->normalisePriority($s['priority']),
                    'status' => 'pending',
                    'quality_notes' => ($notes[$field] ?? []) === [] ? null : array_values($notes[$field]),
                    'rejected_at' => null,
                    'rejected_by' => null,
                    'rejection_reason' => null,
                ]
            );
        }

        if ($this->metaSummary && empty($audit->analysis_summary)) {
            $audit->update(['analysis_summary' => $this->metaSummary]);
        }
    }

    /**
     * De bruikbare voorstellen uit een AI-antwoord, per veld.
     *
     * @return array<string, array{value: string, reason: ?string, priority: ?string}>
     */
    protected function metaSuggestionsFrom(array $response): array
    {
        $allowed = ['name', 'slug', 'excerpt', 'meta_title', 'meta_description'];
        $out = [];

        foreach ((array) ($response['suggestions'] ?? []) as $s) {
            if (! is_array($s)) {
                continue;
            }
            $field = $s['field'] ?? null;
            $value = $s['suggested_value'] ?? null;
            if (! in_array($field, $allowed, true) || ! is_string($value) || trim($value) === '') {
                continue;
            }

            $out[$field] = [
                'value' => trim($value),
                'reason' => is_string($s['reason'] ?? null) ? $s['reason'] : null,
                'priority' => is_string($s['priority'] ?? null) ? $s['priority'] : null,
            ];
        }

        if ($this->metaSummary === null && ! empty($response['summary']) && is_string($response['summary'])) {
            $this->metaSummary = $response['summary'];
        }

        return $out;
    }

    /**
     * Meldingen van SeoTextQuality per veld. Alleen voor meta title en meta
     * description, en alleen als dashed-seo er is; zonder dat pakket blijft
     * alles zoals het was.
     *
     * @param  array<string, array{value: string}>  $suggestions
     * @return array<string, array<int, string>>
     */
    protected function qualityNotesFor(array $suggestions, ?string $keyword, ?string $siteId = null): array
    {
        if (! self::qualityAvailable()) {
            return [];
        }

        $notes = [];

        foreach (['meta_title', 'meta_description'] as $field) {
            if (isset($suggestions[$field])) {
                $notes[$field] = \Dashed\DashedSeo\Quality\SeoTextQuality::check($field, $suggestions[$field]['value'], $siteId, $keyword);
            }
        }

        return $notes;
    }

    /**
     * De site van het onderwerp, voor de merkregels en drempels. Een audit
     * heeft zelf geen site; zonder site_ids op het onderwerp valt
     * Customsetting terug op de actieve site, en dat is op een site met maar
     * een site ook de goede.
     */
    protected function siteIdFor(SeoAudit $audit): ?string
    {
        $siteIds = $audit->subject?->site_ids ?? null;

        if (is_array($siteIds) && $siteIds !== []) {
            $eerste = reset($siteIds);

            return is_scalar($eerste) && (string) $eerste !== '' ? (string) $eerste : null;
        }

        return null;
    }

    protected function primaryKeyword(SeoAudit $audit): ?string
    {
        $keyword = $audit->keywords()
            ->where('type', 'primary')
            ->orderByRaw("CASE priority WHEN 'high' THEN 0 WHEN 'medium' THEN 1 ELSE 2 END")
            ->orderBy('id')
            ->value('keyword');

        return is_string($keyword) && trim($keyword) !== '' ? trim($keyword) : null;
    }

    protected static function qualityAvailable(): bool
    {
        return class_exists(\Dashed\DashedSeo\Quality\SeoTextQuality::class);
    }

    private function currentMetaValue(SeoAudit $audit, string $field, array $context): ?string
    {
        if ($field === 'meta_title') {
            return $context['current_meta']['title'] ?? null;
        }
        if ($field === 'meta_description') {
            return $context['current_meta']['description'] ?? null;
        }
        $subject = $audit->subject;
        if (! $subject) {
            return null;
        }

        return $this->readTranslatable($subject, $field, $audit->locale);
    }

    private function normalisePriority(?string $p): string
    {
        return in_array($p, ['high', 'medium', 'low'], true) ? $p : 'medium';
    }

    protected function generateOutline(SeoAudit $audit, array $context): void
    {
        $response = Ai::json(SeoAuditPromptBuilder::outline($context)) ?? [];

        $h1 = is_string($response['h1'] ?? null) ? trim($response['h1']) : '';
        $summary = is_string($response['summary'] ?? null) ? trim($response['summary']) : '';

        $headings = [];
        foreach ((array) ($response['headings'] ?? []) as $h) {
            if (! is_array($h)) {
                continue;
            }
            $level = (int) ($h['level'] ?? 2);
            if (! in_array($level, [2, 3], true)) {
                $level = 2;
            }
            $text = is_string($h['text'] ?? null) ? trim($h['text']) : '';
            if ($text === '') {
                continue;
            }
            if (FaqHeadingDetector::isFaq($text)) {
                continue;
            }
            $headings[] = ['level' => $level, 'text' => $text];
        }

        if ($h1 === '' && $summary === '' && empty($headings)) {
            // AI returned nothing usable; leave the outline untouched.
            return;
        }

        $audit->outline()->updateOrCreate(
            ['audit_id' => $audit->id],
            [
                'h1' => $h1 !== '' ? $h1 : null,
                'summary' => $summary !== '' ? $summary : null,
                'headings' => $headings,
                'content_generated_at' => null,
            ]
        );
    }

    protected function suggestFaqs(SeoAudit $audit, array $context): void
    {
        $response = Ai::json(SeoAuditPromptBuilder::faqs($context)) ?? [];

        $audit->faqSuggestions()->delete();

        foreach ((array) ($response['suggestions'] ?? []) as $i => $f) {
            if (! is_array($f)) {
                continue;
            }
            $q = trim((string) ($f['question'] ?? ''));
            $a = trim((string) ($f['answer'] ?? ''));
            if ($q === '' || $a === '') {
                continue;
            }

            $audit->faqSuggestions()->create([
                'sort_order' => $i,
                'question' => $q,
                'answer' => $a,
                'target_keyword' => is_string($f['target_keyword'] ?? null) ? $f['target_keyword'] : null,
                'priority' => $this->normalisePriority($f['priority'] ?? null),
                'status' => 'pending',
            ]);
        }
    }

    protected function suggestStructuredData(SeoAudit $audit, array $context): void
    {
        $response = Ai::json(SeoAuditPromptBuilder::structuredData($context)) ?? [];

        $audit->structuredDataSuggestions()->delete();

        foreach ((array) ($response['suggestions'] ?? []) as $s) {
            if (! is_array($s)) {
                continue;
            }
            $schema = trim((string) ($s['schema_type'] ?? ''));
            $jsonLd = (string) ($s['json_ld'] ?? '');

            if ($schema === '' || $jsonLd === '') {
                continue;
            }

            if (json_decode($jsonLd, true) === null) {
                continue;
            }

            $audit->structuredDataSuggestions()->updateOrCreate(
                ['schema_type' => $schema],
                [
                    'json_ld' => $jsonLd,
                    'reason' => is_string($s['reason'] ?? null) ? $s['reason'] : null,
                    'priority' => $this->normalisePriority($s['priority'] ?? null),
                    'status' => 'pending',
                ]
            );
        }
    }

    protected function suggestInternalLinks(SeoAudit $audit, array $context): void
    {
        $response = Ai::json(SeoAuditPromptBuilder::internalLinks($context)) ?? [];

        $validUrls = array_flip(array_column($context['route_pool'], 'url'));
        $selfPath = $this->normalizeLinkPath((string) ($context['subject']['url'] ?? ''));

        $audit->internalLinkSuggestions()->delete();

        foreach ((array) ($response['suggestions'] ?? []) as $s) {
            if (! is_array($s)) {
                continue;
            }
            $anchor = trim((string) ($s['anchor_text'] ?? ''));
            $url = trim((string) ($s['target_url'] ?? ''));
            $context_desc = trim((string) ($s['context_description'] ?? ''));

            if ($anchor === '' || $url === '' || ! isset($validUrls[$url])) {
                continue;
            }

            if ($selfPath !== '' && $this->normalizeLinkPath($url) === $selfPath) {
                continue;
            }

            $audit->internalLinkSuggestions()->create([
                'anchor_text' => $anchor,
                'target_url' => $url,
                'target_subject_type' => is_string($s['target_subject_type'] ?? null) ? $s['target_subject_type'] : null,
                'target_subject_id' => is_numeric($s['target_subject_id'] ?? null) ? (int) $s['target_subject_id'] : null,
                'context_description' => $context_desc,
                'reason' => is_string($s['reason'] ?? null) ? $s['reason'] : null,
                'priority' => $this->normalisePriority($s['priority'] ?? null),
                'status' => 'pending',
            ]);
        }
    }

    /**
     * Normaliseert een URL of pad zodat self-link checks consistent zijn:
     * "https://site.nl/foo/" en "/foo" worden allebei "/foo". Root wordt "/".
     */
    public static function normalizeLinkPath(string $url): string
    {
        $url = trim($url);
        if ($url === '') {
            return '';
        }

        $path = parse_url($url, PHP_URL_PATH);
        if (! is_string($path) || $path === '') {
            $path = $url;
        }

        $path = '/'.trim($path, '/');

        return mb_strtolower($path);
    }
}
