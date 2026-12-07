@php
    $oldStaticQr = old('payg_qris_static_payload');
    $currentStaticQrValue = $oldStaticQr !== null ? (string) $oldStaticQr : (string) ($paygConfig['qris_static_payload'] ?? $paygConfig['sgpay_static_qr'] ?? '');
    if ($oldStaticQr !== null) {
        $paygQrService = app(\App\Modules\Shared\Services\PayGPaymentGatewayService::class);
        $merchantMeta = $currentStaticQrValue !== '' ? $paygQrService->parseEmvcoMetadata($currentStaticQrValue) : null;
        $staticQrSvg = $merchantMeta['valid'] ?? false ? $paygQrService->renderQrSvg($currentStaticQrValue) : null;
    } else {
        $merchantMeta = $paygConfig['merchant_preview'] ?? null;
        $staticQrSvg = $paygConfig['static_qr_svg'] ?? null;
    }
    $hasValidStaticQr = (bool) ($merchantMeta['valid'] ?? false);
    $crcValid = (bool) ($merchantMeta['crc_valid'] ?? false);
@endphp

<x-ui.card :heading-level="2" :title="__('Multi Channel Payment')" :subtitle="__('EMVCo static QRIS receiver, HMAC secret, and webhook listener')" icon="shield" padding="p-5">
    <x-slot:actions>
        <div class="flex flex-wrap items-center gap-1.5">
            @if ($paygConfig['status']['reachable'] ?? false)
                <span class="fc-badge fc-badge-emerald"><i class="fas fa-server" aria-hidden="true"></i> PayG (8085)</span>
            @else
                <span class="fc-badge fc-badge-cyan"><i class="fas fa-flask" aria-hidden="true"></i> {{ __('Standalone Mode') }}</span>
            @endif
            <span id="badge-payg-mode" class="fc-badge fc-badge-amber uppercase">
                <i class="fas fa-bolt" aria-hidden="true"></i> {{ __('Direct QRIS Gateway') }}
            </span>
        </div>
    </x-slot:actions>

    <form method="POST" action="{{ route('admin.settings.update', [], false) }}" id="formPaygSettings" class="space-y-4 min-w-0">
        @csrf
        @method('PUT')

        <div class="fc-surface-elevated p-4 min-w-0">
            <div class="grid grid-cols-1 md:grid-cols-12 gap-4 items-start min-w-0">
                <div class="md:col-span-5 space-y-2 min-w-0">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-xs font-semibold text-ink-primary">{{ __('Merchant Static QR') }}</span>
                        <span id="badge-static-qr-state" class="fc-badge {{ $hasValidStaticQr ? 'fc-badge-emerald' : 'fc-badge-slate' }}">
                            {{ $hasValidStaticQr ? __('Active') : __('Not Set') }}
                        </span>
                    </div>

                    <div id="qris-preview-frame" class="fc-qris-frame min-h-[204px] [&_svg]:w-full [&_svg]:max-w-[176px] [&_svg]:h-auto [&_svg]:block">
                        @if (!empty($staticQrSvg))
                            {!! $staticQrSvg !!}
                        @else
                            <div class="text-center text-slate-700 py-3 px-2" id="qris-preview-empty">
                                <i class="fas fa-qrcode fa-2x mb-2 text-slate-500" aria-hidden="true"></i>
                                <div class="text-xs font-semibold text-slate-800">{{ __('No Static QRIS Configured') }}</div>
                                <div class="text-[11px] text-slate-600 mt-0.5">{{ __('Upload your merchant QRIS poster or paste an EMVCo QRIS string.') }}</div>
                            </div>
                        @endif
                    </div>

                    <div id="qris-dropzone" class="fc-qris-dropzone min-h-[44px] flex items-center justify-center p-2.5 text-center" tabindex="0" role="button" aria-label="{{ __('Upload QRIS image (PNG, JPG, WEBP)') }}">
                        <input type="file" id="qris-image-input" accept="image/png,image/jpeg,image/webp" class="d-none">
                        <span class="text-xs font-semibold text-cyan-glow">
                            <i class="fas fa-upload mr-1.5" aria-hidden="true"></i> {{ __('Upload QR') }}
                        </span>
                    </div>

                    @if ($currentStaticQrValue !== '' && !$hasValidStaticQr)
                        <div id="qris-decode-status" class="alert rounded-xl border border-amber-glow/40 bg-amber-glow/10 px-3 py-2 text-[11px] text-ink-primary" role="status">
                            <i class="fas fa-exclamation-triangle mr-1 text-amber-glow" aria-hidden="true"></i>
                            {{ $merchantMeta['error'] ?? __('EMVCo QRIS payload is invalid.') }}
                        </div>
                    @else
                        <div id="qris-decode-status" class="d-none alert rounded-xl border px-3 py-2 text-[11px]" role="status"></div>
                    @endif
                </div>

                <div class="md:col-span-7 space-y-3 min-w-0">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-xs font-semibold text-ink-primary">{{ __('Merchant Identity Preview') }}</span>
                        <span id="preview-crc-badge" class="fc-badge {{ $currentStaticQrValue === '' ? 'fc-badge-slate' : ($crcValid ? 'fc-badge-emerald' : 'fc-badge-crimson') }}">
                            @if ($currentStaticQrValue === '')
                                {{ __('CRC-16 Unconfigured') }}
                            @elseif ($crcValid)
                                <i class="fas fa-check-circle" aria-hidden="true"></i> {{ __('CRC-16 Valid') }}
                            @else
                                <i class="fas fa-exclamation-triangle" aria-hidden="true"></i> {{ __('CRC-16 Invalid') }}
                            @endif
                        </span>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 min-w-0">
                        <div class="sm:col-span-2 merchant-meta-item flex items-center justify-between gap-2 min-w-0">
                            <span class="text-xs text-ink-muted shrink-0">{{ __('Merchant Name') }}</span>
                            <span id="preview-merchant-name" class="text-xs font-semibold text-ink-primary text-right truncate">
                                {{ $merchantMeta['merchant_name'] ?? '-' }}
                            </span>
                        </div>
                        <div class="merchant-meta-item min-w-0">
                            <div class="text-[11px] text-ink-muted">{{ __('City') }}</div>
                            <div id="preview-merchant-city" class="text-xs font-semibold text-ink-primary truncate">
                                {{ $merchantMeta['merchant_city'] ?? '-' }}
                            </div>
                        </div>
                        <div class="merchant-meta-item min-w-0">
                            <div class="text-[11px] text-ink-muted">{{ __('Acquirer / NMID') }}</div>
                            <div id="preview-acquirer-nmid" class="text-xs font-semibold text-ink-primary truncate" title="{{ ($merchantMeta['acquirer_label'] ?? '') . ' ' . ($merchantMeta['nmid'] ?? '') }}">
                                @if (!empty($merchantMeta['acquirer_label']) || !empty($merchantMeta['nmid']))
                                    {{ $merchantMeta['acquirer_label'] ?? 'QRIS' }}@if (!empty($merchantMeta['nmid'])) · <span class="font-mono tabular-nums">{{ $merchantMeta['nmid'] }}</span>@endif
                                @else
                                    -
                                @endif
                            </div>
                        </div>
                    </div>

                    <div class="min-w-0">
                        <label class="fc-label" for="payg_qris_static_payload">
                            <i class="fas fa-qrcode text-amber-glow mr-1" aria-hidden="true"></i> {{ __('Static QRIS String') }}
                        </label>
                        <textarea id="payg_qris_static_payload" name="payg_qris_static_payload" class="fc-textarea font-mono text-xs @error('payg_qris_static_payload') is-invalid @enderror" rows="5" placeholder="0002010102112659...6304XXXX">{{ $currentStaticQrValue }}</textarea>
                        @error('payg_qris_static_payload')
                            <p role="alert" class="mt-1.5 text-xs font-medium text-[#FDA4AF]">{{ $message }}</p>
                        @enderror
                    </div>
                </div>
            </div>
        </div>

        <div class="fc-surface-elevated p-3.5 space-y-2 min-w-0">
            <div class="flex items-center justify-between gap-2">
                <label class="fc-label mb-0" for="payg_secret">{{ __('PayG HMAC Secret') }}</label>
                <span class="fc-badge {{ $paygConfig['is_secret_configured'] ? 'fc-badge-emerald' : 'fc-badge-slate' }}">
                    {{ $paygConfig['is_secret_configured'] ? __('Configured') : __('Not Set') }}
                </span>
            </div>
            <div class="flex flex-wrap sm:flex-nowrap gap-2 min-w-0">
                <input type="password" id="payg_secret" name="payg_secret" class="fc-input min-h-[44px] flex-1 min-w-0 font-mono text-xs" value="{{ $paygConfig['secret'] }}" autocomplete="new-password" placeholder="{{ __('Enter custom webhook secret') }}">
                <button class="fc-btn fc-btn-ghost min-h-[44px] min-w-[44px] shrink-0" type="button" id="btn-toggle-payg-secret" title="{{ __('Toggle visibility') }}" aria-label="{{ __('Toggle PayG HMAC Secret visibility') }}">
                    <i class="fas fa-eye" id="icon-toggle-payg-secret" aria-hidden="true"></i>
                </button>
                <button class="fc-btn fc-btn-ghost min-h-[44px] shrink-0 text-cyan-glow border-cyan-glow/35" type="button" id="btn-copy-payg-secret" title="{{ __('Copy PayG Secret') }}" aria-label="{{ __('Copy PayG HMAC Secret') }}">
                    <i class="fas fa-copy" aria-hidden="true"></i>
                    <span>{{ __('Copy Secret') }}</span>
                </button>
            </div>
        </div>

        <div class="fc-surface-elevated p-3.5 space-y-2.5 min-w-0">
            <div class="flex flex-wrap items-center justify-between gap-2 pb-2 border-b border-border-subtle">
                <label class="fc-label mb-0" for="payg_webhook_url">
                    <i class="fas fa-satellite-dish mr-1 text-cyan-glow" aria-hidden="true"></i> {{ __('Internal Notification Webhook Endpoint') }}
                </label>
                <button
                    type="button"
                    class="fc-btn fc-btn-ghost min-h-[44px] sm:min-h-[34px] text-xs text-[#6EE7B7] border-emerald-glow/35 hover:border-emerald-glow"
                    id="btn-open-webhook-guide"
                    data-bs-toggle="modal"
                    data-fc-toggle="modal"
                    data-bs-target="#modalWebhookListenerGuide"
                    data-fc-target="#modalWebhookListenerGuide"
                >
                    <i class="fas fa-mobile-alt" aria-hidden="true"></i>
                    <span>{{ __('Mobile Notification Webhook Listener') }}</span>
                </button>
            </div>
            <div class="flex flex-col sm:flex-row gap-2 min-w-0">
                <input type="text" id="payg_webhook_url" class="fc-input min-h-[44px] flex-1 min-w-0 font-mono text-xs" value="{{ $paygConfig['webhook_url'] }}" readonly aria-label="{{ __('Internal Notification Webhook Endpoint URL') }}">
                <button class="fc-btn fc-btn-primary min-h-[44px] shrink-0" type="button" id="btn-copy-payg-webhook">
                    <i class="fas fa-copy" aria-hidden="true"></i>
                    <span>{{ __('Copy URL') }}</span>
                </button>
            </div>
        </div>

        <div class="pt-1">
            <button type="submit" class="fc-btn fc-btn-primary min-h-[44px] px-5">
                <i class="fas fa-save" aria-hidden="true"></i>
                <span>{{ __('Save Payment Settings') }}</span>
            </button>
        </div>
    </form>
</x-ui.card>
