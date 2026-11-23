@props(['booking', 'operator' => false])

<section id="customs">
    <x-ui.card title="Cargo & Customs Docs" class="fc-spacex-frame">
        @if (!$operator)
            <p class="mb-3 text-sm text-ink-secondary">Upload PDF, JPG or PNG documents up to 5 MB. Dangerous goods require an MSDS. Perishables require a quarantine certificate.</p>
            <form action="{{ route('customer.bookings.customs.store', $booking) }}" method="POST" enctype="multipart/form-data" class="mb-5 flex flex-wrap items-end gap-3">
                @csrf
                <label class="grid gap-1 text-sm">Document type
                    <select name="document_type" class="fc-input" required>
                        @foreach (\App\Modules\Shared\Models\BookingCustomsDocument::TYPES as $type)
                            <option value="{{ $type }}">{{ str_replace('_', ' ', $type) }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="grid min-w-0 gap-1 text-sm">File
                    <input type="file" name="document" accept=".pdf,.jpg,.jpeg,.png" class="fc-input max-w-full" required>
                </label>
                <x-ui.button type="submit">Upload document</x-ui.button>
            </form>
            @error('document')<p class="text-sm text-crimson-glow">{{ $message }}</p>@enderror
        @endif

        <ul class="space-y-3">
            @forelse ($booking->customsDocuments as $document)
                <li class="rounded-lg border border-border-subtle p-3">
                    <div class="flex flex-wrap items-center gap-2">
                        <a class="break-all text-sm text-cyan-glow underline" href="{{ route(($operator ? 'operator' : 'customer').'.bookings.customs.download', [$booking, $document]) }}">{{ $document->original_name }}</a>
                        <span class="text-xs text-ink-secondary">{{ str_replace('_', ' ', $document->document_type) }}</span>
                        <x-ui.badge :tone="$document->verification_status === 'VERIFIED' ? 'emerald' : 'amber'">{{ str_replace('_', ' ', $document->verification_status) }}</x-ui.badge>
                    </div>
                    @if ($document->reviewer_notes)
                        <p class="mt-2 break-words text-sm text-ink-secondary">{{ $document->reviewer_notes }}</p>
                    @endif
                    @if ($operator)
                        <form action="{{ route('operator.bookings.customs.review', [$booking, $document]) }}" method="POST" class="mt-3 flex flex-wrap items-end gap-2">
                            @csrf
                            @method('PUT')
                            <label class="grid gap-1 text-sm">Review notes
                                <input class="fc-input" name="reviewer_notes" maxlength="3000" value="{{ old('reviewer_notes', $document->reviewer_notes) }}">
                            </label>
                            <x-ui.button type="submit" name="verification_status" value="VERIFIED">Verify</x-ui.button>
                            <x-ui.button type="submit" name="verification_status" value="REVISION_REQUIRED" variant="secondary">Request revision</x-ui.button>
                        </form>
                    @endif
                </li>
            @empty
                <li class="text-sm text-ink-secondary">No customs documents uploaded.</li>
            @endforelse
        </ul>
        @error('reviewer_notes')<p class="mt-2 text-sm text-crimson-glow">{{ $message }}</p>@enderror
    </x-ui.card>
</section>
