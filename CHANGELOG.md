# Changelog

All notable changes to `dashed-marketing`.

## v4.35.1 - 2026-12-01

- Ontbrekende Engelse vertalingen aangevuld.

## v4.35.0 - 2026-12-01

- SEO-audit meta-voorstellen: het zoekwoord en de merkregels gaan mee in de prompt, de tekst loopt door `SeoTextQuality` uit dashed-seo (achter `class_exists`) met een herkansing, en afwijzen kan met reden en in bulk. Een toegepast voorstel kan niet meer afgewezen worden; dat draai je terug.

## v4.34.0 - 2026-11-19

### Added
- Automatische social-concepten bij een nieuw product, productgroep of artikel (standaard uit, nooit automatisch gepubliceerd).
- Socialposts als bron in de contentkalender.

## v4.33.0 - 2026-11-16

### Added
- Het taakcentrum (het tabje Bezig) toont nu alle AI-bulkacties: social posts en ideeën, afbeeldingen, concepten, clusters, meta, FAQ's, de SEO-audit en de social-context. Een reeks jobs is één taak.
- Een job die niet via de wachtrij loopt sluit zijn taak ook af.

## v4.31.3 - 2026-11-06

### Changed
- Geplande taken starten op een vast eigen tijdstip per site (`ScheduleSpread`), met de oude tijd op een oudere core.

## v4.31.2 - 2026-11-06

### Changed
- `social:publish-due` start alleen nog een eigen artisan-proces als er een post aan de beurt is.

## v4.31.1 - 2026-11-06

### Fixed
- **`PublishSocialPostJob` wacht langer en blijft niet hangen.** De job krijgt 180 seconden en precies één poging (bij een time-out kan de post bij de adapter toch geplaatst zijn), en een afgekapte job zet de post op `publish_failed` in plaats van voor altijd op `publishing`.

## v4.31.0 - 2026-10-19

### Changed
- **Fal.ai-aanroepen in het AI-logboek.** `GenerateSocialImageJob` gaat via `FalRequest::post()` uit dashed-ai (doel `social-post-image`), zodat de kosten van sociale afbeeldingen in het logboek staan.


## v4.29.5 - 2026-09-23

### Fixed
- **Een post die al bij de adapter ligt wordt niet nog eens gepubliceerd.** `PublishSocialPostJob` publiceerde ook als de post al een `external_id` had; elke herhaling maakte bij de adapter een nieuwe post en dus een duplicaat op het kanaal (bij Lovora 15 keer dezelfde story op 22 september). De job slaat dat nu over en logt het. De beheerdersactie "Opnieuw proberen" geeft `force: true` mee en werkt onveranderd.

## v4.29.4 - 2026-09-23

### Fixed
- **Dubbele publicaties bij een volle wachtrij.** `social:publish-due` draait elke minuut en selecteerde alles met status `scheduled`, terwijl `PublishSocialPostJob` de status pas op `publishing` zet zodra de job start. Stond de wachtrij vol, dan werd dezelfde post elke minuut opnieuw ingestuurd (bij Lovora 15 keer dezelfde story op Facebook en Instagram). Het commando claimt een post nu met een voorwaardelijke update voordat hij de job dispatcht.

## v4.29.2 - 2026-09-16

### Changed
- `maatwebsite/excel` mag `^3.1 || ^4.0`, voor PHP 8.5. Zie dashed-ecommerce-core v4.127.0.

## v4.21.0 - 2026-05-11

### Added
- **SEO-audit Keywords-tab: handmatig keywords toevoegen en verwijderen.** Elke keyword-pill heeft een ×-knop met bevestiging; onderaan de tab staat een formulier met velden Keyword + Type (primary/secondary/longtail/lsi/gap) + Intent + Prioriteit. Livewire-methoden `addKeyword()` en `removeKeyword(int $id)` op `ReviewSeoAudit` doen de DB-mutaties (case-insensitive duplicate-guard, `notes='Handmatig toegevoegd'`).
- **Self-link guard op interne link-suggesties.** `GenerateSeoAuditJob::suggestInternalLinks()` filtert AI-suggesties weg waarvan het pad gelijk is aan het subject zelf, en `ReviewSeoAudit::addInternalLink()` weigert handmatig toegevoegde self-links met een waarschuwing. Nieuwe helper `GenerateSeoAuditJob::normalizeLinkPath()` strip scheme/host en lowercased het pad zodat `https://site.nl/foo/` en `/foo` gelijk gerekend worden.

