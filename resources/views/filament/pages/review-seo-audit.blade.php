<x-filament-panels::page>
    @php
        $record = $this->record;
        $subject = $record->subject;
        $subjectName = null;
        if ($subject) {
            $subjectName = $subject->name ?? $subject->title ?? null;
            if (is_array($subjectName)) {
                $subjectName = $subjectName[app()->getLocale()] ?? reset($subjectName) ?? null;
            }
        }
        $subjectName = $subjectName ?: 'Record #'.$record->subject_id;
        $breakdown = $record->score_breakdown ?? [];
    @endphp

    <div x-data="{ tab: 'overview' }" class="space-y-6">
        {{-- Header --}}
        <div class="fi-section rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
            @if($record->status === 'analyzing')
                <div wire:poll.5s="pollAudit" class="rounded-t-xl bg-info-50 p-4 text-info-700 dark:bg-info-900/20 dark:text-info-300">
                    <strong>Bezig met analyseren...</strong> {{ $record->progress_message ?? 'Moment...' }}
                </div>
            @endif

            <div class="flex flex-col gap-4 p-6 md:flex-row md:items-start md:justify-between">
                <div class="space-y-2">
                    <p class="text-xs font-medium uppercase tracking-wide text-gray-500 dark:text-gray-400">
                        {{ class_basename($record->subject_type) }} @if($record->subject_id) · ID {{ $record->subject_id }}@endif
                    </p>
                    <h2 class="text-xl font-semibold text-gray-950 dark:text-white">{{ $subjectName }}</h2>
                    @if($record->analysis_summary)
                        <p class="max-w-2xl text-sm text-gray-600 dark:text-gray-300">{{ $record->analysis_summary }}</p>
                    @endif

                    @if($record->overall_score !== null)
                        <div class="flex items-center gap-2 pt-2">
                            <span class="text-2xl font-bold text-gray-950 dark:text-white">{{ $record->overall_score }}</span>
                            <span class="text-sm text-gray-500">overall score</span>
                        </div>
                        @if(!empty($breakdown))
                            <div class="grid grid-cols-2 gap-2 pt-1 md:grid-cols-6">
                                @foreach($breakdown as $k => $v)
                                    <div class="text-xs">
                                        <div class="text-gray-500 dark:text-gray-400">{{ $k }}</div>
                                        <div class="font-medium">{{ $v ?? '-' }}</div>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    @endif
                </div>
                @php
                    $subjectEditUrl = null;
                    $subjectFrontendUrl = null;
                    if ($subject) {
                        try {
                            $panel = \Filament\Facades\Filament::getCurrentOrDefaultPanel();
                            $resourceClass = $panel?->getModelResource($record->subject_type);
                            if ($resourceClass && method_exists($resourceClass, 'getUrl')) {
                                $subjectEditUrl = $resourceClass::getUrl('edit', ['record' => $subject->getKey()]);
                            }
                        } catch (\Throwable) {
                            //
                        }
                        if (method_exists($subject, 'getUrl')) {
                            try {
                                $subjectFrontendUrl = (string) $subject->getUrl();
                            } catch (\Throwable) {
                                $subjectFrontendUrl = null;
                            }
                        }
                    }
                @endphp

                <div class="flex flex-wrap gap-2">
                    @if($subjectEditUrl)
                        <x-filament::button tag="a" href="{{ $subjectEditUrl }}" target="_blank" color="gray" icon="heroicon-o-pencil-square">
                            Bewerk record
                        </x-filament::button>
                    @endif
                    @if($subjectFrontendUrl)
                        <x-filament::button tag="a" href="{{ $subjectFrontendUrl }}" target="_blank" color="gray" icon="heroicon-o-eye">
                            Bekijk op site
                        </x-filament::button>
                    @endif
                    <x-filament::button color="gray" wire:click="selectAll" icon="heroicon-o-check-circle">
                        Alles selecteren
                    </x-filament::button>
                    <x-filament::button color="gray" wire:click="deselectAll" icon="heroicon-o-x-circle">
                        Alles deselecteren
                    </x-filament::button>
                    <x-filament::button wire:click="applySelected" icon="heroicon-o-check-circle">
                        Geselecteerde toepassen
                    </x-filament::button>
                    @if(in_array($record->status, ['partially_applied','fully_applied']))
                        <x-filament::button color="danger" wire:click="rollbackAudit" icon="heroicon-o-arrow-uturn-left">
                            Rol alles terug
                        </x-filament::button>
                    @endif
                    <x-filament::button color="gray" wire:click="regenerate" icon="heroicon-o-arrow-path">
                        Opnieuw genereren
                    </x-filament::button>
                </div>
            </div>
        </div>

        {{-- Tabs --}}
        <div class="flex flex-wrap gap-2 border-b border-gray-200 dark:border-white/10">
            @foreach(['overview'=>'Overzicht','keywords'=>'Keywords','meta'=>'Meta','blocks'=>'Blokken','faqs'=>'FAQ\'s','structured_data'=>'Structured data','internal_links'=>'Interne links'] as $key => $label)
                <button
                    type="button"
                    x-on:click="tab = '{{ $key }}'"
                    :class="tab === '{{ $key }}' ? 'border-primary-600 text-primary-700 dark:text-primary-400' : 'border-transparent text-gray-500 hover:text-gray-700 dark:text-gray-400'"
                    class="border-b-2 px-3 py-2 text-sm font-medium transition"
                >{{ $label }}</button>
            @endforeach
        </div>

        {{-- Overview tab --}}
        <div x-show="tab === 'overview'" class="space-y-4">
            @php $analysis = $record->pageAnalysis; @endphp
            @if($analysis)
                <div class="grid gap-4 md:grid-cols-2">
                    <div class="fi-section rounded-xl bg-white p-5 ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                        <h3 class="text-sm font-semibold text-gray-950 dark:text-white">Headings</h3>
                        <ul class="mt-2 space-y-1 text-sm text-gray-800 dark:text-gray-200">
                            @foreach($analysis->headings_structure ?? [] as $h)
                                <li><span class="text-gray-500">H{{ $h['level'] ?? '?' }}</span> {{ $h['text'] ?? '' }}</li>
                            @endforeach
                            @if(empty($analysis->headings_structure))
                                <li class="text-gray-500">Geen headings gedetecteerd.</li>
                            @endif
                        </ul>
                    </div>
                    <div class="fi-section rounded-xl bg-white p-5 ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                        <h3 class="text-sm font-semibold text-gray-950 dark:text-white">Stats</h3>
                        <dl class="mt-2 grid grid-cols-2 gap-2 text-sm text-gray-800 dark:text-gray-200">
                            <dt class="text-gray-500">Woorden</dt><dd>{{ $analysis->content_length ?? '-' }}</dd>
                            <dt class="text-gray-500">Readability</dt><dd>{{ $analysis->readability_score ?? '-' }}/100</dd>
                            @if($analysis->alt_text_coverage)
                                <dt class="text-gray-500">Images met alt</dt>
                                <dd>{{ $analysis->alt_text_coverage['with_alt'] ?? 0 }} / {{ $analysis->alt_text_coverage['total'] ?? 0 }}</dd>
                            @endif
                        </dl>
                        @if($analysis->notes)
                            <p class="mt-3 text-sm text-gray-600 dark:text-gray-300">{{ $analysis->notes }}</p>
                        @endif
                    </div>
                </div>
            @else
                <p class="text-sm text-gray-500">Geen page-analyse beschikbaar.</p>
            @endif
        </div>

        {{-- Keywords tab --}}
        <div x-show="tab === 'keywords'" class="space-y-4">
            @if(! empty($selectedKeywords))
                <div class="fi-section sticky top-0 z-10 flex items-center justify-between gap-3 rounded-xl bg-amber-50 p-3 ring-1 ring-amber-200 dark:bg-amber-500/10 dark:ring-amber-400/20">
                    <span class="text-sm text-amber-900 dark:text-amber-100">
                        {{ count($selectedKeywords) }} keyword(s) geselecteerd
                    </span>
                    <div class="flex items-center gap-2">
                        <x-filament::button
                            wire:click="$set('selectedKeywords', [])"
                            color="gray"
                            size="sm"
                        >
                            Deselecteren
                        </x-filament::button>
                        <x-filament::button
                            wire:click="removeSelectedKeywords"
                            wire:confirm="{{ count($selectedKeywords) }} geselecteerde keywords verwijderen?"
                            color="danger"
                            icon="heroicon-o-trash"
                            size="sm"
                        >
                            Verwijder selectie
                        </x-filament::button>
                    </div>
                </div>
            @endif

            @php
                $keywordTypeLabels = [
                    'primary' => 'Primary',
                    'secondary' => 'Secondary',
                    'longtail' => 'Long-tail',
                    'lsi' => 'LSI',
                    'gap' => 'Gap',
                ];
            @endphp

            @foreach(['primary','secondary','longtail','lsi','gap'] as $type)
                @php
                    $items = $record->keywords->where('type', $type);
                    $typeIds = $items->pluck('id')->map(fn ($id) => (int) $id)->all();
                    $selectedIds = array_map('intval', $selectedKeywords ?? []);
                    $allSelected = $typeIds !== [] && array_diff($typeIds, $selectedIds) === [];
                @endphp
                <div class="fi-section rounded-xl bg-white p-5 ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                    <div class="mb-3 flex items-center justify-between gap-2">
                        <h3 class="text-sm font-semibold uppercase text-gray-950 dark:text-white">{{ $keywordTypeLabels[$type] }}</h3>
                        @if($items->isNotEmpty())
                            <button
                                type="button"
                                wire:click="toggleSelectKeywordsOfType('{{ $type }}')"
                                class="text-xs font-medium text-amber-700 hover:underline dark:text-amber-300"
                            >
                                {{ $allSelected ? 'Deselecteer alle' : 'Selecteer alle (' . count($typeIds) . ')' }}
                            </button>
                        @endif
                    </div>

                    @if($items->isNotEmpty())
                        <div class="mb-3 flex flex-wrap gap-2">
                            @foreach($items as $k)
                                <label class="inline-flex cursor-pointer items-center gap-2 rounded-full bg-gray-100 px-3 py-1 text-sm text-gray-800 has-[:checked]:bg-amber-100 has-[:checked]:ring-1 has-[:checked]:ring-amber-300 dark:bg-white/10 dark:text-gray-100 dark:has-[:checked]:bg-amber-500/20 dark:has-[:checked]:ring-amber-400/40">
                                    <input
                                        type="checkbox"
                                        value="{{ $k->id }}"
                                        wire:model.live="selectedKeywords"
                                        class="h-3.5 w-3.5 rounded border-gray-300 text-amber-600 focus:ring-amber-500"
                                    />
                                    <span>
                                        {{ $k->keyword }}
                                        @if($k->intent)<span class="ml-1 text-xs text-gray-500">· {{ $k->intent }}</span>@endif
                                        @if($k->volume_indication)<span class="ml-1 text-xs text-gray-500">· vol: {{ $k->volume_indication }}</span>@endif
                                    </span>
                                    <button
                                        type="button"
                                        wire:click.stop="removeKeyword({{ $k->id }})"
                                        wire:confirm="Keyword '{{ $k->keyword }}' verwijderen?"
                                        class="-mr-1 inline-flex h-5 w-5 items-center justify-center rounded-full text-gray-400 hover:bg-red-100 hover:text-red-700 dark:hover:bg-red-500/20 dark:hover:text-red-300"
                                        title="Verwijder keyword"
                                    >
                                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-3 w-3">
                                            <path fill-rule="evenodd" d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z" clip-rule="evenodd" />
                                        </svg>
                                    </button>
                                </label>
                            @endforeach
                        </div>
                    @else
                        <p class="mb-3 text-xs text-gray-500">Nog geen keywords in {{ $keywordTypeLabels[$type] }}.</p>
                    @endif

                    <div class="flex flex-col gap-2 border-t border-gray-100 pt-3 dark:border-white/5 sm:flex-row sm:items-center">
                        <input
                            wire:model="newKeywordByType.{{ $type }}"
                            wire:keydown.enter="addKeywordToType('{{ $type }}')"
                            placeholder="Voeg keyword toe aan {{ $keywordTypeLabels[$type] }} (komma-gescheiden voor meerdere)"
                            class="block w-full rounded-lg border-gray-300 bg-white p-2 text-sm text-gray-950 dark:border-white/10 dark:bg-gray-950 dark:text-white"
                        />
                        <x-filament::button
                            wire:click="addKeywordToType('{{ $type }}')"
                            icon="heroicon-o-plus"
                            color="gray"
                            size="sm"
                        >
                            Toevoegen
                        </x-filament::button>
                    </div>
                </div>
            @endforeach

            <div class="fi-section rounded-xl bg-white p-5 ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                <h3 class="mb-3 text-sm font-semibold text-gray-950 dark:text-white">Keyword handmatig toevoegen (uitgebreid)</h3>
                <div class="grid gap-3 md:grid-cols-4">
                    <div class="md:col-span-2">
                        <label class="text-xs font-medium uppercase text-gray-500">Keyword</label>
                        <input wire:model="newKeyword" placeholder="Bijv. duurzame leren tas (of meerdere, komma-gescheiden)" class="mt-1 block w-full rounded-lg border-gray-300 bg-white p-2 text-sm text-gray-950 dark:border-white/10 dark:bg-gray-950 dark:text-white" />
                    </div>
                    <div>
                        <label class="text-xs font-medium uppercase text-gray-500">Type</label>
                        <select wire:model="newKeywordType" class="mt-1 block w-full rounded-lg border-gray-300 bg-white p-2 text-sm text-gray-950 dark:border-white/10 dark:bg-gray-950 dark:text-white">
                            <option value="primary">Primary</option>
                            <option value="secondary">Secondary</option>
                            <option value="longtail">Long-tail</option>
                            <option value="lsi">LSI</option>
                            <option value="gap">Gap</option>
                        </select>
                    </div>
                    <div>
                        <label class="text-xs font-medium uppercase text-gray-500">Intent</label>
                        <select wire:model="newKeywordIntent" class="mt-1 block w-full rounded-lg border-gray-300 bg-white p-2 text-sm text-gray-950 dark:border-white/10 dark:bg-gray-950 dark:text-white">
                            <option value="informational">Informational</option>
                            <option value="commercial">Commercial</option>
                            <option value="transactional">Transactional</option>
                            <option value="navigational">Navigational</option>
                        </select>
                    </div>
                    <div class="flex items-end gap-2 md:col-span-4">
                        <div class="w-40">
                            <label class="text-xs font-medium uppercase text-gray-500">Prioriteit</label>
                            <select wire:model="newKeywordPriority" class="mt-1 block w-full rounded-lg border-gray-300 bg-white p-2 text-sm text-gray-950 dark:border-white/10 dark:bg-gray-950 dark:text-white">
                                <option value="high">Hoog</option>
                                <option value="medium">Middel</option>
                                <option value="low">Laag</option>
                            </select>
                        </div>
                        <x-filament::button wire:click="addKeyword" icon="heroicon-o-plus">
                            Toevoegen
                        </x-filament::button>
                    </div>
                </div>
            </div>
        </div>

        {{-- Meta tab --}}
        <div x-show="tab === 'meta'" class="space-y-4">
            @if($record->metaSuggestions->whereIn('status', ['pending', 'edited'])->isNotEmpty())
                <div class="flex flex-wrap items-end gap-2">
                    <label class="flex-1 text-sm">
                        <span class="text-xs font-medium uppercase text-gray-500">{{ __('Reden bij afwijzen (optioneel)') }}</span>
                        <input type="text" wire:model="metaRejectReason" maxlength="1000" class="mt-1 block w-full rounded-lg border-gray-300 text-sm dark:border-white/10 dark:bg-gray-950 dark:text-white" />
                    </label>
                    <x-filament::button size="sm" color="danger" wire:click="rejectSelectedMeta" wire:confirm="{{ __('Alle aangevinkte meta-voorstellen afwijzen?') }}" icon="heroicon-o-x-mark">
                        {{ __('Aangevinkte afwijzen') }}
                    </x-filament::button>
                </div>
            @endif
            @foreach($record->metaSuggestions as $sug)
                <div class="fi-section rounded-xl bg-white p-5 ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                    <div class="flex items-start justify-between gap-4">
                        <div>
                            <code class="rounded bg-gray-100 px-2 py-0.5 text-sm font-medium text-gray-800 dark:bg-white/10 dark:text-gray-100">{{ $sug->field }}</code>
                            @if($sug->reason)<p class="mt-1 text-xs text-gray-500">{{ $sug->reason }}</p>@endif
                            @if(! empty($sug->quality_notes))
                                <div class="mt-2 rounded-lg bg-warning-50 p-2 text-xs text-warning-800 dark:bg-warning-500/10 dark:text-warning-300">
                                    <p class="font-semibold">{{ __('Let op, dit voorstel voldoet niet aan alle regels') }}</p>
                                    <ul class="list-disc ps-4">
                                        @foreach((array) $sug->quality_notes as $melding)
                                            <li>{{ $melding }}</li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endif
                            @if($sug->status === 'rejected' && $sug->rejection_reason)
                                <p class="mt-1 text-xs text-gray-500">{{ __('Reden: :reden', ['reden' => $sug->rejection_reason]) }}</p>
                            @endif
                        </div>
                        <div class="flex items-center gap-2">
                            <input type="checkbox" wire:model.live="selected.meta" value="{{ $sug->id }}" />
                            <x-filament::badge :color="match($sug->priority){'high'=>'danger','medium'=>'warning',default=>'gray'}">{{ $sug->priority }}</x-filament::badge>
                            <x-filament::badge :color="match($sug->status){'applied'=>'success','rejected'=>'gray','edited'=>'info','failed'=>'danger',default=>'warning'}">{{ strtoupper($sug->status) }}</x-filament::badge>
                        </div>
                    </div>
                    <div class="mt-4 grid gap-3 md:grid-cols-2">
                        <div>
                            <div class="text-xs font-medium uppercase text-gray-500">Huidig</div>
                            <div class="mt-1 whitespace-pre-wrap break-words rounded-lg border border-gray-200 bg-gray-50 p-3 text-sm text-gray-800 dark:border-white/10 dark:bg-gray-950 dark:text-gray-200">{{ $sug->current_value ?? '-' }}</div>
                        </div>
                        <div>
                            <div class="text-xs font-medium uppercase text-primary-600 dark:text-primary-400">Voorgesteld</div>
                            <textarea
                                wire:model="editedMeta.{{ $sug->id }}"
                                rows="3"
                                class="mt-1 block w-full resize-y rounded-lg border-gray-300 bg-white p-3 text-sm text-gray-950 dark:border-white/10 dark:bg-gray-950 dark:text-white"
                            ></textarea>
                        </div>
                    </div>
                    @if(in_array($sug->status, ['pending', 'edited', 'applied']))
                        <div class="mt-3 flex gap-2">
                            <x-filament::button size="sm" wire:click="applyMetaOne({{ $sug->id }})">Toepassen</x-filament::button>
                            @if($sug->status !== 'applied')
                                <x-filament::button size="sm" color="danger" wire:click="rejectMetaOne({{ $sug->id }})">Afwijzen</x-filament::button>
                            @endif
                        </div>
                    @endif
                </div>
            @endforeach
            @if($record->metaSuggestions->isEmpty())
                <p class="text-sm text-gray-500">Geen meta-voorstellen.</p>
            @endif
        </div>

        {{-- Blocks tab --}}
        <div x-show="tab === 'blocks'" class="space-y-4">
            {{-- Outline editor --}}
            <div class="fi-section rounded-xl bg-white p-5 ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                <div class="mb-3 flex items-center justify-between">
                    <h3 class="text-sm font-semibold text-gray-950 dark:text-white">Outline</h3>
                    <div class="flex items-center gap-2">
                        <x-filament::button size="sm" color="gray" wire:click="saveOutline" icon="heroicon-o-check">
                            Outline opslaan
                        </x-filament::button>
                        <x-filament::button
                            size="sm"
                            color="primary"
                            icon="heroicon-o-sparkles"
                            wire:click="generateOutlineContent"
                            wire:loading.attr="disabled"
                            wire:target="generateOutlineContent"
                            :disabled="$outlineGenerating"
                        >
                            <span wire:loading.remove wire:target="generateOutlineContent">
                                @if($outlineGenerating)
                                    Bezig op achtergrond...
                                @else
                                    Genereer content op basis van outline
                                @endif
                            </span>
                            <span wire:loading wire:target="generateOutlineContent">Bezig...</span>
                        </x-filament::button>
                    </div>
                </div>
                <div class="space-y-3">
                    <div>
                        <label class="text-xs font-medium uppercase text-gray-500">H1</label>
                        <input wire:model="outlineH1" placeholder="De hoofd-H1 van de pagina" class="mt-1 block w-full rounded-lg border-gray-300 bg-white p-2 text-sm text-gray-950 dark:border-white/10 dark:bg-gray-950 dark:text-white" />
                    </div>
                    <div>
                        <label class="text-xs font-medium uppercase text-gray-500">Samenvatting</label>
                        <textarea wire:model="outlineSummary" rows="2" placeholder="Korte context voor de content-generatie, geen user-facing tekst" class="mt-1 block w-full resize-y rounded-lg border-gray-300 bg-white p-2 text-sm text-gray-950 dark:border-white/10 dark:bg-gray-950 dark:text-white"></textarea>
                    </div>
                    <div>
                        <div class="mb-2 flex items-center justify-between">
                            <label class="text-xs font-medium uppercase text-gray-500">Headings (H2/H3)</label>
                            <x-filament::button size="xs" color="gray" wire:click="addOutlineHeading" icon="heroicon-o-plus">
                                Voeg heading toe
                            </x-filament::button>
                        </div>
                        @forelse($outlineHeadings as $i => $h)
                            <div class="mb-2 flex items-center gap-2">
                                <select wire:model="outlineHeadings.{{ $i }}.level" class="rounded-lg border-gray-300 bg-white p-2 text-sm text-gray-950 dark:border-white/10 dark:bg-gray-950 dark:text-white">
                                    <option value="2">H2</option>
                                    <option value="3">H3</option>
                                </select>
                                <input wire:model="outlineHeadings.{{ $i }}.text" placeholder="Heading tekst" class="flex-1 rounded-lg border-gray-300 bg-white p-2 text-sm text-gray-950 dark:border-white/10 dark:bg-gray-950 dark:text-white" />
                                <x-filament::button size="xs" color="danger" wire:click="removeOutlineHeading({{ $i }})" icon="heroicon-o-trash">
                                    Verwijder
                                </x-filament::button>
                            </div>
                        @empty
                            <p class="text-sm text-gray-500">Nog geen headings. Klik op "Voeg heading toe" of wacht tot de audit-analyse klaar is.</p>
                        @endforelse
                    </div>
                </div>
            </div>

            {{-- Generated content block suggestions --}}
            @php $groups = $record->blockSuggestions->groupBy('block_index'); @endphp
            @foreach($groups as $idx => $suggs)
                <div class="fi-section rounded-xl bg-white p-5 ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                    <div class="mb-3 flex items-center justify-between">
                        <code class="rounded bg-gray-100 px-2 py-0.5 text-sm font-medium text-gray-800 dark:bg-white/10 dark:text-gray-100">
                            Blok #{{ $idx ?? 'nieuw' }} · {{ $suggs->first()->block_type }}
                        </code>
                    </div>
                    @foreach($suggs as $sug)
                        <div class="mt-3 border-t border-gray-100 pt-3 dark:border-white/10">
                            <div class="flex items-start justify-between">
                                <div>
                                    <code class="text-xs text-gray-500">{{ $sug->field_key }}</code>
                                    @if($sug->is_new_block)<span class="ml-2 text-xs text-info-600">(nieuw blok)</span>@endif
                                    @if($sug->reason)<p class="mt-1 text-xs text-gray-500">{{ $sug->reason }}</p>@endif
                                </div>
                                <div class="flex items-center gap-2">
                                    <input type="checkbox" wire:model.live="selected.blocks" value="{{ $sug->id }}" />
                                    <x-filament::badge :color="match($sug->priority){'high'=>'danger','medium'=>'warning',default=>'gray'}">{{ $sug->priority }}</x-filament::badge>
                                    <x-filament::badge :color="match($sug->status){'applied'=>'success','rejected'=>'gray','edited'=>'info','failed'=>'danger',default=>'warning'}">{{ strtoupper($sug->status) }}</x-filament::badge>
                                </div>
                            </div>
                            <div class="mt-3 grid gap-3 md:grid-cols-2">
                                <div>
                                    <div class="text-xs font-medium uppercase text-gray-500">Huidig</div>
                                    <div class="mt-1 max-h-60 overflow-auto whitespace-pre-wrap break-words rounded-lg border border-gray-200 bg-gray-50 p-3 text-sm text-gray-800 dark:border-white/10 dark:bg-gray-950 dark:text-gray-200">{{ $sug->current_value ?? '-' }}</div>
                                </div>
                                <div>
                                    <div class="text-xs font-medium uppercase text-primary-600 dark:text-primary-400">Voorgesteld</div>
                                    <textarea wire:model="editedBlocks.{{ $sug->id }}" rows="8" class="mt-1 block w-full resize-y rounded-lg border-gray-300 bg-white p-3 text-sm text-gray-950 dark:border-white/10 dark:bg-gray-950 dark:text-white"></textarea>
                                </div>
                            </div>
                            @if(in_array($sug->status, ['pending', 'edited', 'applied']))
                                <div class="mt-2 flex gap-2">
                                    <x-filament::button size="sm" wire:click="applyBlockOne({{ $sug->id }})">Toepassen</x-filament::button>
                                    <x-filament::button size="sm" color="danger" wire:click="rejectBlockOne({{ $sug->id }})">Afwijzen</x-filament::button>
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endforeach
            @if($record->blockSuggestions->isEmpty())
                <p class="text-sm text-gray-500">Geen blok-voorstellen.</p>
            @endif
        </div>

        {{-- FAQs tab --}}
        <div x-show="tab === 'faqs'" class="space-y-4">
            <div class="flex flex-wrap items-center gap-4 rounded-xl bg-gray-50 p-3 dark:bg-gray-900">
                <label class="text-sm font-medium">Plaatsen in:</label>
                <label class="flex items-center gap-2 text-sm">
                    <input type="radio" wire:model.live="faqApplyTarget" value="existing" />
                    Bestaand FAQ-blok
                </label>
                <label class="flex items-center gap-2 text-sm">
                    <input type="radio" wire:model.live="faqApplyTarget" value="new" />
                    Nieuw FAQ-blok
                </label>
            </div>

            @foreach($record->faqSuggestions as $sug)
                <div class="fi-section rounded-xl bg-white p-5 ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                    <div class="flex items-start justify-between">
                        <div>
                            @if($sug->target_keyword)<code class="text-xs text-gray-500">kw: {{ $sug->target_keyword }}</code>@endif
                        </div>
                        <div class="flex items-center gap-2">
                            <input type="checkbox" wire:model.live="selected.faqs" value="{{ $sug->id }}" />
                            <x-filament::badge :color="match($sug->priority){'high'=>'danger','medium'=>'warning',default=>'gray'}">{{ $sug->priority }}</x-filament::badge>
                            <x-filament::badge :color="match($sug->status){'applied'=>'success','rejected'=>'gray','edited'=>'info',default=>'warning'}">{{ strtoupper($sug->status) }}</x-filament::badge>
                        </div>
                    </div>
                    <div class="mt-3 space-y-2">
                        <input wire:model="editedFaqs.{{ $sug->id }}.question" class="block w-full rounded-lg border-gray-300 bg-white p-2 text-sm text-gray-950 dark:border-white/10 dark:bg-gray-950 dark:text-white" />
                        <textarea wire:model="editedFaqs.{{ $sug->id }}.answer" rows="4" class="block w-full resize-y rounded-lg border-gray-300 bg-white p-2 text-sm text-gray-950 dark:border-white/10 dark:bg-gray-950 dark:text-white"></textarea>
                    </div>
                </div>
            @endforeach
            @if($record->faqSuggestions->isEmpty())
                <p class="text-sm text-gray-500">Geen FAQ voorstellen.</p>
            @endif
        </div>

        {{-- Structured data tab --}}
        <div x-show="tab === 'structured_data'" class="space-y-4">
            @foreach($record->structuredDataSuggestions as $sug)
                <div class="fi-section rounded-xl bg-white p-5 ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                    <div class="flex items-start justify-between">
                        <div>
                            <code class="rounded bg-gray-100 px-2 py-0.5 text-sm font-medium text-gray-800 dark:bg-white/10 dark:text-gray-100">{{ $sug->schema_type }}</code>
                            @if($sug->reason)<p class="mt-1 text-xs text-gray-500">{{ $sug->reason }}</p>@endif
                        </div>
                        <div class="flex items-center gap-2">
                            <input type="checkbox" wire:model.live="selected.structured_data" value="{{ $sug->id }}" />
                            <x-filament::badge :color="match($sug->priority){'high'=>'danger','medium'=>'warning',default=>'gray'}">{{ $sug->priority }}</x-filament::badge>
                            <x-filament::badge :color="match($sug->status){'applied'=>'success','rejected'=>'gray','edited'=>'info',default=>'warning'}">{{ strtoupper($sug->status) }}</x-filament::badge>
                        </div>
                    </div>
                    <pre class="mt-3 max-h-80 overflow-auto rounded-lg border border-gray-200 bg-gray-50 p-3 text-xs leading-relaxed text-gray-800 dark:border-white/10 dark:bg-gray-950 dark:text-gray-200">{{ $sug->json_ld }}</pre>
                </div>
            @endforeach
            @if($record->structuredDataSuggestions->isEmpty())
                <p class="text-sm text-gray-500">Geen structured data voorstellen.</p>
            @endif
        </div>

        {{-- Internal links tab --}}
        <div x-show="tab === 'internal_links'" class="space-y-4">
            {{-- Add a link manually --}}
            <div class="fi-section rounded-xl bg-white p-5 ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                <h3 class="mb-3 text-sm font-semibold text-gray-950 dark:text-white">Link handmatig toevoegen</h3>
                <div class="grid gap-3 md:grid-cols-2">
                    <div>
                        <label class="text-xs font-medium uppercase text-gray-500">Anchor text</label>
                        <input wire:model="newLinkAnchor" placeholder="Bijv. onze tassen" class="mt-1 block w-full rounded-lg border-gray-300 bg-white p-2 text-sm text-gray-950 dark:border-white/10 dark:bg-gray-950 dark:text-white" />
                    </div>
                    <div>
                        <label class="text-xs font-medium uppercase text-gray-500">Target URL</label>
                        <input wire:model="newLinkUrl" placeholder="/producten/leren-tas" class="mt-1 block w-full rounded-lg border-gray-300 bg-white p-2 text-sm text-gray-950 dark:border-white/10 dark:bg-gray-950 dark:text-white" />
                    </div>
                    <div class="md:col-span-2">
                        <label class="text-xs font-medium uppercase text-gray-500">Context / waar te plaatsen</label>
                        <textarea wire:model="newLinkContext" rows="2" placeholder="In de intro-paragraaf, bij het woord tassen" class="mt-1 block w-full resize-y rounded-lg border-gray-300 bg-white p-2 text-sm text-gray-950 dark:border-white/10 dark:bg-gray-950 dark:text-white"></textarea>
                    </div>
                    <div class="flex items-end gap-2">
                        <div class="flex-1">
                            <label class="text-xs font-medium uppercase text-gray-500">Prioriteit</label>
                            <select wire:model="newLinkPriority" class="mt-1 block w-full rounded-lg border-gray-300 bg-white p-2 text-sm text-gray-950 dark:border-white/10 dark:bg-gray-950 dark:text-white">
                                <option value="high">Hoog</option>
                                <option value="medium">Middel</option>
                                <option value="low">Laag</option>
                            </select>
                        </div>
                        <x-filament::button wire:click="addInternalLink" icon="heroicon-o-plus">
                            Toevoegen
                        </x-filament::button>
                    </div>
                </div>
            </div>

            @foreach($record->internalLinkSuggestions as $link)
                <div class="fi-section rounded-xl bg-white p-5 ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                    <div class="flex items-start justify-between">
                        <div class="space-y-1 text-sm">
                            <div class="text-gray-950 dark:text-white"><strong>{{ $link->anchor_text }}</strong></div>
                            <div class="text-xs text-gray-500">→ <a href="{{ $link->target_url }}" target="_blank" class="text-primary-600 hover:underline">{{ $link->target_url }}</a></div>
                            <div class="text-xs text-gray-600 dark:text-gray-300">{{ $link->context_description }}</div>
                            @if($link->reason)<div class="text-xs text-gray-400">{{ $link->reason }}</div>@endif
                        </div>
                        <div class="flex items-center gap-2">
                            <x-filament::badge :color="match($link->priority){'high'=>'danger','medium'=>'warning',default=>'gray'}">{{ $link->priority }}</x-filament::badge>
                            <x-filament::badge :color="match($link->status){'acknowledged'=>'info','rejected'=>'gray',default=>'warning'}">{{ strtoupper($link->status) }}</x-filament::badge>
                        </div>
                    </div>
                    @if($link->status === 'pending')
                        <div class="mt-3 flex gap-2">
                            <x-filament::button size="sm" wire:click="acknowledgeLink({{ $link->id }})">Markeer als bekeken</x-filament::button>
                            <x-filament::button size="sm" color="danger" wire:click="rejectLink({{ $link->id }})">Afwijzen</x-filament::button>
                        </div>
                    @endif
                </div>
            @endforeach
            @if($record->internalLinkSuggestions->isEmpty())
                <p class="text-sm text-gray-500">Geen interne link voorstellen.</p>
            @endif
        </div>

        {{-- Applied logs / revert --}}
        @if(count($this->getAppliedLogs()) > 0)
            <div class="fi-section rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                <h3 class="p-5 text-base font-semibold text-gray-950 dark:text-white">Toegepaste wijzigingen</h3>
                <table class="min-w-full divide-y divide-gray-200 text-sm dark:divide-white/10">
                    <thead class="bg-gray-50 dark:bg-white/5">
                        <tr>
                            <th class="px-4 py-2 text-left text-xs uppercase text-gray-500">Veld/blok</th>
                            <th class="px-4 py-2 text-left text-xs uppercase text-gray-500">Wanneer</th>
                            <th class="px-4 py-2 text-right text-xs uppercase text-gray-500">Actie</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                        @foreach($this->getAppliedLogs() as $log)
                            <tr class="text-gray-800 dark:text-gray-200">
                                <td class="px-4 py-2 font-mono text-xs">{{ $log['field_key'] }}</td>
                                <td class="px-4 py-2">{{ $log['applied_at'] }}</td>
                                <td class="px-4 py-2 text-right">
                                    <x-filament::button size="sm" color="gray" wire:click="revertLog({{ $log['id'] }})" icon="heroicon-o-arrow-uturn-left">Revert</x-filament::button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</x-filament-panels::page>
