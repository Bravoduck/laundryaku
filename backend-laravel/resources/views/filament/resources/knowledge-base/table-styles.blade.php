<style>
    .fi-resource-knowledge-bases .fi-header-subheading {
        max-width: 48rem;
        font-size: 0.875rem;
        line-height: 1.5;
    }

    .fi-resource-knowledge-bases .fi-ta-table {
        width: 100%;
        table-layout: fixed;
    }

    .fi-resource-knowledge-bases .fi-ta-selection-cell {
        width: 3.5rem;
        padding-inline: 0;
        vertical-align: middle;
    }

    .fi-resource-knowledge-bases .fi-ta-selection-cell > div {
        display: flex;
        align-items: center;
        justify-content: center;
        min-height: 3rem;
        padding: 0.375rem;
    }

    .fi-resource-knowledge-bases .fi-ta-selection-cell label {
        align-items: center;
        justify-content: center;
        width: 2.75rem;
        height: 2.75rem;
        border-radius: 0.5rem;
        cursor: pointer;
    }

    .fi-resource-knowledge-bases .fi-ta-header-cell {
        padding: 0.875rem 1rem;
        vertical-align: middle;
    }

    .fi-resource-knowledge-bases .fi-ta-cell:not(.fi-ta-selection-cell) {
        padding-inline: 0;
        vertical-align: middle;
    }

    .fi-resource-knowledge-bases .fi-ta-text {
        padding: 1rem;
        overflow-wrap: anywhere;
    }

    .fi-resource-knowledge-bases .fi-ta-row:has(input[type="checkbox"]:checked) {
        background-color: rgb(245 158 11 / 0.08);
    }

    .fi-resource-knowledge-bases .fi-ta-selection-indicator {
        gap: 0.75rem;
        padding-block: 0.75rem;
    }

    .fi-resource-knowledge-bases .fi-ta-selection-indicator > div:last-child,
    .fi-resource-knowledge-bases .fi-ta-selection-indicator > div:last-child > div {
        flex-wrap: wrap;
        gap: 0.5rem 0.75rem;
    }

    @media (max-width: 1279px) {
        .fi-resource-knowledge-bases .fi-ta-text,
        .fi-resource-knowledge-bases .fi-ta-header-cell {
            padding-inline: 0.75rem;
        }
    }

    @media (min-width: 640px) and (max-width: 1439px) {
        .fi-resource-knowledge-bases .fi-header {
            flex-direction: column;
            align-items: flex-start;
        }

        .fi-resource-knowledge-bases .fi-header > div:last-child {
            margin-top: 0;
        }
    }

    @media (max-width: 639px) {
        .fi-resource-knowledge-bases .fi-ta-header-toolbar {
            flex-wrap: wrap;
            row-gap: 0.75rem;
        }

        .fi-resource-knowledge-bases .fi-ta-header-toolbar > div:last-child {
            flex: 1 1 14rem;
            min-width: 0;
        }

        .fi-resource-knowledge-bases .fi-ta-search-field {
            width: 100%;
        }
    }
</style>
