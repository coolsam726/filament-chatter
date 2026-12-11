@php
    /** @var \Coolsam\Chatter\Models\Attachment $attachment */
    $previewUrl = route('chatter.attachments.preview', $attachment);
    $downloadUrl = route('chatter.attachments.download', $attachment);
    $previewable = $attachment->isPreviewable();
@endphp

<div class="fc-file" wire:key="{{ $fileKey ?? 'file-'.$attachment->id }}">
    @if ($previewable)
        <button
            type="button"
            class="fc-file-card"
            wire:click="openPreview({{ $attachment->id }})"
            title="{{ $attachment->name }}"
        >
            <span class="fc-file-media">
                @if ($attachment->isImage())
                    <img
                        class="fc-file-thumb"
                        src="{{ $previewUrl }}"
                        alt=""
                    />
                @elseif ($attachment->isPdf())
                    {{--
                        Clipped same-origin iframe of the authorized preview URL.
                        Relies on session cookies; falls back to the sheet icon if the
                        browser cannot embed the PDF (blocked plugin, CSP, etc.).
                    --}}
                    <span class="fc-file-pdf-thumb" aria-hidden="true">
                        <span class="fc-file-sheet fc-file-pdf-fallback">
                            <span class="fc-file-sheet-line"></span>
                            <span class="fc-file-sheet-line"></span>
                            <span class="fc-file-sheet-line is-short"></span>
                            <span class="fc-file-kind">PDF</span>
                        </span>
                        <iframe
                            class="fc-file-pdf-frame"
                            src="{{ $previewUrl }}#page=1&toolbar=0&navpanes=0&scrollbar=0&zoom=page-width"
                            title=""
                            tabindex="-1"
                            loading="lazy"
                        ></iframe>
                    </span>
                @else
                    <span class="fc-file-icon">{{ $attachment->extensionLabel() }}</span>
                @endif
            </span>
            <span class="fc-file-meta">
                @if ($attachment->isPdf())
                    <span class="fc-file-badge is-pdf" aria-hidden="true">
                        <svg viewBox="0 0 24 24" width="14" height="14" focusable="false">
                            <path fill="#fff" d="M6 2h8l6 6v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2z"/>
                            <path fill="#e11d48" d="M14 2v6h6"/>
                            <path fill="#e11d48" d="M7.2 17.2h1.35c.95 0 1.55-.52 1.55-1.28 0-.74-.55-1.24-1.45-1.24H8.1v-1.3h1.35c.78 0 1.28-.42 1.28-1.08 0-.6-.45-1.02-1.2-1.02H7.2v4.92zm1.02-2.95h.28c.35 0 .55.16.55.42s-.2.44-.55.44h-.28v-.86zm0 2.18h.35c.42 0 .68.18.68.5s-.26.5-.7.5h-.33v-1zM12.05 17.2h1.55c1.55 0 2.55-.95 2.55-2.46s-1-2.46-2.55-2.46h-1.55v4.92zm1.02-3.95h.48c.9 0 1.48.55 1.48 1.5s-.58 1.48-1.48 1.48h-.48v-2.98zM16.7 17.2h1.02v-1.85h1.55v-.95H17.7v-1.15h1.7v-.97H16.7v4.92z"/>
                        </svg>
                    </span>
                @elseif ($attachment->isImage())
                    <span class="fc-file-badge is-image" aria-hidden="true">IMG</span>
                @else
                    <span class="fc-file-badge" aria-hidden="true">{{ $attachment->extensionLabel() }}</span>
                @endif
                <span class="fc-file-name">{{ $attachment->name }}</span>
                @if ($attachment->is_primary)
                    <em>Main</em>
                @endif
            </span>
        </button>
    @else
        <a class="fc-file-card" href="{{ $downloadUrl }}" title="{{ $attachment->name }}">
            <span class="fc-file-media">
                <span class="fc-file-icon" aria-hidden="true">{{ $attachment->extensionLabel() }}</span>
            </span>
            <span class="fc-file-meta">
                <span class="fc-file-badge" aria-hidden="true">{{ $attachment->extensionLabel() }}</span>
                <span class="fc-file-name">{{ $attachment->name }}</span>
                @if ($attachment->is_primary)
                    <em>Main</em>
                @endif
            </span>
        </a>
    @endif
</div>
