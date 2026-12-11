@php
    /** @var \Illuminate\Support\Collection<int, \FilamentChatter\Models\Attachment> $files */
@endphp

<section class="fc-files-action">
    <h3 class="fc-files-action-heading">Attachments</h3>
    <div class="fc-file-grid">
        @forelse ($files as $file)
            <div class="fc-file" wire:key="files-action-{{ $file->id }}">
                <a class="fc-file-card" href="{{ route('chatter.attachments.download', $file) }}">
                    @if ($file->isImage())
                        <img
                            class="fc-file-thumb"
                            src="{{ route('chatter.attachments.preview', $file) }}"
                            alt=""
                        />
                    @elseif ($file->isPdf())
                        <span class="fc-file-sheet" aria-hidden="true">
                            <span class="fc-file-sheet-line"></span>
                            <span class="fc-file-sheet-line"></span>
                            <span class="fc-file-sheet-line is-short"></span>
                            <span class="fc-file-kind">PDF</span>
                        </span>
                    @else
                        <span class="fc-file-icon" aria-hidden="true">{{ $file->extensionLabel() }}</span>
                    @endif
                    <span class="fc-file-name" title="{{ $file->name }}">{{ $file->name }}</span>
                    @if ($file->is_primary)
                        <em>Main</em>
                    @endif
                </a>
            </div>
        @empty
            <p>No files yet.</p>
        @endforelse
    </div>
</section>
