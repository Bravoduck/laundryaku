<script data-navigate-once>
    (() => {
        const install = () => {
            // Morphing must not evaluate a lazy field before its Alpine factory loads.
            window.Alpine.interceptClone((from, to) => {
                if (from._x_ignore && (from.hasAttribute('x-load') || from.hasAttribute('ax-load'))) {
                    to._x_ignore = true
                }
            })
            // A response may arrive after SPA navigation has destroyed its Alpine scope.
            // Preserve server results while dropping UI effects for departed components.
            window.Livewire.hook('payload.intercept', ({ components }) => {
                for (const response of components) {
                    const { memo } = JSON.parse(response.snapshot)
                    if (window.Livewire.find(memo.id)?.$el?.isConnected) continue
                    delete response.effects.html
                    delete response.effects.dispatches
                }
            })
            // Also cover navigation between receipt of a payload and its queued DOM update.
            window.Livewire.hook('morph.updating', ({ component, skip }) => {
                if (!component.el.isConnected) skip()
            })
        }
        if (window.Livewire) install()
        else document.addEventListener('livewire:init', install, { once: true })
    })()
</script>