### Changed
- **Auto-keyword-prompt strakker en pagina-gebonden.** `SeoAuditPromptBuilder::keywords()` krijgt nu het volledige `current_blocks` + `current_meta` mee en eist dat iedere AI-suggestie aantoonbaar over DEZE pagina gaat (niet over het bedrijf in het algemeen). Aantal teruggebracht: max 5 totaal (LSI 1-3, gap 0-2) i.p.v. 5-8. Vraagt expliciet om een 1-zins-`notes` waarom de keyword bij de pagina past, en zet `priority=high` alleen toe als de match onbetwijfeld is.

## v4.20.0 - 2026-05-11

### Removed
- **`ai_brand_story` / `ai_writing_style` fallback uit `SocialContextBuilder` en `ProductPromptGenerator` gehaald.** Deze velden bestaan niet meer in de AI-instellingen (zie dashed-ai v4.2.0); de tone-of-voice Brief is voortaan de enige merk-context en wordt automatisch door `AiManager` aan elke AI-call geprepend.
- `SocialContextBuilder::addBrandInfo()` laat de "Merkverhaal" en "Schrijfstijl" regels achterwege; alleen `Merk` (site_name), `Doelgroep` en `USPs` blijven over.
- `ProductPromptGenerator::generate()` accepteert geen `brand_story` / `writing_style` options meer; `buildSystem()` signature simplified tot `(string $brandName)`. Cache-sleutel doet dezelfde inputs niet meer mee dus oude entries blijven gewoon valide.
- `dashed:generate-product-prompt` CLI: `--brand-story` en `--writing-style` flags zijn weg.

## v4.19.0 - 2026-05-08

### Changed
- `SocialPostResource` edit-form: het algemene `post_url`-veld is verwijderd. In plaats daarvan rendert de "Per kanaal" sectie nu één bewerkbare URL-`TextInput` per geselecteerd kanaal, gebonden aan `published_urls.{slug}`. De helper-tekst onder elk veld toont per kanaal de status ("Gepost op …", "Mislukt", of "Gepost").
- De read-only "In behandeling" badge in het oude placeholder-blok is opgeheven; de status zit nu als helper-text onder elk URL-veld en de centrale boodschap is consistent "Gepost".
- "Performance" (KeyValue voor `performance_data`) is verplaatst naar een eigen ingeklapte sectie.

## v4.18.0 - 2026-05-08

### Added
- "Dupliceren"-record-action op `SocialPostResource`. Maakt een kopie van een social post als concept, met behoud van caption, kanalen, pijler, onderwerp, afbeeldingen en hashtags. Velden gekoppeld aan publicatie (`status`, `scheduled_at`, `posted_at`, `posted_at_per_channel`, `post_url`, `external_id`, `external_data`, `failed_platforms`, `published_urls`, `retry_count`, `analytics_synced_at`, `performance_data`) worden gereset zodat de duplicaat als verse concept verder bewerkt en gepland kan worden.

## v4.17.0 - 2026-05-07

### Added

- `MarketingSummaryContributor` onder `Services/Summary/`. Implementeert
  `SummaryContributorInterface` uit dashed-core v4.5.0 en voegt een sectie
  "Marketing" toe aan de admin samenvatting-mails. Stats-blok toont het
  aantal gepubliceerde social-posts en het aantal gegenereerde
  content-drafts in de periode. Tabel toont posts per kanaal, gesorteerd
  op aantal aflopend, met channel-namen uit `dashed__social_channels` of
  fallback naar de platforms-config. Default-frequentie is `monthly`,
  daily is bewust niet beschikbaar omdat marketing geen dagelijks rapport
  is. Retourneert null als er in de periode geen posts en geen drafts
  zijn, zodat lege secties niet in de mail terechtkomen.
