@php
    /** @var \Illuminate\Support\Collection<int, \Coolsam\Chatter\Models\Attachment> $files */
@endphp

<section class="fc-files-action">
    <h3 class="fc-files-action-heading">Attachments</h3>
    <div class="fc-file-grid">
        @forelse ($files as $file)
            @include('chatter::components.attachment', [
                'attachment' => $file,
                'fileKey' => 'files-action-'.$file->id,
            ])
        @empty
            <p>No files yet.</p>
        @endforelse
    </div>
</section>
