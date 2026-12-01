<?php

namespace Dashed\DashedMarketing\Filament\Resources\SeoAuditResource\Pages;

use Filament\Resources\Pages\Page;
use Illuminate\Support\Facades\DB;
use Filament\Notifications\Notification;
use Dashed\DashedMarketing\Models\SeoAudit;
use Dashed\DashedMarketing\Models\ContentApplyLog;
use Dashed\DashedMarketing\Jobs\GenerateSeoAuditJob;
use Dashed\DashedMarketing\Services\SeoAuditApplier;
use Dashed\DashedMarketing\Jobs\GenerateOutlineContentJob;
use Dashed\DashedMarketing\Filament\Resources\SeoAuditResource;

class ReviewSeoAudit extends Page
{
    protected static string $resource = SeoAuditResource::class;

    protected string $view = 'dashed-marketing::filament.pages.review-seo-audit';

    public SeoAudit $record;

    /**
     * @var array<string, array<int>>
     */
    public array $selected = [
        'meta' => [],
        'blocks' => [],
        'faqs' => [],
        'structured_data' => [],
    ];

    /**
     * @var array<int, string>
     */
    public array $editedMeta = [];

    /** Optionele reden bij afwijzen van meta-voorstellen, los of in bulk. */
    public string $metaRejectReason = '';

    /**
     * @var array<int, string>
     */
    public array $editedBlocks = [];

    /**
     * @var array<int, array{question: string, answer: string}>
     */
    public array $editedFaqs = [];

    public string $faqApplyTarget = 'existing';

    public ?string $outlineH1 = null;

    public ?string $outlineSummary = null;

    /**
     * @var array<int, array{level: int, text: string}>
     */
    public array $outlineHeadings = [];

    public bool $outlineGenerating = false;

    public string $subjectUpdatedAtSnapshot = '';

    public string $newLinkAnchor = '';

    public string $newLinkUrl = '';

    public string $newLinkContext = '';

    public string $newLinkPriority = 'medium';

    public string $newKeyword = '';

    public string $newKeywordType = 'gap';

    public string $newKeywordIntent = 'informational';

    public string $newKeywordPriority = 'medium';

    /**
     * Per-type quick-add inputs (één veldje per kopje in de UI). Houdt de
     * generieke onderaan-formulier voor wanneer je intent/priority handmatig
     * wilt zetten, deze veldjes zijn voor snel keyword toevoegen.
     *
     * @var array<string, string>
     */
    public array $newKeywordByType = [
        'primary' => '',
        'secondary' => '',
        'longtail' => '',
        'lsi' => '',
        'gap' => '',
    ];

    /**
     * Bulk-selectie voor verwijderen. Bevat keyword-ids.
     *
     * @var array<int, int>
     */
    public array $selectedKeywords = [];

    public function mount(SeoAudit $record): void
    {
        $this->record = $record;
        $this->subjectUpdatedAtSnapshot = $record->subject?->updated_at?->toIso8601String() ?? '';
        $this->faqApplyTarget = $this->detectExistingFaqBlock($record) ? 'existing' : 'new';

        $this->seedEditedValues();
        $this->defaultSelectAll();
        $this->outlineGenerating = (bool) $record->outline?->content_generating_at;
    }

    protected function detectExistingFaqBlock(SeoAudit $record): bool
    {
        $subject = $record->subject;
        if (! $subject) {
            return false;
        }

        $blocks = [];
        $translatable = (array) ($subject->translatable ?? []);
        if (in_array('content', $translatable, true) && method_exists($subject, 'getTranslation')) {
            try {
                $content = $subject->getTranslation('content', $record->locale);
                if (is_array($content)) {
                    $blocks = $content;
                }
            } catch (\Throwable) {
                //
            }
        }

        if (empty($blocks) && method_exists($subject, 'customBlocks')) {
            $customBlocks = $subject->customBlocks()->first();
            if ($customBlocks) {
                try {
                    $blocks = (array) ($customBlocks->getTranslation('blocks', $record->locale) ?? []);
                } catch (\Throwable) {
                    //
                }
            }
        }

        $faqTypes = (array) config('dashed-marketing.seo_faq_block_types', ['faq']);
        foreach ($blocks as $b) {
            if (in_array($b['type'] ?? null, $faqTypes, true)) {
                return true;
            }
        }

        return false;
    }

