@php
    /** @var \FilamentChatter\Models\Attachment $attachment */
@endphp

<div class="fc-file" wire:key="{{ $fileKey ?? 'file-'.$attachment->id }}">
    <a class="fc-file-card" href="{{ route('chatter.attachments.download', $attachment) }}">
        @if ($attachment->isImage())
            <img
                class="fc-file-thumb"
                src="{{ route('chatter.attachments.preview', $attachment) }}"
                alt=""
            />
        @elseif ($attachment->isPdf())
            <span class="fc-file-sheet" aria-hidden="true">
                <span class="fc-file-sheet-line"></span>
                <span class="fc-file-sheet-line"></span>
                <span class="fc-file-sheet-line is-short"></span>
                <span class="fc-file-kind">PDF</span>
            </span>
        @else
            <span class="fc-file-icon" aria-hidden="true">{{ $attachment->extensionLabel() }}</span>
        @endif
        <span class="fc-file-name" title="{{ $attachment->name }}">{{ $attachment->name }}</span>
        @if ($attachment->is_primary)
            <em>Main</em>
        @endif
    </a>
</div>
