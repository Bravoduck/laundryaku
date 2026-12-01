{{-- Prefetched SPA navigation can replace the link on mouseup, before its click handler runs. --}}
<div
    x-data="{}"
    x-on:livewire:navigate.window="! window.matchMedia('(min-width: 1024px)').matches && $store.sidebar.close()"
    hidden
></div>