    protected function seedEditedValues(): void
    {
        $this->editedMeta = [];
        foreach ($this->record->metaSuggestions as $s) {
            $this->editedMeta[$s->id] = (string) $s->suggested_value;
        }

        $this->editedBlocks = [];
        foreach ($this->record->blockSuggestions as $s) {
            $this->editedBlocks[$s->id] = (string) $s->suggested_value;
        }

        $this->editedFaqs = [];
        foreach ($this->record->faqSuggestions as $s) {
            $this->editedFaqs[$s->id] = [
                'question' => (string) $s->question,
                'answer' => (string) $s->answer,
            ];
        }

        $outline = $this->record->outline;
        $this->outlineH1 = $outline?->h1;
        $this->outlineSummary = $outline?->summary;
        $this->outlineHeadings = collect($outline?->headings ?? [])
            ->map(fn ($h) => [
                'level' => in_array((int) ($h['level'] ?? 2), [2, 3], true) ? (int) $h['level'] : 2,
                'text' => (string) ($h['text'] ?? ''),
            ])
            ->filter(fn ($h) => $h['text'] !== '')
            ->values()
            ->all();
    }

    public function pollAudit(): void
    {
        $freshStatus = DB::table('dashed__seo_audits')
            ->where('id', $this->record->id)
            ->value('status');

        if ($freshStatus !== null && $freshStatus !== $this->record->status) {
            $this->record->refresh();
            $this->seedEditedValues();
            $this->defaultSelectAll();
        }

        $generatingAt = DB::table('dashed__seo_audit_outlines')
            ->where('audit_id', $this->record->id)
            ->value('content_generating_at');

        $isGenerating = $generatingAt !== null;

        if ($isGenerating !== $this->outlineGenerating) {
            $this->outlineGenerating = $isGenerating;

            if (! $isGenerating) {
                $this->record->refresh();
                $this->seedEditedValues();
                $this->defaultSelectAll();
            }
        }

        $this->refreshFaqApplyTarget();
    }

    protected function refreshFaqApplyTarget(): void
    {
        $subject = $this->record->subject;
        if ($subject && method_exists($subject, 'customBlocks')) {
            $subject->unsetRelation('customBlocks');
        }

        $this->faqApplyTarget = $this->detectExistingFaqBlock($this->record) ? 'existing' : 'new';
    }

    protected function defaultSelectAll(): void
    {
        $allowed = ['pending', 'edited', 'applied'];

        $this->selected = [
            'meta' => $this->record->metaSuggestions()->whereIn('status', $allowed)->pluck('id')->all(),
            'blocks' => $this->record->blockSuggestions()->whereIn('status', $allowed)->pluck('id')->all(),
            'faqs' => $this->record->faqSuggestions()->whereIn('status', $allowed)->pluck('id')->all(),
            'structured_data' => $this->record->structuredDataSuggestions()->whereIn('status', $allowed)->pluck('id')->all(),
        ];
    }

    public function selectAll(): void
    {
        $this->defaultSelectAll();
    }

    public function deselectAll(): void
    {
        $this->selected = ['meta' => [], 'blocks' => [], 'faqs' => [], 'structured_data' => []];
    }

    public function applySelected(): void
    {
        $this->syncEditedValuesToDb();

        try {
            $res = app(SeoAuditApplier::class)->applySelected(
                $this->record,
                array_merge($this->selected, ['faq_target' => $this->faqApplyTarget]),
                userId: auth()->id(),
            );
        } catch (\Throwable $e) {
            Notification::make()
                ->title(__('Toepassen mislukt'))
                ->body($e->getMessage())
                ->danger()
                ->send();

            return;
        }

        Notification::make()
            ->title($res->summary())
            ->success()
            ->send();

        $this->record->refresh();
        $this->seedEditedValues();
        $this->defaultSelectAll();
        $this->refreshFaqApplyTarget();
    }