- Registratie van de contributor in `DashedMarketingServiceProvider` via
  `cms()->builder('summaryContributors', ...)`.

## v4.16.0 - 2026-04-27

### Added

- `ProductPromptGenerator` service onder `Services/`. Vision-gebaseerde generator
  die een productfoto + thema omzet naar een Engelstalige image-prompt voor
  fal nano-banana / flux-kontext. Brand-voice (naam, story, writing style) en
  productinfo (naam, materiaal, finish, dimensies, USP) worden dynamisch
  meegegeven, dus geen hardcoded merken. Lock-zin "the product itself must
  remain identical to the reference image..." wordt programmatisch geforceerd
  in de output. Theme-tabel met 11 vooraf gevulde Nederlandse feestdagen
  en seizoenen.
- `GenerateProductPromptCommand` artisan-command:
  `php artisan dashed:generate-product-prompt {imagePath} {theme}` met
  `--model`, `--brand-name`, `--brand-story`, `--writing-style`,
  `--product-name`, `--product-context`, `--instructions`, `--no-cache`.
- `RegenerateImagePromptAction` modal heeft nu velden voor Thema en Productinfo
  (auto-aangevuld vanuit gekoppeld subject) en gebruikt vision via
  `ProductPromptGenerator` zodra de post een lokale productfoto heeft. Valt
  terug op de oude text-only flow als er geen image is.
- Per-kanaal `posted_at` tracking via nieuwe JSON kolom `posted_at_per_channel`
  op `dashed__social_posts`. Migratie:
  `2026_04_27_080000_add_posted_at_per_channel_to_social_posts.php`. De
  Resultaat-sectie op de SocialPost edit-page toont per geselecteerd kanaal
  de post-URL en posted-at tijd in een gestructureerde lijst.
- Marketing-package registreert nu zijn eigen navigatiegroep via
  `cms()->registerNavigationGroup('Marketing', 60)` bij boot, samen met de
  nieuwe dashed-core registry.
- `docs/product-prompts.md` met service-uitleg, voorbeelden, theme-lijst,
  downstream nano-banana flow en tuning tips.

### Changed

- `Toggle::make('captions_per_channel')` heeft expliciete `->default(false)`.
- `GenerateSocialPostJob` zet `captions_per_channel => false` na AI-generatie
  in plaats van auto-aan op basis van caption-aantal.
- "Publiceer nu" actie op de SocialPost edit-page zet `scheduled_at = now()`
  voor dispatch zodat de planning-tijd het publicatie-moment reflecteert.
- Caption- en image-prompt-generatie eist NOOIT verwijzingen naar
  "link in bio", "linkje in bio", "swipe up", "tap de link" of vergelijkbare
  bio of link frases.
- Image-prompts worden nu in het Engels gegenereerd met een veel sterkere
  "Product hero" framing: 60-70 procent van de descriptive weight moet over
  het product zelf gaan (silhouet, finish, hoe licht erop valt), props zijn
  uitsluitend supporting. Twee productspecifieke few-shot voorbeelden
  toegevoegd.
- `RegenerateCaptionAction` en `RegenerateImagePromptAction` werken nu ook op
  de CreateSocialPost page. Form-state wordt via `data_set` plus
  `refreshFormData` plus `fillForm` gesyncd zodat de nieuwe waarde
  betrouwbaar zichtbaar EN persistent is. Op een bestaand record wordt
  direct naar de DB geschreven.
- `GenerateImageAction::aiFillSamePrompt` en `aiFillPrompts` schrijven de
  gegenereerde prompt(s) ook naar `$record->image_prompt` zodat ze niet meer
  verloren gaan bij modal-close.
- AI-modals voor "Vul prompt met AI" accepteren nu vrije instructies, knop
  staat boven het promptveld (single-prompt modus).
