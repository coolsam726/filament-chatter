@props(['record'])

<div class="fc-portal">
    @livewire(\Coolsam\Chatter\Livewire\ChatterPanel::class, [
        'subjectType' => $record->getMorphClass(),
        'subjectId' => $record->getKey(),
        'portal' => true,
    ], key('chatter-portal-'.$record->getKey()))
</div>