    public function applyAllPendingInTab(string $tab): void
    {
        $map = [
            'meta' => $this->record->metaSuggestions()->whereIn('status', ['pending', 'edited'])->pluck('id')->all(),
            'blocks' => $this->record->blockSuggestions()->whereIn('status', ['pending', 'edited'])->pluck('id')->all(),
            'faqs' => $this->record->faqSuggestions()->whereIn('status', ['pending', 'edited'])->pluck('id')->all(),
            'structured_data' => $this->record->structuredDataSuggestions()->whereIn('status', ['pending', 'edited'])->pluck('id')->all(),
        ];
        $this->selected = array_merge($this->selected, [$tab => $map[$tab] ?? []]);
        $this->applySelected();
    }

    public function applyMetaOne(int $id): void
    {
        $this->selected['meta'] = [$id];
        $this->applySelected();
    }

    public function rejectMetaOne(int $id): void
    {
        $this->rejectMeta([$id]);
    }

    /** Alle aangevinkte meta-voorstellen in een keer afwijzen. */
    public function rejectSelectedMeta(): void
    {
        $this->rejectMeta(array_map('intval', (array) ($this->selected['meta'] ?? [])));
    }

    /**
     * Legt per voorstel vast wie, wanneer en waarom. Alleen binnen deze audit:
     * de id's komen uit de browser.
     *
     * @param  array<int, int>  $ids
     */
    protected function rejectMeta(array $ids): void
    {
        $aantal = 0;

        foreach ($this->record->metaSuggestions()->whereIn('id', $ids)->get() as $suggestion) {
            if ($suggestion->reject(auth()->id(), $this->metaRejectReason)) {
                $aantal++;
            }
        }

        $this->metaRejectReason = '';
        $this->selected['meta'] = [];
        $this->record->refresh();

        Notification::make()
            ->title($aantal === 1 ? __('Meta voorstel afgewezen') : __(':aantal meta voorstellen afgewezen', ['aantal' => $aantal]))
            ->send();
    }

    public function applyBlockOne(int $id): void
    {
        $this->selected['blocks'] = [$id];
        $this->applySelected();
    }

    public function rejectBlockOne(int $id): void
    {
        $this->record->blockSuggestions()->where('id', $id)->update(['status' => 'rejected']);
        Notification::make()->title(__('Blok voorstel afgewezen'))->send();
    }

    public function acknowledgeLink(int $id): void
    {
        $this->record->internalLinkSuggestions()->where('id', $id)->update(['status' => 'acknowledged']);
        Notification::make()->title(__('Link gemarkeerd als bekeken'))->send();
    }

    public function rejectLink(int $id): void
    {
        $this->record->internalLinkSuggestions()->where('id', $id)->update(['status' => 'rejected']);
        Notification::make()->title(__('Link afgewezen'))->send();
    }

    public function saveOutline(): void
    {
        $headings = array_values(array_filter(array_map(fn ($h) => [
            'level' => in_array((int) ($h['level'] ?? 2), [2, 3], true) ? (int) $h['level'] : 2,
            'text' => trim((string) ($h['text'] ?? '')),
        ], $this->outlineHeadings), fn ($h) => $h['text'] !== ''));

        $this->record->outline()->updateOrCreate(
            ['audit_id' => $this->record->id],
            [
                'h1' => $this->outlineH1 !== null && trim($this->outlineH1) !== '' ? trim($this->outlineH1) : null,
                'summary' => $this->outlineSummary !== null && trim($this->outlineSummary) !== '' ? trim($this->outlineSummary) : null,
                'headings' => $headings,
            ]
        );

        Notification::make()->title(__('Outline opgeslagen'))->success()->send();
    }

    public function addOutlineHeading(): void
    {
        $this->outlineHeadings[] = ['level' => 2, 'text' => ''];
    }

    public function removeOutlineHeading(int $index): void
    {
        if (isset($this->outlineHeadings[$index])) {
            unset($this->outlineHeadings[$index]);
            $this->outlineHeadings = array_values($this->outlineHeadings);
        }
    }

    public function generateOutlineContent(): void
    {
        $this->saveOutline();
        $this->record->refresh();
        $outline = $this->record->outline;

        if (! $outline || empty($outline->headings)) {
            Notification::make()
                ->title(__('Geen headings om content voor te genereren'))
                ->warning()
                ->send();

            return;
        }

        if ($outline->content_generating_at !== null) {
            Notification::make()
                ->title(__('Content-generatie loopt al'))
                ->body(__('Even geduld - de voorstellen verschijnen zodra de job klaar is.'))
                ->warning()
                ->send();

            return;
        }

        $outline->update(['content_generating_at' => now()]);
        GenerateOutlineContentJob::dispatch($this->record->id, auth()->id());

        $this->outlineGenerating = true;

        Notification::make()
            ->title(__('Content-generatie gestart'))
            ->body(__('De voorstellen verschijnen automatisch in de Blokken-tab zodra ze klaar zijn.'))
            ->success()
            ->send();
    }

