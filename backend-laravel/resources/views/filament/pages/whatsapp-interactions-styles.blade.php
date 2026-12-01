<style id="wa-interactions-styles">
    .wa-chat-header .wa-chat-search-button { border-radius:50%; }
    .wa-chat-person .wa-contact-presence { color:var(--wa-green); font-size:12px; line-height:1.4; }
    .wa-avatar[type=button] { cursor:pointer; }
    .wa-avatar-viewer img { width:100%; max-width:620px; max-height:68dvh; margin:auto; object-fit:contain; border-radius:4px; }
    .wa-avatar-viewer p { text-align:center; color:var(--wa-muted); font-size:13px; margin-top:16px; }
    .wa-bubble { position:relative; }
    .wa-message-menu-button { position:absolute; right:4px; top:3px; width:25px; height:24px; display:flex; justify-content:center; align-items:center; border-radius:5px; color:var(--wa-muted); background:var(--wa-bg); opacity:0; z-index:1; }
    .is-outbound .wa-message-menu-button { background:var(--wa-bubble); }
    .wa-message-menu-button svg { width:16px; height:16px; }
    .wa-bubble:hover .wa-message-menu-button,.wa-bubble:focus-within .wa-message-menu-button { opacity:1; }
    .wa-message-author { padding-right:22px; }
    .wa-bubble:has(.wa-audio) { min-width:min(330px,90%); }
    .wa-bubble:has(.wa-document) { padding-top:20px; }
    .wa-message-menu { position:fixed; width:264px; max-width:calc(100vw - 16px); max-height:calc(100dvh - 16px); overflow:auto; border:1px solid var(--wa-line); border-radius:12px; background:var(--wa-bg); box-shadow:0 6px 28px #00000024; z-index:70; }
    .wa-reaction-picker { display:flex; justify-content:space-between; align-items:center; padding:7px 8px; gap:2px; border-bottom:1px solid var(--wa-line); }
    .wa-reaction-picker button,.wa-extra-emoji button { display:flex; align-items:center; justify-content:center; border-radius:50%; width:33px; height:36px; font-size:22px; line-height:1; }
    .wa-reaction-picker button:last-child { color:var(--wa-muted); }
    .wa-reaction-picker svg { width:18px; height:18px; }
    .wa-extra-emoji { display:grid; grid-template-columns:repeat(6,1fr); padding:8px; gap:3px; }
    .wa-message-menu-items { padding:5px; }
    .wa-message-menu-items>button,.wa-message-menu-items>a { display:flex; align-items:center; gap:13px; width:100%; min-height:40px; padding:9px 13px; border-radius:7px; font-size:13px; text-align:left; }
    .wa-message-menu-items svg { width:17px; height:17px; color:var(--wa-muted); }
    .wa-message-menu-items .wa-menu-delete { color:var(--wa-danger); border-top:1px solid var(--wa-line); border-radius:0 0 7px 7px; margin-top:3px; }
    .wa-menu-delete svg { color:var(--wa-danger); }
    .wa-quoted-message { display:flex; flex-direction:column; width:100%; border-left:3px solid var(--wa-green); background:var(--wa-soft); border-radius:5px; padding:7px 10px; margin:3px 0 8px; text-align:left; max-width:100%; }
    .is-outbound .wa-quoted-message { background:#00000006; }
    .dark .is-outbound .wa-quoted-message { background:#ffffff08; }
    .wa-quoted-message strong { color:var(--wa-green); font-size:12px; font-weight:600; }
    .wa-quoted-message span { color:var(--wa-muted); font-size:12px; display:-webkit-box; -webkit-line-clamp:2; -webkit-box-orient:vertical; overflow:hidden; overflow-wrap:anywhere; }
    .wa-quoted-message:disabled { opacity:1; cursor:default; }
    .wa-reply-preview { display:flex; gap:10px; align-items:center; padding:9px 8px 9px 12px; border-left:3px solid var(--wa-green); border-radius:6px; background:var(--wa-bg); margin-bottom:7px; }
    .wa-reply-preview>svg { width:19px; height:19px; color:var(--wa-muted); }
    .wa-reply-preview>div { flex:1; min-width:0; }
    .wa-reply-preview strong { display:block; font-size:12px; color:var(--wa-green); font-weight:600; }
    .wa-reply-preview span { display:block; overflow:hidden; white-space:nowrap; text-overflow:ellipsis; font-size:12px; color:var(--wa-muted); }
    .wa-message-reactions { display:flex; gap:4px; justify-content:flex-start; margin:5px 0 0; }
    .wa-message-reactions button { display:inline-flex; align-items:center; gap:3px; background:var(--wa-bg); border:1px solid var(--wa-line); border-radius:15px; padding:2px 6px; min-height:26px; font-size:15px; box-shadow:0 1px 2px #0000000a; }
    .wa-message-reactions button.is-mine { border-color:var(--wa-green); background:var(--wa-green-soft); }
    .wa-message-reactions small { font-size:11px; color:var(--wa-muted); }
    .wa-forwarded-label,.wa-deleted-message { display:flex; align-items:center; gap:5px; color:var(--wa-muted); font-style:italic; }
    .wa-forwarded-label { font-size:11px; margin-bottom:4px; padding-right:24px; }
    .wa-forwarded-label svg,.wa-deleted-message svg { width:14px; height:14px; }
    .wa-pinned-strip { display:flex; flex-wrap:wrap; padding:7px 16px; gap:5px 16px; background:var(--wa-soft); border-bottom:1px solid var(--wa-line); }
    .wa-pinned-strip button { display:flex; align-items:center; gap:7px; min-width:0; max-width:100%; color:var(--wa-muted); font-size:12px; }
    .wa-pinned-strip svg { width:15px; height:15px; color:var(--wa-green); }
    .wa-pinned-strip span { overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
    .wa-message-meta>svg { width:12px; height:12px; }
    .wa-return-latest { display:flex; justify-content:center; align-items:center; gap:6px; min-height:35px; flex-shrink:0; background:var(--wa-bg); border-top:1px solid var(--wa-line); color:var(--wa-green); font-size:12px; }
    .wa-return-latest svg { width:15px; height:15px; }
    .wa-message-highlight .wa-bubble { outline:2px solid var(--wa-green); outline-offset:3px; }
    .wa-message-search { position:absolute; top:var(--wa-chat-header-height,64px); bottom:0; right:0; width:340px; max-width:100%; background:var(--wa-bg); border-left:1px solid var(--wa-line); box-shadow:-6px 0 24px #0000000d; z-index:40; display:flex; flex-direction:column; }
    .wa-message-search-heading { display:flex; align-items:center; justify-content:space-between; padding:10px 12px 10px 18px; }
    .wa-message-search-heading h3 { font-size:14px; font-weight:600; }
    .wa-message-search .wa-search { margin:0 14px; flex-shrink:0; }
    .wa-message-search input { font-size:12px; }
    .wa-search-note { padding:12px 18px; font-size:12px; color:var(--wa-muted); }
    .wa-search-results { overflow:auto; flex:1; min-height:0; }
    .wa-search-results button { display:block; width:100%; padding:13px 18px; border-bottom:1px solid var(--wa-line); text-align:left; }
    .wa-search-results time { display:block; font-size:11px; color:var(--wa-green); margin-bottom:4px; }
    .wa-search-results span { font-size:13px; color:var(--wa-text); overflow-wrap:anywhere; }
    .wa-replies-menu { width:285px; max-width:calc(100vw - 32px); bottom:45px; border-radius:10px; padding:6px; }
    .wa-replies-heading { display:flex; align-items:center; justify-content:space-between; padding:6px 8px 9px; border-bottom:1px solid var(--wa-line); font-size:12px; color:var(--wa-muted); }
    .wa-replies-heading>button { display:flex; align-items:center; gap:4px; padding:4px 6px; border-radius:4px; width:auto; min-height:28px; color:var(--wa-green); }
    .wa-replies-heading svg { width:14px; height:14px; }
    .wa-replies-options { max-height:260px; overflow:auto; }
    .wa-replies-options>button { display:block; padding:9px 10px; text-align:left; width:100%; border-radius:5px; font-size:13px; }
    .wa-replies-options small { display:block; color:var(--wa-muted); font-size:11px; margin-top:2px; }
    .wa-replies-menu .wa-replies-help { font-size:10px; padding:8px 10px 4px; border-top:1px solid var(--wa-line); }
    .wa-reply-manager { display:grid; grid-template-columns:240px minmax(0,1fr); gap:24px; }
    .wa-reply-library { max-height:420px; overflow:auto; }
    .wa-reply-library>.wa-label-action { width:100%; margin-bottom:12px; justify-content:center; }
    .wa-reply-library-item { display:flex; align-items:center; border-bottom:1px solid var(--wa-line); border-radius:5px; }
    .wa-reply-library-item.is-active { background:var(--wa-green-soft); }
    .wa-reply-library-item>button:first-child { flex:1; min-width:0; padding:10px; text-align:left; }
    .wa-reply-library-item strong { display:block; font-size:13px; font-weight:500; overflow-wrap:anywhere; }
    .wa-reply-library-item small { display:block; font-size:11px; color:var(--wa-muted); margin-top:3px; }
    .wa-reply-library-item .wa-icon-button { width:30px; height:36px; }
    .wa-reply-library-item svg { width:16px; height:16px; }
    .wa-reply-editor h3 { font-size:14px; font-weight:600; margin-bottom:10px; }
    .wa-modal-form textarea { width:100%; border:1px solid var(--wa-line); border-radius:6px; background:var(--wa-bg); color:var(--wa-text); font-size:13px; padding:10px 12px; resize:vertical; }
    .wa-forward-contacts { max-height:220px; overflow:auto; margin:8px 0 16px; border:1px solid var(--wa-line); border-radius:7px; }
    .wa-modal-form .wa-forward-contact { display:flex; align-items:center; gap:11px; margin:0; padding:10px 12px; border-bottom:1px solid var(--wa-line); cursor:pointer; }
    .wa-forward-contact:last-child { border-bottom:0; }
    .wa-forward-contact strong { font-size:13px; font-weight:500; }
    .wa-forward-contact small { display:block; font-size:11px; color:var(--wa-muted); margin-top:2px; }
    .wa-modal-form .wa-forward-contact input,.wa-modal-form .wa-checkbox-label input { width:16px; height:16px; accent-color:var(--wa-green); margin:0; flex-shrink:0; }
    .wa-modal-form .wa-checkbox-label { display:flex; align-items:center; gap:10px; }
    @media (hover:hover) {
        .wa-message-menu-items>button:hover,.wa-message-menu-items>a:hover,.wa-reaction-picker button:hover,.wa-extra-emoji button:hover,.wa-replies-options>button:hover,.wa-search-results button:hover { background:var(--wa-soft); }
        .wa-chat-search-button:hover { background:var(--wa-soft); }
    }
    @media (pointer:coarse) { .wa-message-menu-button { opacity:1; width:30px; height:28px; } .wa-message-menu-items>button,.wa-message-menu-items>a { min-height:44px; } }
    @media (max-width:767px) {
        .wa-chat-header { gap:8px; }
        .wa-bubble { max-width:92%; }
        .wa-message-menu-button { opacity:1; }
        .wa-message-search { width:100%; }
        .wa-reply-manager { grid-template-columns:1fr; gap:18px; }
        .wa-reply-library { max-height:170px; border-bottom:1px solid var(--wa-line); padding-bottom:8px; }
        .wa-replies-menu { left:-44px; bottom:54px; }
        .wa-replies-options>button { min-height:44px; }
        .wa-composer.is-locked .wa-quick-replies { display:block; }
        .wa-pinned-strip { padding:7px 10px; }
    }
</style>
