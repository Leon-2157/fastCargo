@props(['booking', 'operator' => false])

@php
    $isTerminalBooking = in_array($booking->cargo_status, ['DELIVERED', 'CANCELLED', 'FAILED'], true);
    $reviewablePayments = [\App\Modules\Shared\Models\AdmInvoice::STATUS_PAID_SETTLED, ...\App\Modules\Shared\Models\AdmInvoice::OUTSTANDING];
    $reviewClosed = $isTerminalBooking || $booking->invoices->whereIn('payment_status', $reviewablePayments)->isEmpty();
    $outstandingInvoice = $isTerminalBooking ? null : $booking->invoices->whereIn('payment_status', \App\Modules\Shared\Models\AdmInvoice::OUTSTANDING)->first();
    $documents = app(\App\Modules\Shared\Services\CustomsDocumentPrerequisite::class);
    $documentStatus = $documents->status($booking);
    $currentDocuments = $documents->currentDocuments($booking);
    $matchedDocId = old('document_id');
@endphp

<section id="customs">
    <x-ui.card :title="__('Cargo & Customs Docs')">
        @if ($documentStatus['required'] !== [] || $documentStatus['blocked'] !== [])
            <div class="mb-4 space-y-2 rounded-lg border border-border-subtle p-3 text-sm">
                <p class="font-semibold">{{ __('Mandatory documents') }}</p>
                <ul class="space-y-1">
                    @foreach ($documentStatus['required'] as $type => $status)
                        <li>{{ __(str_replace('_', ' ', $type)) }} — {{ match ($status) {
                            'VERIFIED' => __('Verified'),
                            'REVISION_REQUIRED' => __('Revision required'),
                            'MISSING' => __('Missing — upload required'),
                            default => __('Awaiting review'),
                        } }}</li>
                    @endforeach
                </ul>
                @foreach ($documentStatus['blocked'] as $reason)
                    <p class="text-crimson-glow">{{ $reason }}</p>
                @endforeach
                @if (!$operator && $outstandingInvoice)
                    @if ($documentStatus['ready'])
                        <x-ui.button :href="route('customer.invoices.show', $outstandingInvoice)" size="sm">{{ __('Continue to checkout') }}</x-ui.button>
                    @else
                        <p>{{ __('Checkout opens once all mandatory documents are verified.') }}</p>
                    @endif
                @endif
            </div>
        @endif
        @if (!$operator && !$isTerminalBooking)
            <p class="mb-3 text-sm text-ink-secondary">{{ __('Upload PDF, JPG or PNG documents up to 5 MB. Dangerous goods require an MSDS. Perishables require a quarantine certificate.') }}</p>
            <form action="{{ route('customer.bookings.customs.store', $booking) }}" method="POST" enctype="multipart/form-data" class="mb-5 flex flex-wrap items-end gap-3">
                @csrf
                <label class="grid gap-1 text-sm">{{ __('Document type') }}
                    <select name="document_type" class="fc-input" required>
                        @foreach (\App\Modules\Shared\Models\BookingCustomsDocument::TYPES as $type)
                            <option value="{{ $type }}" @selected(old('document_type') === $type)>{{ __(str_replace('_', ' ', $type)) }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="grid min-w-0 gap-1 text-sm">{{ __('File') }}
                    <input type="file" name="document" accept=".pdf,.jpg,.jpeg,.png" class="fc-input max-w-full" required>
                </label>
                <x-ui.button type="submit">{{ __('Upload document') }}</x-ui.button>
            </form>
            @error('document')<p class="mb-3 text-sm text-crimson-glow">{{ $message }}</p>@enderror
        @endif

        <ul class="space-y-3">
            @forelse ($booking->customsDocuments as $document)
                @php
                    $docTone = match ($document->verification_status) {
                        'VERIFIED' => 'emerald',
                        'REVISION_REQUIRED' => 'crimson',
                        default => 'amber',
                    };
                    $isThisDocForm = $matchedDocId === (string) $document->id;
                    $reviewerNotesValue = $isThisDocForm ? old('reviewer_notes', $document->reviewer_notes) : $document->reviewer_notes;
                @endphp
                <li class="rounded-lg border border-border-subtle p-3">
                    <div class="flex flex-wrap items-center gap-2">
                        <a class="break-all text-sm text-cyan-glow underline" href="{{ route(($operator ? 'operator' : 'customer').'.bookings.customs.download', [$booking, $document]) }}">{{ $document->original_name }}</a>
                        <span class="text-xs text-ink-secondary">{{ __(str_replace('_', ' ', $document->document_type)) }}</span>
                        <x-ui.badge :tone="$docTone" :status="$document->verification_status" size="xs" />
                    </div>
                    @if ($document->reviewer_notes)
                        <p class="mt-2 break-words text-sm text-ink-secondary">{{ $document->reviewer_notes }}</p>
                    @endif
                    @if ($currentDocuments->get($document->document_type)?->id !== $document->id)
                        <p class="mt-2 text-xs text-ink-secondary">{{ __('Superseded by a newer upload') }}</p>
                    @elseif ($operator && !$reviewClosed)
                        <form action="{{ route('operator.bookings.customs.review', [$booking, $document]) }}" method="POST" class="mt-3 flex flex-wrap items-end gap-2">
                            @csrf
                            @method('PUT')
                            <input type="hidden" name="document_id" value="{{ $document->id }}">
                            <label class="grid min-w-0 gap-1 text-sm">{{ __('Review notes') }}
                                <input class="fc-input min-h-11" name="reviewer_notes" maxlength="3000" value="{{ $reviewerNotesValue }}"
                                    @if ($isThisDocForm && $errors->has('reviewer_notes')) aria-invalid="true" aria-describedby="review-notes-error-{{ $document->id }}" @endif>
                            </label>
                            <x-ui.button type="submit" name="verification_status" value="VERIFIED" class="min-h-11">{{ __('Verify') }}</x-ui.button>
                            <x-ui.button type="submit" name="verification_status" value="REVISION_REQUIRED" variant="secondary" class="min-h-11">{{ __('Request revision') }}</x-ui.button>
                        </form>
                        @if ($isThisDocForm)
                            @error('reviewer_notes')<p id="review-notes-error-{{ $document->id }}" class="mt-2 text-sm text-crimson-glow">{{ $message }}</p>@enderror
                            @error('verification_status')<p class="mt-2 text-sm text-crimson-glow">{{ $message }}</p>@enderror
                        @endif
                    @endif
                </li>
            @empty
                <li class="text-sm text-ink-secondary">{{ __('No customs documents uploaded.') }}</li>
            @endforelse
        </ul>
        @if (! $matchedDocId)
            @error('reviewer_notes')<p class="mt-2 text-sm text-crimson-glow">{{ $message }}</p>@enderror
            @error('verification_status')<p class="mt-2 text-sm text-crimson-glow">{{ $message }}</p>@enderror
        @endif
    </x-ui.card>
</section>