    public function addInternalLink(): void
    {
        $anchor = trim($this->newLinkAnchor);
        $url = trim($this->newLinkUrl);
        $context = trim($this->newLinkContext);

        if ($anchor === '' || $url === '' || $context === '') {
            Notification::make()
                ->title(__('Vul anker, URL en context in'))
                ->warning()
                ->send();

            return;
        }

        $subjectUrl = '';
        if ($this->record->subject && method_exists($this->record->subject, 'getUrl')) {
            try {
                $subjectUrl = (string) $this->record->subject->getUrl();
            } catch (\Throwable) {
                $subjectUrl = '';
            }
        }
        $selfPath = GenerateSeoAuditJob::normalizeLinkPath($subjectUrl);
        if ($selfPath !== '' && GenerateSeoAuditJob::normalizeLinkPath($url) === $selfPath) {
            Notification::make()
                ->title(__('Interne links mogen niet naar dezelfde pagina wijzen'))
                ->warning()
                ->send();

            return;
        }

        $priority = in_array($this->newLinkPriority, ['high', 'medium', 'low'], true)
            ? $this->newLinkPriority
            : 'medium';

        $this->record->internalLinkSuggestions()->create([
            'anchor_text' => mb_substr($anchor, 0, 500),
            'target_url' => mb_substr($url, 0, 2048),
            'context_description' => $context,
            'priority' => $priority,
            'status' => 'pending',
        ]);

        $this->newLinkAnchor = '';
        $this->newLinkUrl = '';
        $this->newLinkContext = '';
        $this->newLinkPriority = 'medium';

        $this->record->refresh();

        Notification::make()
            ->title(__('Interne link toegevoegd'))
            ->success()
            ->send();
    }

    public function addKeyword(): void
    {
        $allowedTypes = ['primary', 'secondary', 'longtail', 'lsi', 'gap'];
        $allowedIntents = ['informational', 'commercial', 'transactional', 'navigational'];
        $allowedPriorities = ['high', 'medium', 'low'];

        $type = in_array($this->newKeywordType, $allowedTypes, true) ? $this->newKeywordType : 'gap';
        $intent = in_array($this->newKeywordIntent, $allowedIntents, true) ? $this->newKeywordIntent : null;
        $priority = in_array($this->newKeywordPriority, $allowedPriorities, true) ? $this->newKeywordPriority : 'medium';

        $keywords = $this->splitKeywordInput($this->newKeyword);
        if ($keywords === []) {
            Notification::make()
                ->title(__('Vul een keyword in'))
                ->warning()
                ->send();

            return;
        }

        [$added, $duplicates] = $this->createKeywords($keywords, $type, $intent ?? 'informational', $priority);

        $this->newKeyword = '';
        $this->newKeywordType = 'gap';
        $this->newKeywordIntent = 'informational';
        $this->newKeywordPriority = 'medium';

        $this->record->refresh();

        $this->notifyKeywordResult($added, $duplicates);
    }

    public function removeKeyword(int $id): void
    {
        $keyword = $this->record->keywords()->whereKey($id)->first();
        if (! $keyword) {
            return;
        }

        $label = $keyword->keyword;
        $keyword->delete();

        // Houd selectie consistent: als de id in de bulk-selectie zat, eruit.
        $this->selectedKeywords = array_values(array_filter(
            $this->selectedKeywords,
            fn ($selectedId) => (int) $selectedId !== (int) $id,
        ));

        $this->record->refresh();

        Notification::make()
            ->title(__('Keyword verwijderd'))
            ->body($label)
            ->success()
            ->send();
    }

