{{-- Drag handle between record body and chatter. Alpine finds .fc-split. --}}
<div
    class="fc-split-resizer"
    role="separator"
    aria-orientation="vertical"
    aria-label="{{ __('filament-chatter::chatter.panel.resize') }}"
    x-data="{
        key: 'filament-chatter:panel-width',
        minChatter: 300,
        minMainRatio: 0.4,
        init() {
            const split = this.$el.closest('.fc-split');
            if (! split) {
                return;
            }
            const saved = localStorage.getItem(this.key);
            if (saved) {
                split.style.setProperty('--fc-chatter-width', saved);
            }
        },
        start(event) {
            if (! window.matchMedia('(min-width: 1024px)').matches) {
                return;
            }
            const split = this.$el.closest('.fc-split');
            if (! split) {
                return;
            }
            const chatter = split.querySelector('.fc-split-chatter');
            const rect = split.getBoundingClientRect();
            const startX = event.clientX;
            const startW = chatter
                ? chatter.getBoundingClientRect().width
                : Math.min(rect.width * 0.36, 28 * 16);
            const move = (ev) => {
                const next = Math.min(
                    rect.width * (1 - this.minMainRatio),
                    Math.max(this.minChatter, startW + (startX - ev.clientX)),
                );
                split.style.setProperty('--fc-chatter-width', `${Math.round(next)}px`);
            };
            const up = () => {
                window.removeEventListener('pointermove', move);
                window.removeEventListener('pointerup', up);
                document.body.classList.remove('fc-split-dragging');
                const value = split.style.getPropertyValue('--fc-chatter-width').trim();
                if (value) {
                    localStorage.setItem(this.key, value);
                }
            };
            document.body.classList.add('fc-split-dragging');
            window.addEventListener('pointermove', move);
            window.addEventListener('pointerup', up);
        },
    }"
    x-on:pointerdown.prevent="start($event)"
>
    <span class="fc-split-handle" aria-hidden="true"></span>
</div>
