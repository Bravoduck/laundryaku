<style id="laundry-admin-ui-styles">
    /* Shared by every admin page and login; theme colors do not depend on viewport width. */
    html.fi {
        color-scheme: light;
        --laundry-page: #f8f9fa;
        --laundry-surface: #ffffff;
        --laundry-surface-soft: #f1f3f5;
        --laundry-border: #dfe3e8;
        --laundry-text: #181b20;
        --laundry-label: #363e48;
        --laundry-muted: #5b6470;
        --laundry-accent: #92400e;
    }

    html.fi.dark {
        color-scheme: dark;
        --laundry-page: #101114;
        --laundry-surface: #1b1d21;
        --laundry-surface-soft: #25282e;
        --laundry-border: #343840;
        --laundry-text: #f3f4f6;
        --laundry-label: #d9dce2;
        --laundry-muted: #b1b7c1;
        --laundry-accent: #fbbf24;
    }

    .fi-body.fi-panel-admin {
        background-color: var(--laundry-page);
        color: var(--laundry-text);
    }

    .fi-panel-admin :is(.fi-topbar > nav, .fi-sidebar, .fi-sidebar-header) {
        background-color: var(--laundry-surface);
    }

    .fi-panel-admin .fi-sidebar {
        border-inline-end: 1px solid var(--laundry-border);
    }

    .fi-panel-admin :is(.fi-section:not(.fi-aside), .fi-ta-ctn, .fi-wi-stats-overview-stat, .fi-simple-main, .fi-modal-window, .fi-dropdown-panel) {
        background-color: var(--laundry-surface);
        --tw-ring-color: var(--laundry-border);
    }

    .fi-panel-admin :is(.fi-header-heading, .fi-section-header-heading, .fi-ta-header-heading, .fi-simple-header-heading, .fi-modal-heading, .fi-logo) {
        color: var(--laundry-text);
    }

    .fi-panel-admin :is(.fi-header-subheading, .fi-section-header-description, .fi-ta-header-description, .fi-simple-header-subheading, .fi-modal-description, .fi-fo-field-wrp-helper-text, .fi-input-wrp-label, .fi-in-entry-helper-text, .fi-ta-empty-state-description) {
        color: var(--laundry-muted);
        overflow-wrap: break-word;
    }

    .fi-panel-admin .fi-header-subheading {
        max-width: 48rem;
        font-size: .875rem;
        line-height: 1.6;
        font-weight: 400;
    }

    .fi-panel-admin :is(.fi-section-header-description, .fi-fo-field-wrp-helper-text) {
        line-height: 1.6;
    }

    .fi-panel-admin :is(.fi-fo-field-wrp-label, .fi-in-entry-label, .fi-ta-header-cell-label, .fi-sidebar-item-label) {
        color: var(--laundry-label);
    }

    .fi-panel-admin :is(.fi-sidebar-group-label, .fi-sidebar-item-icon) {
        color: var(--laundry-muted);
    }

    .fi-panel-admin .fi-sidebar-item-active :is(.fi-sidebar-item-label, .fi-sidebar-item-icon) {
        color: var(--laundry-accent);
    }

    .fi-panel-admin :is(.fi-theme-switcher-btn, .fi-topbar-open-sidebar-btn .fi-icon-btn-icon, .fi-topbar-close-sidebar-btn .fi-icon-btn-icon) {
        color: var(--laundry-muted);
    }

    .fi-panel-admin .fi-theme-switcher-btn.fi-active {
        color: var(--laundry-accent);
    }

    .fi-panel-admin .fi-sidebar-item-active .fi-sidebar-item-button,
    .fi-panel-admin .fi-sidebar-item-button:hover {
        background-color: var(--laundry-surface-soft);
    }

    .fi-panel-admin :is(.fi-input-wrp, .fi-fo-textarea textarea) {
        background-color: var(--laundry-surface);
    }

    .fi-panel-admin .fi-input-wrp:not(.fi-invalid):not(:focus-within) {
        --tw-ring-color: var(--laundry-border);
    }

    .fi-panel-admin :is(.fi-input, .fi-select-input, .fi-fo-textarea textarea) {
        color: var(--laundry-text);
    }

    .fi-panel-admin :is(.fi-input, .fi-select-input, .fi-fo-textarea textarea)::placeholder {
        color: var(--laundry-muted);
    }

    .fi-panel-admin .fi-input-wrp.fi-disabled {
        background-color: var(--laundry-surface-soft);
    }

    .fi-panel-admin :is(.fi-input, .fi-select-input, .fi-fo-textarea textarea):disabled {
        color: var(--laundry-muted);
        -webkit-text-fill-color: var(--laundry-muted);
        opacity: 1;
    }

    .fi-panel-admin :is(.fi-section-content-ctn, .fi-ta-header, .fi-ta-header-toolbar, .fi-ta-content, .fi-ta-ctn thead, .fi-ta-row, .fi-ta-cell, .fi-ta-header-cell) {
        border-color: var(--laundry-border);
    }

    .fi-panel-admin .fi-ta-ctn thead {
        background-color: var(--laundry-surface-soft);
    }

    .fi-panel-admin .fi-ta-row:hover {
        background-color: var(--laundry-surface-soft);
    }

    /* Small status labels need a deeper shade against their pale light-mode backgrounds. */
    .fi-panel-admin .fi-badge.fi-color-success { --laundry-badge-text: var(--success-700); }
    .fi-panel-admin .fi-badge.fi-color-warning { --laundry-badge-text: var(--warning-700); }
    .fi-panel-admin .fi-badge.fi-color-danger { --laundry-badge-text: var(--danger-700); }
    .fi-panel-admin .fi-badge.fi-color-info { --laundry-badge-text: var(--info-700); }
    .fi-panel-admin .fi-badge.fi-color-primary { --laundry-badge-text: var(--primary-700); }

    html.fi:not(.dark) .fi-panel-admin .fi-badge:is(.fi-color-success, .fi-color-warning, .fi-color-danger, .fi-color-info, .fi-color-primary) {
        color: rgb(var(--laundry-badge-text));
    }

    html.fi:not(.dark) .fi-panel-admin .text-primary-600 {
        color: var(--laundry-accent);
    }

    .fi-panel-admin .chatbot-question {
        display: block;
        padding: .75rem;
        background-color: var(--laundry-surface);
        border: 1px solid var(--laundry-border);
        color: var(--laundry-text);
        font-size: 1rem;
        line-height: 1.5;
    }

    .fi-panel-admin .chatbot-question::placeholder,
    .fi-panel-admin .chatbot-sync-message {
        color: var(--laundry-muted);
    }

    .fi-panel-admin .chatbot-question:focus-visible {
        outline: 2px solid var(--laundry-accent);
        outline-offset: 2px;
    }
    @keyframes laundry-page-arrive { from { opacity:0; } to { opacity:1; } }
    @keyframes laundry-surface-arrive { from { opacity:0; translate:0 6px; } to { opacity:1; translate:0 0; } }
    .fi-panel-admin .fi-page { animation:laundry-page-arrive 180ms ease-out; }
    .fi-panel-admin .fi-sidebar { transition:transform 220ms cubic-bezier(.2,.7,.2,1),width 220ms ease; }
    .fi-panel-admin :is(.fi-sidebar-item-button,.fi-sidebar-group-button,.fi-btn,.fi-icon-btn,.fi-ta-row) { transition:background-color 140ms ease,color 140ms ease,box-shadow 140ms ease; }
    .fi-panel-admin :is(.fi-dropdown-panel,.fi-no-notifications,.fi-notification) { animation:laundry-surface-arrive 180ms ease-out; }
    .fi-panel-admin .fi-modal-window { transition-duration:200ms; transition-timing-function:cubic-bezier(.2,.7,.2,1); }
    @media (prefers-reduced-motion:reduce) {
        .fi-panel-admin *, .fi-panel-admin *::before,.fi-panel-admin *::after { animation-duration:.01ms!important; animation-iteration-count:1!important; transition-duration:.01ms!important; scroll-behavior:auto!important; }
    }
</style>