    /**
     * Snel keyword toevoegen aan een bepaald kopje (primary/secondary/etc.).
     * Pakt de input uit $newKeywordByType[$type] en valt voor intent +
     * priority terug op zinvolle defaults. Voor handmatige intent/priority
     * blijft het uitgebreidere formulier onderaan beschikbaar.
     */
    public function addKeywordToType(string $type): void
    {
        $allowedTypes = ['primary', 'secondary', 'longtail', 'lsi', 'gap'];
        if (! in_array($type, $allowedTypes, true)) {
            return;
        }

        $keywords = $this->splitKeywordInput((string) ($this->newKeywordByType[$type] ?? ''));
        if ($keywords === []) {
            Notification::make()
                ->title(__('Vul een keyword in'))
                ->warning()
                ->send();

            return;
        }

        $intentByType = [
            'primary' => 'commercial',
            'secondary' => 'commercial',
            'longtail' => 'informational',
            'lsi' => 'informational',
            'gap' => 'informational',
        ];
        $priorityByType = [
            'primary' => 'high',
            'secondary' => 'medium',
            'longtail' => 'medium',
            'lsi' => 'low',
            'gap' => 'low',
        ];

        [$added, $duplicates] = $this->createKeywords($keywords, $type, $intentByType[$type], $priorityByType[$type]);

        $this->newKeywordByType[$type] = '';
        $this->record->refresh();

        $this->notifyKeywordResult($added, $duplicates, $type);
    }

    /**
     * Splits een input-string op komma's en/of newlines, trimt elke entry,
     * dedupliceert case-insensitive en gooit lege strings weg.
     *
     * @return array<int, string>
     */
    protected function splitKeywordInput(string $raw): array
    {
        $parts = preg_split('/[,\n\r]+/u', $raw) ?: [];
        $parts = array_map('trim', $parts);
        $parts = array_filter($parts, fn ($s) => $s !== '');

        $seen = [];
        $unique = [];
        foreach ($parts as $part) {
            $key = mb_strtolower($part);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $unique[] = $part;
        }

        return $unique;
    }

    /**
     * Bulk-create keywords. Slaat bestaande (case-insensitive) over en
     * geeft [aantal toegevoegd, aantal duplicates] terug.
     *
     * @param  array<int, string>  $keywords
     * @return array{0:int, 1:array<int, string>}
     */
    protected function createKeywords(array $keywords, string $type, string $intent, string $priority): array
    {
        if ($keywords === []) {
            return [0, []];
        }

        $existing = $this->record->keywords()
            ->whereIn('keyword', $keywords)
            ->orWhereIn('keyword', array_map('mb_strtolower', $keywords))
            ->pluck('keyword')
            ->map(fn ($k) => mb_strtolower((string) $k))
            ->all();

        $added = 0;
        $duplicates = [];

        foreach ($keywords as $keyword) {
            if (in_array(mb_strtolower($keyword), $existing, true)) {
                $duplicates[] = $keyword;

                continue;
            }

            $this->record->keywords()->create([
                'keyword' => mb_substr($keyword, 0, 500),
                'type' => $type,
                'intent' => $intent,
                'priority' => $priority,
                'notes' => 'Handmatig toegevoegd',
            ]);

            $existing[] = mb_strtolower($keyword);
            $added++;
        }

        return [$added, $duplicates];
    }

    /**
     * @param  array<int, string>  $duplicates
     */
    protected function notifyKeywordResult(int $added, array $duplicates, ?string $type = null): void
    {
        if ($added === 0 && $duplicates === []) {
            return;
        }

        if ($added === 0) {
            Notification::make()
                ->title(__('Alle keywords stonden er al'))
                ->body(implode(', ', $duplicates))
                ->warning()
                ->send();

            return;
        }

        $title = $type !== null
            ? __(':aantal keyword(s) toegevoegd aan :type', ['aantal' => $added, 'type' => $type])
            : __(':aantal keyword(s) toegevoegd', ['aantal' => $added]);

        $body = $duplicates !== []
            ? __('Overgeslagen (al aanwezig): :lijst', ['lijst' => implode(', ', $duplicates)])
            : null;

        $notification = Notification::make()->title($title)->success();
        if ($body !== null) {
            $notification->body($body);
        }
        $notification->send();
    }

