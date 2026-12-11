@if (($previewFile ?? null) instanceof \Coolsam\Chatter\Models\Attachment)
    <div
        class="fc-file-preview"
        role="dialog"
        aria-modal="true"
        aria-label="{{ $previewFile->name }}"
        wire:click.self="closePreview"
        wire:keydown.escape.window="closePreview"
    >
        <div class="fc-file-preview-card" wire:key="fc-file-preview-{{ $previewFile->id }}">
            <header class="fc-file-preview-bar">
                <strong class="fc-file-preview-name">{{ $previewFile->name }}</strong>
                <div class="fc-file-preview-actions">
                    @if ($previewHasPrevious || $previewHasNext)
                        <button type="button" wire:click="showPreviousPreview" @disabled(! $previewHasPrevious)>Previous</button>
                        <button type="button" wire:click="showNextPreview" @disabled(! $previewHasNext)>Next</button>
                    @endif
                    <a class="fc-file-preview-download" href="{{ route('chatter.attachments.download', $previewFile) }}">Download</a>
                    <button type="button" wire:click="closePreview">Close</button>
                </div>
            </header>
            <div class="fc-file-preview-stage">
                @if ($previewFile->isImage())
                    <img
                        class="fc-file-preview-image"
                        src="{{ route('chatter.attachments.preview', $previewFile) }}"
                        alt="{{ $previewFile->name }}"
                    />
                @elseif ($previewFile->isPdf())
                    <iframe
                        class="fc-file-preview-frame"
                        src="{{ route('chatter.attachments.preview', $previewFile) }}#toolbar=1"
                        title="{{ $previewFile->name }}"
                    ></iframe>
                @elseif ($previewFile->isPlainText())
                    <pre class="fc-file-preview-text">{{ $previewFile->contents() }}</pre>
                @endif
            </div>
        </div>
    </div>
@endif
