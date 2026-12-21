<td data-label="{{ __('Due Date') }}">
  <span class="font-mono text-xs tabular-nums {{ $isOverdue ? 'font-semibold text-rose-700' : 'text-ink-secondary' }}">
    @if($inv->payment_status === 'UNPAID')
      {{ $inv->awaiting_customs_review ? __('Awaiting document approval') : $tz->format($deadline, $customerViewer, 'd M Y, H:i T') }}
    @else
      {{ $inv->due_date?->format('d M Y') ?? '–' }}
    @endif
  </span>
</td>
