<?php

/*
 * Hoort bij de root-suite: zet dit bestand bij het samenvoegen in
 * tests/Feature/Marketing/ (of een andere map onder tests/Feature) van
 * dashed-cms. Het leunt op tests/Feature/Seo/Fixes/FixHelpers.php voor de
 * neppe AI-provider.
 */

use Livewire\Livewire;
use Dashed\DashedPages\Models\Page;
use Dashed\DashedCore\Models\Customsetting;
use Dashed\DashedMarketing\Models\SeoAudit;
use Dashed\DashedMarketing\Jobs\GenerateSeoAuditJob;
use Dashed\DashedMarketing\Models\SeoAuditMetaSuggestion;
use Dashed\DashedMarketing\Filament\Resources\SeoAuditResource\Pages\ReviewSeoAudit;

require_once __DIR__ . '/../Seo/Helpers.php';
require_once __DIR__ . '/../Seo/Fixes/FixHelpers.php';

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

if (! class_exists('MarketingQueueAiProvider')) {
    class MarketingQueueAiProvider extends SeoFakeAiProvider
    {
        public array $answers = [];

        public array $prompts = [];

        public function json(string $prompt, array $options = []): ?array
        {
            $this->calls++;
            $this->prompts[] = $prompt;

            return array_shift($this->answers);
        }
    }

    class MetaStapJob extends GenerateSeoAuditJob
    {
        public function runMeta(SeoAudit $audit, array $context): void
        {
            $this->suggestMeta($audit, $context);
        }
    }
}

function marketingAi(array $answers): MarketingQueueAiProvider
{
    $provider = new MarketingQueueAiProvider();
    $provider->answers = $answers;

    $manager = new \Dashed\DashedAi\AiManager();
    $manager->register($provider);
    app()->instance(\Dashed\DashedAi\AiManager::class, $manager);
    \Dashed\DashedAi\Facades\Ai::clearResolvedInstance(\Dashed\DashedAi\AiManager::class);

    return $provider;
}

function marketingAudit(): SeoAudit
{
    $page = new Page();
    $page->setTranslation('name', 'nl', 'Onze diensten');
    $page->setTranslation('slug', 'nl', 'onze-diensten');
    $page->save();

    $audit = SeoAudit::create([
        'subject_type' => Page::class,
        'subject_id' => $page->id,
        'status' => 'analyzing',
        'locale' => 'nl',
    ]);

    $audit->keywords()->create(['keyword' => 'installatie onderhoud', 'type' => 'primary', 'priority' => 'high']);

    return $audit;
}

function marketingContext(): array
{
    return [
        'current_meta' => ['title' => '', 'description' => ''],
        'user_instruction' => null,
        'brand' => '',
        'subject' => ['name' => 'Onze diensten', 'type' => 'page'],
        'locale' => 'nl',
    ];
}

function metaAntwoord(string $titel): array
{
    return ['summary' => 'Kort', 'suggestions' => [
        ['field' => 'meta_title', 'suggested_value' => $titel, 'reason' => 'Beter', 'priority' => 'high'],
    ]];
}

it('geeft het primaire keyword en de merkregels mee aan het meta-prompt', function () {
    Customsetting::set('seo_brand_name', 'Lovora');
    $ai = marketingAi([metaAntwoord('Installatie onderhoud door vakmensen van Lovora')]);

    (new MetaStapJob(Page::class, 1))->runMeta(marketingAudit(), marketingContext());

    expect($ai->prompts[0])->toContain('"installatie onderhoud"')->toContain('"Lovora"');
    expect($ai->calls)->toBe(1);
    expect(SeoAuditMetaSuggestion::sole()->quality_notes)->toBeNull();
});

it('geeft een meta title met een em dash en zonder keyword een herkansing', function () {
    $ai = marketingAi([
        metaAntwoord("Vakmensen \u{2014} altijd snel bij jou in de buurt"),
        metaAntwoord('Installatie onderhoud door vakmensen bij jou'),
    ]);

    (new MetaStapJob(Page::class, 1))->runMeta(marketingAudit(), marketingContext());

    $voorstel = SeoAuditMetaSuggestion::sole();

    expect($ai->calls)->toBe(2);
    expect($ai->prompts[1])->toContain('voldeed niet');
    expect($voorstel->suggested_value)->toBe('Installatie onderhoud door vakmensen bij jou');
    expect($voorstel->quality_notes)->toBeNull();
});

it('bewaart de meldingen als de herkansing niet beter is', function () {
    marketingAi([metaAntwoord('Te kort'), metaAntwoord('Ook kort')]);

    (new MetaStapJob(Page::class, 1))->runMeta(marketingAudit(), marketingContext());

    $voorstel = SeoAuditMetaSuggestion::sole();

    expect($voorstel->suggested_value)->toBe('Te kort');
    expect($voorstel->quality_notes)->not->toBeEmpty();
});

it('wijst meta-voorstellen los en in bulk af met wie, wanneer en waarom', function () {
    $user = seoActingAsSuperAdmin();
    $audit = marketingAudit();
    $a = $audit->metaSuggestions()->create(['field' => 'meta_title', 'suggested_value' => 'A', 'status' => 'pending']);
    $b = $audit->metaSuggestions()->create(['field' => 'meta_description', 'suggested_value' => 'B', 'status' => 'edited']);
    $klaar = $audit->metaSuggestions()->create(['field' => 'slug', 'suggested_value' => 'c', 'status' => 'applied']);

    Livewire::test(ReviewSeoAudit::class, ['record' => $audit])
        ->set('metaRejectReason', 'Te wervend')
        ->set('selected.meta', [$a->id, $b->id, $klaar->id])
        ->call('rejectSelectedMeta');

    expect($a->fresh()->status)->toBe('rejected')
        ->and($a->fresh()->rejected_by)->toBe($user->id)
        ->and($a->fresh()->rejection_reason)->toBe('Te wervend')
        ->and($a->fresh()->rejected_at)->not->toBeNull()
        ->and($b->fresh()->status)->toBe('rejected')
        ->and($klaar->fresh()->status)->toBe('applied');
});

it('wijst geen voorstel van een andere audit af', function () {
    seoActingAsSuperAdmin();
    $audit = marketingAudit();
    $ander = marketingAudit()->metaSuggestions()->create(['field' => 'meta_title', 'suggested_value' => 'X', 'status' => 'pending']);

    Livewire::test(ReviewSeoAudit::class, ['record' => $audit])
        ->call('rejectMetaOne', $ander->id);

    expect($ander->fresh()->status)->toBe('pending');
});