- Reference-image edit (nano-banana) wrapper-prompt is verstrengd: expliciete
  "MUST stay 100% pixel-identical, do NOT redraw/restyle/recolor/reshape/
  retouch/upscale/sharpen/smooth/denoise/alter" instructie.

### Migration

- Run `php artisan migrate` om `posted_at_per_channel` toe te voegen aan
  `dashed__social_posts`.

## v4.15.7 - 2026-04-24

### Added

- `RequestSeoAuditAction` heeft nu een verplichte Taal-keuze. Default is de
  actieve schema-locale op de Filament-pagina (of `app()->getLocale()` als
  terugval). De audit analyseert de pagina in de gekozen taal en genereert
  alle suggesties (meta, content, FAQ, structured data) in die taal.
- `GenerateSeoAuditJob` accepteert nu een optionele `$locale` parameter
  (vijfde constructor-argument). Geef null mee voor het oude gedrag
  (`$subject->locale ?? app()->getLocale()`).
- `SeoAuditResource` listing heeft nu bulk-acties:
  - **Archiveren** - status naar `archived` zonder data-verlies.
  - **Opnieuw genereren** - dispatcht een nieuwe audit per record met
    dezelfde taal en instructie; bestaand audit wordt gearchiveerd.
  - **Alles toepassen** - roept `applyAll()` aan voor elke ready /
    partially_applied / fully_applied audit. Let op: destructief - blokken
    worden gewist voor insert.
  - **Verwijderen** - harde delete (Filament's DeleteBulkAction).

## v4.15.6 - 2026-04-24

### Fixed

- Outline-generatie in `GenerateSeoAuditJob` filtert nu FAQ-achtige headings
  ("Veelgestelde vragen", "FAQ", "Frequently Asked Questions" etc.) uit de
  AI-response voordat ze worden opgeslagen, en de outline-prompt instrueert
  de AI expliciet om geen FAQ-heading voor te stellen. Eerder kwam "Veelgestelde
  vragen" als heading in de outline te staan, waarna `GenerateOutlineContentJob`
  die overigens al overslaat - maar de user zag hem nog wel in de outline-
  editor. Nu komt hij er niet eens meer in.
- FAQ-heading-detectie gedeeld tussen `GenerateSeoAuditJob` en
  `GenerateOutlineContentJob` via nieuwe `FaqHeadingDetector`-support class.

## v4.15.5 - 2026-04-24

### Fixed

- Kritieke fix: blokken worden nu opgeslagen met `data.content` als TipTap-JSON
  (`{type: 'doc', content: [...]}`) in plaats van als raw HTML-string. Dat is
  het formaat dat Filament's Builder + RichEditor verwacht. Eerder crashte
  Filament met "Argument #1 (\$itemData) must be of type array, null given"
  bij het openen van de page-editor na een apply.
- FAQ-apply gebruikt ook TipTap-JSON voor `description` + `content` binnen
  `questions`, consistent met hoe Filament FAQ-items opslaat.
- `loadBlocks()` filtert niet-numerieke keys (`savefirst`, `top-content`) en
  null-entries uit bij het inlezen, zodat corrupte state de apply niet
  blokkeert.
- `writeBlocks()` preservert niet-numerieke keys in `CustomBlock.blocks` (bv.
  `top-content` bij ProductCategory) en verwijdert alleen legacy null-junk.
  Subject.content krijgt een pure numerieke array (dat is wat Filament Builder
  verwacht).
- Applier wipete bestaande legacy blokken op `Page.content` en
  vergelijkbare subjects.
- FAQ-blokken worden na elke apply automatisch naar het einde van de blokken-
  lijst verplaatst. Nieuw toegepaste content-blokken komen daarmee altijd vóór
  een bestaand FAQ-blok op de pagina.
- `GenerateOutlineContentJob` slaat FAQ-achtige headings ("Veelgestelde vragen",
  "FAQ", "Frequently Asked Questions", etc.) over bij het genereren van
  content-blokken. Die secties worden al afgedekt door het aparte FAQ-blok -
  voorheen werden ze zowel als content-blok (met de FAQ-lijst in HTML) als
  apart FAQ-blok toegevoegd aan de pagina.

### BREAKING

- Apply-gedrag is nu **wipe-first** voor block/FAQ suggesties: zodra er ook maar
  één `is_new_block=true` block-suggestie of FAQ-suggestie in de apply-batch zit,
  worden alle bestaande blokken op het subject eerst gewist. Daarna worden
  alleen de geselecteerde suggesties geplaatst. Pure meta-only applies (zonder
  blokken/FAQ) laten de blokken ongemoeid. Een `ContentApplyLog` met
  `field_key='blocks.wipe'` en de oude blokken-array wordt aangemaakt zodat
  `rollbackAudit` de pre-apply state kan herstellen. De applier laadde blokken uit `CustomBlock.blocks`
  (vaak leeg voor legacy pagina's) en schreef die lege set vervolgens terug
  naar `$subject->content`, waardoor alle bestaande blokken verdwenen. Applier
  gebruikt nu een nieuwe `loadBlocks()` helper die eerst `$subject->content`
  als source of truth pakt (matcht wat de frontend en de legacy Filament
  Builder tonen) en alleen bij echt lege content terugvalt op `CustomBlock`.
  `writeBlocks()` mirrort dezelfde array naar beide opslagplekken.
- Outline-blok-data bevat nu `full-width: false` zodat de structuur exact
  matcht met hoe Filament's Builder handmatig aangemaakte content-blokken
  opslaat. Dit voorkomt "Argument #1 (\$itemData) must be of type array, null
  given"-errors wanneer Filament de Builder-items ophaalt.
- `detectExistingFaqBlock()` leest ook uit `$subject->content` eerst zodat
  FAQ-target-detectie consistent is met wat er daadwerkelijk op de pagina
  staat.

## v4.15.4 - 2026-04-24

### Fixed

- SeoAuditApplier mirrort toegepaste blokken nu óók naar de legacy `content`
  translatable-kolom op het subject. De frontend leest blokken uit
  `$subject->content` (via `<x-blocks :content="$subject->content">`) maar de
  applier schreef alleen naar `CustomBlock.blocks`. Daardoor verschenen
  outline- en FAQ-blokken wel in de Filament "Maatwerk blokken"-tab maar niet
  op de live pagina. Sync gebeurt automatisch voor subjects die `content` in
  hun `$translatable` hebben staan (Page, Article, Product, ProductGroup,
  ProductCategory).
- SEO Audit review: per-item "Toepassen"/"Afwijzen" knoppen op meta- en
  blok-suggesties zijn nu ook zichtbaar wanneer status `applied` is, zodat
  re-apply mogelijk is via de per-item knoppen (niet alleen via "Alles
  selecteren" + "Geselecteerde toepassen").
- SEO Audit review: FAQ-apply-target (`new` vs `existing`) wordt nu
  live opnieuw gedetecteerd in `pollAudit()` en na `applySelected()`. Eerder
  bleef de waarde staan vanaf `mount()` wat ertoe leidde dat na een eerste
  FAQ-apply of na handmatige verwijdering van het FAQ-blok de UI de verkeerde
  optie koos.

### Changed

- `SeoAudit::metaSuggestions()` sorteert nu `meta_title` eerst, daarna
  `meta_description`, overige velden op `id`-volgorde. De review-UI toont de
  meta-suggesties nu in de verwachte volgorde.

## v4.15.3 - 2026-04-24

### Fixed

- SEO Audit review: "Alles selecteren" selecteert nu ook al-toegepaste suggesties
  zodat re-apply na een eerste toepassing mogelijk is.
- `SeoAuditApplier` staat re-apply toe: `applied` suggesties kunnen opnieuw
  toegepast worden. Alleen `rejected` en `failed` worden nog geskipt. Audits met
  status `fully_applied` zijn ook re-applyable.

### Added

- `applied_block_index` kolom op `dashed__seo_audit_block_suggestions` -
  re-apply van `is_new_block=true` suggesties overschrijft nu het eerder
  aangemaakte blok op dezelfde positie in plaats van een duplicaat toe te
  voegen. Valt terug op append als het blok tussentijds is verwijderd of als
  het type op die index niet meer matcht.

## v4.15.2 - 2026-04-24

### Fixed

- Content-generatie op basis van outline draait nu op de achtergrond via
  `GenerateOutlineContentJob`. Eerder liep de AI-loop synchroon in de Livewire
  request, waardoor pagina's met veel outline-headings konden timeouten. De knop
  keert nu direct terug, de Livewire poller ververst de UI zodra de job klaar is,
  en dubbel-klikken wordt geblokkeerd via een nieuwe `content_generating_at`
  kolom op `dashed__seo_audit_outlines`.

## v4.15.1 - 2026-04-23

### Added

- SEO Audit review: "Alles selecteren" en "Alles deselecteren" knoppen in de header
  om in een klik alle pending/edited suggesties over meta, blokken, FAQ's en
  structured data te (de)selecteren.
- Alle pending/edited suggesties zijn standaard aangevinkt bij openen van de
  review-pagina, na een status-update via polling, en na het toepassen.

### Changed

- Outline content generatie maakt nu een blokvoorstel voor elke heading, ook als
  de AI geen body teruggeeft (valt dan terug op de heading-HTML alleen).
- Outline blokvoorstellen tonen in de review-UI alleen de content-HTML, niet meer
  de volledige block-JSON. De container/margin-instellingen worden bij toepassen
  opgebouwd door de applier.
- Outline blokken krijgen top_margin alleen op het eerste blok; volgende outline
  blokken krijgen top_margin false (bottom_margin blijft true).

### Fixed

- `content_draft_link_candidates` migratie: expliciete index-naam om MySQL
  64-karakter limiet te omzeilen (voorkomt migratie-fouten op live DB's).

## v4.12.0 - 2026-04-22

### BREAKING

- `SeoImprovement` replaced by `SeoAudit` with a new schema and Filament resource.
  Consumers must run `php artisan dashed-marketing:migrate-seo-improvements` after
  upgrade to convert legacy records. The old `dashed__seo_improvements` table is kept
  for one release for rollback safety, then dropped in the next minor release.
- `GenerateContentDraftJob` no longer creates `SeoImprovement` records when a keyword
  matches an existing entity. Instead it always creates a `ContentDraft`. Use the new
  "Genereer SEO audit" action on the entity's edit page for suggestion-based updates.

### Added

- `SeoAudit` model with seven analysis domains: page-analysis, keywords, meta, blocks,
  FAQ, structured data, internal links.
- `GenerateSeoAuditJob` runs seven sequential AI steps with progress reporting.
- `SeoAuditApplier` service: per-item apply, full-audit rollback, per-log revert.
- `RequestSeoAuditAction` header action, auto-injected via `HasEditableCMSActions`
  on every CMS editpage.
- Filament `SeoAuditResource` with a list page and a custom Review page that has
  seven tabs (overview, keywords, meta, blocks, FAQ, structured data, internal links).
- Config keys `seo_block_whitelist` and `seo_faq_block_types`.
- Artisan command `dashed-marketing:migrate-seo-improvements` (idempotent).
- `ContentDraftLinkCandidate` subject morph for model-linked candidates (from prior
  release bundled in the same cycle).

### Changed

- `ContentApplyLog` gains an `audit_id` foreign key pointing to `seo_audits`.
  The existing `seo_improvement_id` column stays nullable for legacy rows.

### Removed

- `SeoImprovement` model and Eloquent class
- `SeoImprovementResource` plus all its Pages (list/create/review)
- `RequestSeoImprovementAction`
- `AnalyzeSubjectSeoJob`
- `ApplyContentImprovementJob`
- `ContentApplyLog::seoImprovement()` relation

### Migration path

1. Upgrade dashed-core to v4.0.137 in the same release cycle.
2. Deploy the new dashed-marketing v4.12.0.
3. Run `php artisan dashed-marketing:migrate-seo-improvements` once to convert
   legacy records. Safe to rerun.
4. After the next minor release, the `dashed__seo_improvements` table is dropped.