    /**
     * Toggle select-all voor één kopje: als alle keywords van dit type al
     * geselecteerd zijn deselecteert hij ze, anders selecteert hij ze allemaal.
     */
    public function toggleSelectKeywordsOfType(string $type): void
    {
        $allowedTypes = ['primary', 'secondary', 'longtail', 'lsi', 'gap'];
        if (! in_array($type, $allowedTypes, true)) {
            return;
        }

        $ids = $this->record->keywords()
            ->where('type', $type)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        if ($ids === []) {
            return;
        }

        $current = array_map('intval', $this->selectedKeywords);
        $allSelected = array_diff($ids, $current) === [];

        if ($allSelected) {
            // Verwijder alle ids van dit type uit de selectie.
            $this->selectedKeywords = array_values(array_diff($current, $ids));
        } else {
            // Voeg ontbrekende ids van dit type toe.
            $this->selectedKeywords = array_values(array_unique(array_merge($current, $ids)));
        }
    }

    /**
     * Verwijder alle geselecteerde keywords in één keer. Werkt op
     * $selectedKeywords (ids) die via checkboxes per kopje gevuld worden.
     */
    public function removeSelectedKeywords(): void
    {
        $ids = array_values(array_filter(array_map('intval', $this->selectedKeywords)));
        if ($ids === []) {
            Notification::make()
                ->title(__('Selecteer eerst keywords'))
                ->warning()
                ->send();

            return;
        }

        $deleted = $this->record->keywords()->whereIn('id', $ids)->delete();

        $this->selectedKeywords = [];
        $this->record->refresh();

        Notification::make()
            ->title(__(':aantal keyword(s) verwijderd', ['aantal' => $deleted]))
            ->success()
            ->send();
    }

    public function rollbackAudit(): void
    {
        try {
            app(SeoAuditApplier::class)->rollbackAudit($this->record);
        } catch (\Throwable $e) {
            Notification::make()
                ->title(__('Rollback mislukt'))
                ->body($e->getMessage())
                ->danger()
                ->send();

            return;
        }

        Notification::make()->title(__('Audit teruggedraaid'))->success()->send();
        $this->record->refresh();
    }

    public function revertLog(int $logId): void
    {
        $log = ContentApplyLog::find($logId);
        if (! $log) {
            Notification::make()->title(__('Log niet gevonden'))->danger()->send();

            return;
        }

        try {
            app(SeoAuditApplier::class)->revertOne($log);
        } catch (\Throwable $e) {
            Notification::make()
                ->title(__('Revert mislukt'))
                ->body($e->getMessage())
                ->danger()
                ->send();

            return;
        }

        Notification::make()->title(__('Wijziging teruggedraaid'))->success()->send();
    }

    public function regenerate(): void
    {
        GenerateSeoAuditJob::dispatch(
            $this->record->subject_type,
            $this->record->subject_id,
            auth()->id(),
            $this->record->instruction,
        );
        Notification::make()
            ->title(__('Nieuwe audit gestart'))
            ->body(__('De bestaande audit wordt gearchiveerd. Ververs over een moment voor de nieuwe resultaten.'))
            ->send();
    }

    protected function syncEditedValuesToDb(): void
    {
        foreach ($this->editedMeta as $id => $value) {
            $sug = $this->record->metaSuggestions()->find($id);
            if ($sug && $sug->suggested_value !== $value) {
                $sug->update(['suggested_value' => $value, 'status' => 'edited']);
            }
        }
        foreach ($this->editedBlocks as $id => $value) {
            $sug = $this->record->blockSuggestions()->find($id);
            if ($sug && $sug->suggested_value !== $value) {
                $sug->update(['suggested_value' => $value, 'status' => 'edited']);
            }
        }
        foreach ($this->editedFaqs as $id => $pair) {
            $sug = $this->record->faqSuggestions()->find($id);
            if (! $sug) {
                continue;
            }
            $dirty = false;
            if ($sug->question !== ($pair['question'] ?? '')) {
                $dirty = true;
            }
            if ($sug->answer !== ($pair['answer'] ?? '')) {
                $dirty = true;
            }
            if ($dirty) {
                $sug->update([
                    'question' => $pair['question'] ?? $sug->question,
                    'answer' => $pair['answer'] ?? $sug->answer,
                    'status' => 'edited',
                ]);
            }
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getAppliedLogs(): array
    {
        return ContentApplyLog::where('audit_id', $this->record->id)
            ->whereNull('reverted_at')
            ->orderByDesc('applied_at')
            ->get()
            ->toArray();
    }
}
