<style id="wa-inbox-styles">
    .wa {
        --wa-bg:#ffffff; --wa-soft:#f6f7f8; --wa-chat:#f0f2f4; --wa-line:#e3e6e8;
        --wa-text:#242a30; --wa-muted:#66717c; --wa-green:#087e5a; --wa-green-soft:#eaf4ef;
        --wa-bubble:#e2f1e8; --wa-danger:#b54236; --wa-focus:#8a929b;
        color:var(--wa-text); font-size:14px; line-height:1.5; color-scheme:light;
    }
    .dark .wa {
        --wa-bg:#202225; --wa-soft:#272a2e; --wa-chat:#191b1e; --wa-line:#363a40;
        --wa-text:#edf0f3; --wa-muted:#a8afb8; --wa-green:#67d4ad; --wa-green-soft:#293b34;
        --wa-bubble:#29483b; --wa-danger:#f4a49b; --wa-focus:#a8afb8; color-scheme:dark;
    }
    .fi-page:has(.wa) { gap:18px; }
    .fi-page:has(.wa) > section { row-gap:18px; padding-bottom:0; }
    .fi-page:has(.wa) .fi-header-heading { font-size:24px; }
    .wa [x-cloak] { display:none !important; }
    .wa button,.wa input,.wa textarea,.wa a { -webkit-tap-highlight-color:transparent; }
    .wa button { cursor:pointer; }
    .wa button:disabled { cursor:not-allowed; opacity:.5; }
    .wa button:focus-visible,.wa a:focus-visible { outline:2px solid var(--wa-focus); outline-offset:3px; }
    .wa input:focus,.wa textarea:focus { --tw-ring-color:transparent; --tw-ring-shadow:0 0 #0000; box-shadow:none; outline:none; border-color:var(--wa-focus); }
    .wa input:focus-visible,.wa textarea:focus-visible { outline:2px solid var(--wa-focus); outline-offset:2px; box-shadow:none; }
    .wa input::placeholder,.wa textarea::placeholder { color:var(--wa-muted); opacity:.8; }
    .wa svg { width:20px; height:20px; flex-shrink:0; }
    .wa-topline { display:flex; align-items:center; justify-content:space-between; gap:12px; padding:0 0 14px; font-size:13px; color:var(--wa-muted); }
    .wa-topline-copy { display:flex; align-items:center; gap:8px; flex-wrap:wrap; }
    .wa-live-dot { display:inline-block; width:7px; height:7px; border-radius:50%; background:#cf9635; flex-shrink:0; }
    .wa-live-dot.is-connected { background:#21a574; }
    .wa-outlet-number { border-left:1px solid var(--wa-line); padding-left:10px; font-variant-numeric:tabular-nums; }
    .wa-workspace { display:flex; height:var(--wa-height,calc(100dvh - 225px)); min-height:320px; border:1px solid var(--wa-line); border-radius:8px; overflow:hidden; background:var(--wa-bg); position:relative; }
    .wa-list { width:320px; flex-shrink:0; display:flex; flex-direction:column; border-right:1px solid var(--wa-line); min-height:0; }
    .wa-list-heading { display:flex; align-items:center; justify-content:space-between; padding:18px 18px 14px; }
    .wa-list-heading h2 { font-size:18px; font-weight:600; }
    .wa-mobile-title,.wa-composer-lock { display:none; }
    .wa-icon-button { width:36px; height:36px; display:inline-flex; align-items:center; justify-content:center; border-radius:6px; color:var(--wa-muted); flex-shrink:0; }
    .wa-new-button { color:var(--wa-green); border:1px solid var(--wa-line); }
    .wa-search { margin:0 16px; padding:0 10px; display:flex; align-items:center; gap:8px; border:1px solid var(--wa-line); border-radius:6px; background:var(--wa-soft); }
    .wa-search svg { width:17px; height:17px; color:var(--wa-muted); }
    .wa-search input { width:100%; min-width:0; font-size:13px; padding:10px 0; border:0; background:transparent; color:var(--wa-text); box-shadow:none; }
    .wa-search input:focus { outline:none; box-shadow:none; }
    .wa-search:focus-within { border-color:var(--wa-focus); box-shadow:0 0 0 1px var(--wa-focus); }
    .wa-search-loading { display:flex; }
    .wa-filters { display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); gap:4px; padding:12px 12px 14px; border-bottom:1px solid var(--wa-line); flex-shrink:0; }
    .wa-filter { padding:6px 3px; border-radius:5px; color:var(--wa-muted); font-size:12px; font-weight:500; line-height:1.35; min-height:36px; }
    .wa-filter.is-active { background:var(--wa-green-soft); color:var(--wa-green); font-weight:600; }
    .wa-conversations { flex:1; min-height:0; overflow:auto; scrollbar-width:thin; }
    .wa-conversation { display:flex; align-items:flex-start; gap:12px; width:100%; text-align:left; padding:15px 16px; border-bottom:1px solid var(--wa-line); position:relative; }
    .wa-conversation.is-selected { background:var(--wa-green-soft); }
    .wa-conversation.is-selected::before { content:''; position:absolute; left:0; top:0; bottom:0; width:3px; background:var(--wa-green); }
    .wa-avatar { width:40px; height:40px; display:inline-flex; align-items:center; justify-content:center; border-radius:50%; flex-shrink:0; font-size:16px; font-weight:600; background:var(--wa-soft); color:var(--wa-muted); border:1px solid var(--wa-line); }
    .wa-avatar svg { width:21px; height:21px; }
    .wa-conversation-content { display:block; min-width:0; flex:1; }
    .wa-conversation-title,.wa-conversation-preview { display:flex; gap:8px; align-items:center; justify-content:space-between; }
    .wa-conversation-title>span { overflow:hidden; text-overflow:ellipsis; white-space:nowrap; font-size:14px; font-weight:500; }
    .wa-conversation-title time { font-size:11px; color:var(--wa-muted); flex-shrink:0; font-weight:400; }
    .wa-conversation-preview { margin-top:4px; min-height:20px; }
    .wa-conversation-preview>span:first-child { overflow:hidden; text-overflow:ellipsis; white-space:nowrap; font-size:13px; color:var(--wa-muted); }
    .wa-contact-phone { display:block; font-size:12px; color:var(--wa-muted); margin-top:4px; }
    .wa-conversation.is-unread .wa-conversation-title>span { font-weight:600; }
    .wa-conversation.is-unread time { color:var(--wa-green); }
    .wa-unread { min-width:20px; height:20px; border-radius:10px; padding:0 5px; display:inline-flex; align-items:center; justify-content:center; font-size:11px; background:#087e5a; color:#fff; flex-shrink:0; }
    .wa-assignee-mini { display:flex; gap:4px; align-items:center; margin-top:5px; font-size:11px; color:var(--wa-muted); }
    .wa-assignee-mini svg { width:13px; height:13px; }
    .wa-list-footer { padding:12px 16px; display:flex; gap:7px; align-items:center; border-top:1px solid var(--wa-line); font-size:11px; color:var(--wa-muted); }
    .wa-list-footer svg { width:13px; height:13px; }
    .wa-list-empty { padding:40px 24px; text-align:center; }
    .wa-list-empty h3 { margin:15px 0 7px; font-size:14px; font-weight:600; }
    .wa-list-empty p { font-size:13px; line-height:1.7; color:var(--wa-muted); }
    .wa-list-empty .wa-text-action { margin-top:18px; }
    .wa-empty-icon { display:inline-flex; align-items:center; justify-content:center; width:48px; height:48px; border-radius:8px; background:var(--wa-soft); color:var(--wa-muted); }
    .wa-empty-icon svg { width:24px; height:24px; }
    .wa-chat { flex:1; min-width:0; display:flex; flex-direction:column; position:relative; }
    .wa-chat-header { display:flex; align-items:center; gap:12px; padding:14px 20px; border-bottom:1px solid var(--wa-line); flex-shrink:0; }
    .wa-chat-person { min-width:0; flex:1; }
    .wa-chat-person h2 { font-size:15px; font-weight:600; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
    .wa-chat-person>span { display:block; font-size:12px; color:var(--wa-muted); overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
    .wa-back-button { display:none; }
    .wa-details-button { width:auto; gap:7px; padding:0 10px; border:1px solid var(--wa-line); font-size:12px; }
    .wa-details-button svg { width:18px; height:18px; }
    .wa-handoff { display:flex; justify-content:space-between; align-items:center; gap:10px; padding:10px 20px; background:var(--wa-soft); border-bottom:1px solid var(--wa-line); flex-shrink:0; }
    .wa-handoff>div { display:flex; gap:9px; align-items:center; min-width:0; }
    .wa-handoff svg { width:18px; height:18px; color:var(--wa-muted); }
    .wa-handoff span { font-size:13px; font-weight:500; }
    .wa-handoff small { display:block; font-size:12px; font-weight:400; color:var(--wa-muted); margin-top:1px; }
    .wa-handoff { flex-wrap:wrap; }
    .wa-handoff-toggle { display:none; }
    .wa-handoff-controls { position:relative; }
    .wa-handoff .wa-handoff-actions { display:flex; flex-wrap:wrap; gap:8px 12px; }
    .wa-extend { font-size:12px; padding:6px 8px; border:1px solid var(--wa-line); border-radius:5px; }
    .wa-countdown>span { font-size:12px; font-variant-numeric:tabular-nums; }
    .wa-countdown.is-warning,.wa-countdown.is-warning>span { color:#a05b00; }
    .dark .wa-countdown.is-warning,.dark .wa-countdown.is-warning>span { color:#f4c46b; }
    .wa-clock-warning { display:block; font-weight:400!important; }
    .wa-handoff-alert { display:flex; gap:8px; padding:8px 20px; font-size:12px; line-height:1.5; border-bottom:1px solid var(--wa-line); flex-shrink:0; }
    .wa-handoff-alert { background:#fff4dc; color:#795000; }
    .dark .wa-handoff-alert { background:#40331f; color:#f4d391; }
    .wa-handoff-alert svg { width:16px; height:16px; flex-shrink:0; margin-top:1px; }
    .wa-attention-mini { display:block; font-size:11px; margin-top:3px; color:#a05b00; }
    .dark .wa-attention-mini { color:#f4c46b; }
    @media(max-width:767px) {
        .wa-handoff .wa-handoff-actions { width:100%; gap:6px 10px; }
        .wa-handoff-alert { padding:6px 10px; font-size:11px; }
        .wa-extend { font-size:11px; padding:5px 6px; }
    }
    .wa-claim { font-size:12px; font-weight:600; color:#fff; background:#087e5a; border-radius:5px; padding:8px 12px; white-space:nowrap; }
    .wa-text-action { color:var(--wa-green); font-size:12px; font-weight:500; white-space:nowrap; }
    .wa-transcript { flex:1; min-height:0; overflow:auto; padding:20px 28px; background:var(--wa-chat); scrollbar-width:thin; overscroll-behavior:contain; }
    .wa-day { display:flex; justify-content:center; padding:2px 0 20px; }
    .wa-day span { font-size:11px; color:var(--wa-muted); background:var(--wa-bg); padding:4px 10px; border:1px solid var(--wa-line); border-radius:5px; }
    .wa-message-row { display:flex; margin-bottom:12px; }
    .wa-message-row.is-outbound { justify-content:flex-end; }
    .wa-bubble { max-width:min(85%,600px); background:var(--wa-bg); padding:10px 13px 7px; border-radius:0 8px 8px 8px; min-width:80px; border:1px solid var(--wa-line); }
    .is-outbound .wa-bubble { background:var(--wa-bubble); border-color:transparent; border-radius:8px 0 8px 8px; }
    .wa-bubble p { font-size:14px; line-height:1.65; white-space:pre-wrap; overflow-wrap:anywhere; }
    .wa-message-author { display:block; font-size:11px; font-weight:500; color:var(--wa-green); margin-bottom:4px; }
    .wa-message-meta { display:flex; gap:5px; align-items:center; justify-content:flex-end; font-size:11px; color:var(--wa-muted); margin-top:4px; }
    .wa-delivery { display:flex; }
    .wa-delivery svg { width:14px; height:14px; }
    .wa-second-check { margin-left:-7px; }
    .wa-delivery.is-read { color:#398ab4; }
    .wa-send-failure { display:flex; align-items:center; gap:15px; font-size:12px; color:var(--wa-danger); margin-top:8px; }
    .wa-send-failure button { font-weight:600; text-decoration:underline; }
    .wa-attachment-label { display:flex; align-items:center; gap:5px; color:var(--wa-muted); font-size:12px; margin-bottom:6px; }
    .wa-attachment-label svg { width:15px; height:15px; }
    .wa-bubble.is-failed { border:1px solid var(--wa-danger); }
    .wa-load-earlier { display:block; margin:0 auto 20px; background:var(--wa-bg); color:var(--wa-green); padding:8px 12px; font-size:12px; border:1px solid var(--wa-line); border-radius:5px; }
    .wa-new-message-jump { position:absolute; bottom:calc(var(--wa-composer-height,145px) + 12px); left:50%; transform:translateX(-50%); display:flex; gap:6px; align-items:center; padding:8px 12px; border:1px solid var(--wa-line); border-radius:6px; background:var(--wa-bg); color:var(--wa-green); font-size:12px; }
    .wa-new-message-jump svg { width:15px; height:15px; }
    .wa-chat-empty { display:flex; align-items:center; justify-content:center; flex-direction:column; min-height:100%; padding:30px; text-align:center; }
    .wa-chat-empty h3 { margin:16px 0 8px; font-size:15px; font-weight:600; }
    .wa-chat-empty p { font-size:13px; line-height:1.7; color:var(--wa-muted); }
    .wa-composer { padding:12px 20px; border-top:1px solid var(--wa-line); flex-shrink:0; background:var(--wa-bg); }
    .wa-composer-tools { display:flex; justify-content:space-between; gap:8px; margin-bottom:10px; }
    .wa-link-button { display:inline-flex; gap:6px; align-items:center; font-size:12px; font-weight:500; color:var(--wa-muted); min-height:24px; }
    .wa-link-button svg { width:16px; height:16px; }
    .wa-link-button svg:last-child:not(:first-child) { width:13px; height:13px; }
    .wa-complete { color:var(--wa-green); }
    .wa-quick-replies { position:relative; }
    .wa-replies-menu { position:absolute; bottom:32px; left:0; width:250px; padding:6px; border-radius:6px; border:1px solid var(--wa-line); background:var(--wa-bg); box-shadow:0 6px 20px #0002; z-index:10; }
    .wa-replies-menu>span { display:block; padding:7px 10px; font-size:12px; color:var(--wa-muted); }
    .wa-replies-menu button { display:block; width:100%; padding:9px 10px; font-size:13px; text-align:left; border-radius:4px; }
    .wa-replies-menu button small { display:block; font-size:11px; color:var(--wa-muted); }
    .wa-compose-form { display:flex; gap:12px; align-items:flex-end; padding:10px 10px 10px 13px; border:1px solid var(--wa-line); border-radius:6px; background:var(--wa-soft); }
    .wa-compose-form:focus-within { border-color:var(--wa-focus); box-shadow:0 0 0 1px var(--wa-focus); }
    .wa-compose-form textarea { width:100%; min-width:0; resize:none; border:0; box-shadow:none; background:transparent; font-size:14px; line-height:1.6; padding:2px 0; color:var(--wa-text); max-height:150px; }
    .wa-compose-form textarea:focus { outline:none; box-shadow:none; }
    .wa-send-button { width:36px; height:36px; flex-shrink:0; display:flex; align-items:center; justify-content:center; border-radius:5px; color:white; background:#087e5a; }
    .wa-send-button svg { width:19px; height:19px; }
    .wa-compose-hint { display:flex; justify-content:space-between; font-size:11px; color:var(--wa-muted); padding-top:7px; gap:10px; }
    .wa-offline-hint { display:flex; gap:6px; align-items:center; font-size:12px; color:var(--wa-danger); margin-bottom:8px; }
    .wa-offline-hint svg { width:15px; height:15px; }
    .wa-error { color:var(--wa-danger); font-size:12px; line-height:1.7; margin-top:8px; }
    .wa-inline-error { padding:5px 20px; }
    .wa-welcome { display:flex; align-items:center; justify-content:center; flex-direction:column; height:100%; text-align:center; padding:32px; background:var(--wa-chat); }
    .wa-welcome-icon { color:var(--wa-muted); margin-bottom:18px; }
    .wa-welcome-icon svg { width:42px; height:42px; }
    .wa-welcome h2 { font-size:20px; font-weight:600; }
    .wa-welcome p { font-size:14px; line-height:1.7; color:var(--wa-muted); margin-top:10px; }
    .wa-primary { display:inline-flex; gap:8px; align-items:center; font-size:13px; font-weight:500; padding:10px 15px; border-radius:5px; background:#087e5a; color:#fff; margin-top:20px; }
    .wa-primary svg { width:17px; height:17px; }
    .wa-welcome-note { display:flex; align-items:center; gap:6px; color:var(--wa-muted); font-size:12px; margin-top:36px; }
    .wa-welcome-note svg { width:15px; height:15px; }
    .wa-details { width:310px; flex-shrink:0; background:var(--wa-bg); border-left:1px solid var(--wa-line); overflow:auto; scrollbar-width:thin; z-index:20; }
    .wa-details-heading { display:flex; justify-content:space-between; align-items:center; padding:17px 18px; border-bottom:1px solid var(--wa-line); }
    .wa-details-heading h2 { font-size:14px; font-weight:600; }
    .wa-details-heading .wa-icon-button { width:30px; height:30px; }
    .wa-customer-card { text-align:center; padding:24px 18px; margin-bottom:20px; border-bottom:1px solid var(--wa-line); }
    .wa-avatar-large { width:56px; height:56px; font-size:21px; }
    .wa-customer-card h3 { font-weight:600; font-size:16px; margin-top:12px; overflow-wrap:anywhere; user-select:text; }
    .wa-customer-phone { font-size:13px; color:var(--wa-muted); margin-top:4px; font-variant-numeric:tabular-nums; user-select:text; }
    .wa-contact-actions { display:flex; justify-content:center; gap:8px; flex-wrap:wrap; margin-top:18px; }
    .wa-copy-status { display:block; font-size:12px; color:var(--wa-muted); margin-top:8px; }
    .wa-label-action { display:inline-flex; align-items:center; justify-content:center; gap:6px; color:var(--wa-text); font-size:12px; border:1px solid var(--wa-line); padding:8px 10px; min-height:36px; border-radius:6px; }
    .wa-label-action svg { width:15px; height:15px; }
    .wa-order-heading { display:flex; justify-content:space-between; align-items:center; padding:0 18px 12px; }
    .wa-order-heading h3 { font-size:13px; font-weight:600; }
    .wa-order-heading>span { font-size:12px; color:var(--wa-muted); }
    .wa-order-list { padding:0 16px; }
    .wa-order-card { padding:13px; border:1px solid var(--wa-line); border-radius:6px; margin-bottom:12px; }
    .wa-order-card>div:first-child { display:flex; justify-content:space-between; align-items:center; gap:6px; }
    .wa-order-number { font-size:12px; font-weight:600; }
    .wa-order-card time { font-size:11px; color:var(--wa-muted); }
    .wa-order-status { display:inline-block; font-size:11px; background:var(--wa-soft); color:var(--wa-muted); border-radius:4px; padding:3px 6px; margin-top:8px; }
    .wa-order-status.is-ready { background:var(--wa-green-soft); color:var(--wa-green); }
    .wa-order-card>p { font-size:13px; color:var(--wa-muted); margin-top:8px; }
    .wa-order-card .wa-order-customer { display:flex; align-items:center; gap:5px; color:var(--wa-text); overflow-wrap:anywhere; }
    .wa-order-customer svg { width:14px; height:14px; }
    .wa-order-payment { display:flex; justify-content:space-between; gap:6px; align-items:center; margin-top:8px; }
    .wa-order-payment strong { font-size:14px; font-weight:600; }
    .wa-order-payment>span { font-size:11px; color:var(--wa-danger); }
    .wa-order-payment .is-paid { color:var(--wa-green); }
    .wa-order-actions { display:flex; align-items:center; justify-content:space-between; border-top:1px solid var(--wa-line); padding-top:10px; margin-top:12px; color:var(--wa-green); }
    .wa-order-actions>a { display:inline-flex; gap:6px; align-items:center; font-size:12px; font-weight:500; }
    .wa-order-actions>a svg { width:14px; height:14px; }
    .wa-order-actions>button { padding:4px; border-radius:4px; }
    .wa-order-actions>button svg { width:17px; height:17px; }
    .wa-details-note { display:flex; gap:6px; padding:8px 18px 20px; font-size:12px; line-height:1.6; color:var(--wa-muted); }
    .wa-details-note svg { width:15px; height:15px; margin-top:2px; }
    .wa-no-orders { text-align:center; color:var(--wa-muted); padding:20px 10px; font-size:13px; line-height:1.7; }
    .wa-no-orders svg { width:28px; height:28px; margin:0 auto 12px; }
    .wa-details-overlay { display:none; }
    .wa-modal-form label { display:block; font-size:14px; font-weight:500; margin-top:18px; margin-bottom:7px; }
    .wa-modal-form label>span { color:var(--wa-muted); font-weight:400; }
    .wa-modal-form input { display:block; width:100%; border:1px solid var(--wa-line); border-radius:6px; background:var(--wa-soft); color:var(--wa-text); font-size:14px; padding:10px 12px; }
    .wa-field-hint { font-size:12px; color:var(--wa-muted); margin-top:7px; line-height:1.6; }
    .wa-modal-actions { display:flex; justify-content:flex-end; gap:10px; margin-top:24px; flex-wrap:wrap; }
    .wa-spin { animation:wa-spin 1s linear infinite; }
    @keyframes wa-spin { to { transform:rotate(360deg); } }
    @media (max-width:1439px) {
        .wa-details { position:absolute; top:0; right:0; bottom:0; width:310px; box-shadow:-6px 0 20px #0002; }
        .wa-details-overlay { display:block; position:absolute; inset:0; background:#0005; z-index:15; }
        .wa-list { width:300px; }
        .wa-transcript { padding:18px 20px; }
    }
    @media (max-width:1535px) { .wa-list { width:300px; } }
    @media (max-width:1199px) {
        .wa-list { width:280px; }
        .wa-chat-header,.wa-handoff { padding-left:16px; padding-right:16px; }
        .wa-details-button>span { display:none; }
        .wa-details-button { width:36px; padding:0; }
        .wa-transcript { padding:16px; }
        .wa-composer { padding:12px 16px; }
    }
    @media (max-width:767px), (max-width:1023px) and (pointer:coarse) {
        html:has(.wa),body:has(.wa) { overflow:hidden; overscroll-behavior:none; }
        .fi-layout:has(.wa) { min-height:0; height:100dvh; overflow:hidden; }
        .fi-main:has(.wa) { padding:0; min-height:0; }
        .fi-page:has(.wa) .fi-header { display:none; }
        .fi-page:has(.wa) > section { padding:0; row-gap:0; }
        .wa-topline { font-size:12px; padding:0 16px; min-height:44px; margin:0; background:var(--wa-bg); border-bottom:1px solid var(--wa-line); }
        .wa-topline>.wa-link-button { min-height:44px; flex-shrink:0; }
        .wa-outlet-number { display:none; }
        .wa-workspace { border:0; border-radius:0; min-height:0; margin-top:var(--wa-viewport-offset,0px); }
        .wa-desktop-title { display:none; }
        .wa-mobile-title { display:inline; }
        .wa-list { width:100%; border-right:0; }
        .wa-chat { display:none; }
        .wa-has-chat .wa-list { display:none; }
        .wa-has-chat .wa-chat { display:flex; width:100%; }
        .wa-list-heading { padding:12px 16px 8px; }
        .wa-list-heading h2 { font-size:21px; font-weight:600; }
        .wa-search { min-height:44px; }
        .wa-search input { font-size:16px; padding:10px 0; }
        .wa-filters { grid-template-columns:repeat(4,minmax(0,1fr)); gap:5px; padding:10px 12px; }
        .wa-filter { min-height:44px; font-size:12px; padding:6px 4px; }
        .wa-icon-button,.wa-new-button { width:44px; height:44px; min-height:44px; min-width:44px; }
        .wa-conversation { padding:15px 16px; gap:12px; }
        .wa-conversation-title>span { font-size:15px; }
        .wa-conversation-preview>span:first-child { font-size:13px; }
        .wa-contact-phone { margin-top:3px; font-variant-numeric:tabular-nums; }
        .wa-conversations,.wa-transcript,.wa-details { -webkit-overflow-scrolling:touch; scrollbar-width:none; overscroll-behavior:contain; }
        .wa-conversations::-webkit-scrollbar,.wa-transcript::-webkit-scrollbar,.wa-details::-webkit-scrollbar { display:none; }
        .wa-list-footer { padding:8px 16px calc(8px + env(safe-area-inset-bottom,0px)); font-size:11px; }
        .wa-back-button { display:inline-flex; }
        .wa-chat-header { padding:8px 8px; gap:8px; min-height:64px; }
        .wa-chat-header .wa-avatar { width:36px; height:36px; }
        .wa-chat-person h2 { font-size:15px; }
        .wa-chat-person>span { font-size:12px; }
        .wa-handoff { padding:8px 12px; gap:10px; min-height:56px; }
        .wa-handoff span { font-size:12px; }
        .wa-handoff small { font-size:11px; }
        .wa-handoff>div>svg { display:none; }
        .wa-claim { padding:10px 12px; font-size:12px; min-height:44px; }
        .wa-handoff .wa-text-action { font-size:12px; white-space:normal; max-width:125px; min-height:44px; display:flex; align-items:center; justify-content:flex-end; text-align:right; }
        .wa-transcript { padding:16px 12px; }
        .wa-bubble { max-width:88%; padding:10px 12px 7px; border-radius:10px; }
        .is-outbound .wa-bubble { border-radius:10px; }
        .wa-bubble p { font-size:14px; }
        .wa-composer { padding:4px 12px calc(8px + env(safe-area-inset-bottom,0px)); }
        .wa-compose-form { align-items:center; gap:8px; padding:6px 6px 6px 12px; border-radius:10px; }
        .wa-compose-form textarea { font-size:16px; line-height:1.5; padding:2px 0; height:var(--wa-input-height,28px); max-height:120px; }
        .wa-composer-tools { margin-bottom:2px; align-items:center; }
        .wa-composer-tools .wa-link-button { min-height:44px; font-size:12px; }
        .wa-composer.is-locked .wa-composer-tools,.wa-composer.is-locked .wa-compose-form,.wa-composer.is-locked .wa-compose-hint { display:none; }
        .wa-composer.is-locked .wa-composer-tools:has(.wa-complete) { display:flex; justify-content:flex-end; }
        .wa-composer.is-locked .wa-quick-replies { display:none; }
        .wa-composer-lock { display:flex; gap:8px; align-items:center; color:var(--wa-muted); font-size:12px; min-height:40px; padding:8px 0; }
        .wa-composer-lock svg { width:16px; height:16px; }
        .wa-replies-menu { bottom:44px; width:min(290px,calc(100vw - 24px)); }
        .wa-replies-menu button { min-height:44px; }
        .wa-keyboard-hint { display:none; }
        .wa-compose-hint { justify-content:flex-end; padding-top:4px; }
        .wa-send-button { width:44px; height:44px; border-radius:8px; }
        .wa-details { width:100%; box-shadow:none; border-left:0; padding-bottom:env(safe-area-inset-bottom,0px); }
        .wa-details-heading { position:sticky; top:0; background:var(--wa-bg); z-index:1; padding:8px 12px 8px 18px; min-height:60px; }
        .wa-details-heading .wa-icon-button { width:44px; height:44px; }
        .wa-contact-actions .wa-label-action { min-height:44px; }
        .wa-order-actions>a,.wa-load-earlier { min-height:44px; }
        .wa-order-actions>button { width:44px; height:44px; display:inline-flex; align-items:center; justify-content:center; }
        .wa-welcome { padding:24px; }
        .wa-new-message-jump { min-height:44px; white-space:nowrap; }
        .wa-modal-form input { font-size:16px; }
        .wa .fi-modal .fi-btn { min-height:44px; }
        body:has(.wa-keyboard-open) .fi-topbar { display:none; }
        .wa-keyboard-open .wa-topline { display:none; }
        .wa-keyboard-open .wa-handoff small { display:none; }
        .wa-keyboard-open .wa-composer-tools { display:none; }
        .wa-keyboard-open .wa-handoff { min-height:44px; padding-top:2px; padding-bottom:2px; }
    }
    @media (max-width:1023px) and (pointer:coarse) and (max-height:500px) {
        body:has(.wa-has-chat) .fi-topbar { display:none; }
        .wa-has-chat .wa-topline { display:none; }
        .wa-has-chat .wa-chat-header { min-height:56px; padding-top:6px; padding-bottom:6px; }
        .wa-has-chat .wa-handoff small { display:none; }
        .wa-has-chat .wa-handoff { min-height:44px; padding-top:2px; padding-bottom:2px; }
    }
    .wa-has-chat .wa-handoff small.wa-countdown { display:block; }
    @media (max-width:767px), (max-width:1023px) and (pointer:coarse) {
        .wa-extend { min-height:44px; }
        .wa-keyboard-open .wa-clock-warning { display:none; }
        .wa-keyboard-open .wa-handoff-actions { display:none; }
        .wa-keyboard-open .wa-handoff-alert { display:none; }
    }
    @media (min-width:768px) and (hover:hover) and (pointer:fine) {
        .wa-icon-button:hover { background:var(--wa-soft); color:var(--wa-text); }
        .wa-filter:not(.is-active):hover,.wa-conversation:not(.is-selected):hover,.wa-replies-menu button:hover,.wa-label-action:hover,.wa-order-actions>button:hover { background:var(--wa-soft); }
        .wa-extend:hover { background:var(--wa-bg); }
        .wa-claim:hover,.wa-send-button:hover,.wa-primary:hover { background:#076d4e; }
        .wa-text-action:hover,.wa-order-actions>a:hover { text-decoration:underline; }
        .wa-link-button:hover { color:var(--wa-green); }
    }
    @media (prefers-reduced-motion:reduce) { .wa-spin { animation:none; } }
    /* Device dialog: one clear status, with recovery and logout as separate actions. */
    .wa-device-window { max-width:480px; max-height:calc(100dvh - 32px); overflow:hidden; background:var(--wa-bg); color:var(--wa-text); border-radius:12px; }
    .wa-device-window .fi-modal-header { padding:24px 24px 0; }
    .wa-device-window .fi-modal-content { padding:22px 24px 24px; gap:0; overflow-y:auto; }
    .wa-device-window .fi-modal-footer { padding:16px 24px; border-top:1px solid var(--wa-line); }
    .wa-device-header { display:flex; align-items:flex-start; justify-content:space-between; gap:16px; width:100%; }
    .wa-device-header h2 { font-size:18px; line-height:1.4; font-weight:600; letter-spacing:-.2px; }
    .wa-device-header p { font-size:13px; line-height:1.5; font-weight:400; color:var(--wa-muted); margin-top:5px; }
    .wa-device-close { flex-shrink:0; display:flex; align-items:center; justify-content:center; width:36px; height:36px; margin:-4px -6px 0 0; border-radius:7px; color:var(--wa-muted); }
    .wa-device-close svg { width:20px; height:20px; }
    .wa-device-close:hover { background:var(--wa-soft); color:var(--wa-text); }
    .wa-device-window button:focus-visible { outline:2px solid var(--wa-green); outline-offset:3px; }
    .wa-device-window button:disabled { cursor:wait; opacity:.55; }
    .wa-device-window .wa-connection-content { text-align:left; padding:0; }
    .wa-device-window .wa-connection-content h3 { font-size:17px; font-weight:600; line-height:1.4; margin:0; }
    .wa-device-window .wa-connection-content p { font-size:13px; font-weight:400; line-height:1.65; color:var(--wa-muted); margin:0; }
    .wa-device-window .wa-device-summary { display:grid; grid-template-columns:40px minmax(0,1fr) auto; align-items:center; gap:0 12px; padding:16px; background:var(--wa-soft); border:1px solid var(--wa-line); border-radius:9px; }
    .wa-device-account-icon { display:flex; align-items:center; justify-content:center; width:40px; height:44px; color:var(--wa-green); }
    .wa-device-account-icon svg { width:25px; height:25px; }
    .wa-device-label { display:block; font-size:12px; line-height:1.5; color:var(--wa-muted); margin-bottom:2px; }
    .wa-device-window .wa-device-account h3 { font-size:18px; font-variant-numeric:tabular-nums; letter-spacing:-.2px; overflow-wrap:anywhere; }
    .wa-device-status { display:inline-flex; align-items:center; gap:6px; align-self:start; padding:4px 7px; margin-top:4px; border-radius:5px; color:var(--wa-green); background:var(--wa-green-soft); font-size:11px; line-height:1.4; font-weight:500; white-space:nowrap; }
    .wa-device-status>span { width:5px; height:5px; border-radius:50%; background:currentColor; }
    .wa-device-window .wa-device-summary>p { grid-column:2 / -1; margin-top:6px; font-size:12px; }
    .wa-device-actions { margin-top:12px; }
    .wa-device-action { display:grid; grid-template-columns:20px minmax(0,1fr) auto; gap:12px; align-items:center; padding:18px 0; }
    .wa-device-action + .wa-device-action { border-top:1px solid var(--wa-line); }
    .wa-device-action:last-child { padding-bottom:0; }
    .wa-device-action-icon { width:19px; height:19px; align-self:start; margin-top:2px; color:var(--wa-muted); }
    .wa-device-action h4 { font-size:13px; line-height:1.5; font-weight:600; margin:0 0 3px; }
    .wa-device-action p { font-size:12px; line-height:1.6; }
    .wa-device-button { display:inline-flex; align-items:center; justify-content:center; flex-shrink:0; min-height:38px; padding:8px 13px; border:1px solid transparent; border-radius:7px; font-size:13px; line-height:1.5; font-weight:600; white-space:nowrap; transition:background-color .15s,border-color .15s; }
    .wa-device-button.is-secondary { border-color:var(--wa-line); background:var(--wa-bg); color:var(--wa-text); }
    .wa-device-button.is-secondary:hover { background:var(--wa-soft); border-color:var(--wa-focus); }
    .wa-device-button.is-primary { background:#087e5a; color:#fff; }
    .wa-device-button.is-primary:hover { background:#06694b; }
    .wa-device-button.is-danger-outline { border-color:var(--wa-line); color:var(--wa-danger); background:var(--wa-bg); }
    .wa-device-button.is-danger-outline:hover { border-color:var(--wa-danger); background:var(--wa-soft); }
    .wa-device-button.is-danger { background:#c53030; color:#fff; }
    .wa-device-button.is-danger:hover { background:#a42626; }
    .wa-device-footer { display:flex; justify-content:flex-end; align-items:center; gap:10px; width:100%; }
    .wa-device-auto-note { margin-right:auto; font-size:11px; font-weight:400; color:var(--wa-muted); }
    .wa-device-cancel { margin-right:auto; padding:8px 0; min-height:38px; font-size:12px; font-weight:500; color:var(--wa-muted); }
    .wa-device-cancel:hover { color:var(--wa-text); text-decoration:underline; text-underline-offset:3px; }
    .wa-device-state-icon { display:flex; justify-content:center; align-items:center; width:42px; height:42px; border-radius:9px; color:var(--wa-muted); background:var(--wa-soft); margin-bottom:16px; }
    .wa-device-state-icon svg { width:22px; height:22px; }
    .wa-device-state-icon.is-progress { color:var(--wa-green); background:var(--wa-green-soft); }
    .wa-device-state-icon.is-danger { color:var(--wa-danger); background:var(--wa-soft); }
    .wa-device-window .wa-connection-content .wa-device-description { margin-top:8px; }
    .wa-device-window .wa-connection-content .wa-device-confirm-number { margin-top:5px; font-size:15px; font-variant-numeric:tabular-nums; color:var(--wa-text); }
    .wa-device-retained { display:flex; align-items:flex-start; gap:8px; margin-top:18px; font-size:12px; color:var(--wa-muted); line-height:1.6; }
    .wa-device-retained svg { width:16px; height:16px; flex-shrink:0; margin-top:1px; }
    .wa-device-qr-frame { width:244px; max-width:100%; padding:11px; margin:20px auto; border:1px solid var(--wa-line); border-radius:10px; background:#fff; }
    .wa-device-window .wa-qr { display:block; width:220px; max-width:100%; height:auto; margin:0 auto; border:0; }
    .wa-device-window .wa-connection-content .wa-device-steps { display:grid; gap:10px; margin:0; padding:0; list-style:none; counter-reset:device-step; }
    .wa-device-steps li { display:flex; align-items:flex-start; gap:10px; font-size:12px; color:var(--wa-text); line-height:1.7; counter-increment:device-step; }
    .wa-device-steps li::before { content:counter(device-step); display:flex; align-items:center; justify-content:center; flex-shrink:0; width:21px; height:21px; border-radius:50%; background:var(--wa-soft); border:1px solid var(--wa-line); color:var(--wa-muted); font-size:11px; }
    .wa-device-steps strong { font-weight:500; }
    .wa-device-window .wa-connection-content .wa-device-qr-note { margin-top:16px; font-size:11px; }
    .wa-device-error { display:flex; align-items:flex-start; gap:9px; margin-top:18px; padding:12px; border:1px solid var(--wa-danger); border-radius:7px; }
    .wa-device-error>svg { width:17px; height:17px; flex-shrink:0; margin-top:2px; color:var(--wa-danger); }
    .wa-device-window .wa-device-error>p { color:var(--wa-danger); font-size:12px; }
    @media (max-width:479px) {
        .wa-device-window .fi-modal-header { padding:20px 20px 0; }
        .wa-device-window .fi-modal-content { padding:20px; }
        .wa-device-window .fi-modal-footer { padding:14px 20px; }
        .wa-device-header h2 { font-size:17px; }
        .wa-device-window .wa-device-summary { grid-template-columns:30px minmax(0,1fr); padding:14px; gap:0 10px; }
        .wa-device-account-icon { width:30px; grid-row:1 / 3; align-self:start; }
        .wa-device-window .wa-device-account h3 { font-size:18px; }
        .wa-device-status { grid-column:2; justify-self:start; margin-top:8px; }
        .wa-device-window .wa-device-summary>p { grid-column:1 / -1; margin-top:12px; }
        .wa-device-action { grid-template-columns:minmax(0,1fr) auto; gap:12px; }
        .wa-device-action-icon { display:none; }
        .wa-device-button { min-height:40px; padding:8px 12px; }
        .wa-device-auto-note { max-width:150px; line-height:1.5; }
        .wa-device-close { width:40px; height:40px; margin-top:-6px; }
    }
    .wa-device-window { max-width:580px; border:1px solid var(--wa-line); border-radius:16px; box-shadow:0 18px 60px #0002; }
    .wa-device-window:has(.wa-device-pairing) { max-width:740px; }
    .wa-device-window .fi-modal-header { padding:24px 26px 20px; border-bottom:1px solid var(--wa-line); }
    .wa-device-window .fi-modal-content { padding:24px 26px; }
    .wa-device-window .fi-modal-footer { padding:16px 26px; background:var(--wa-soft); }
    .wa-device-title { display:flex; align-items:center; gap:12px; }
    .wa-device-brand-icon { display:flex; align-items:center; justify-content:center; width:40px; height:44px; background:var(--wa-green-soft); border-radius:10px; color:var(--wa-green); }
    .wa-device-brand-icon svg { width:23px; height:23px; }
    .wa-device-header p { font-size:12px; margin-top:3px; }
    .wa-device-window .wa-device-summary { background:var(--wa-bg); padding:0 0 22px; border:0; border-bottom:1px solid var(--wa-line); border-radius:0; }
    .wa-device-account-icon { width:40px; height:40px; border-radius:50%; background:var(--wa-soft); }
    .wa-device-window .wa-device-summary>p { margin-top:3px; }
    .wa-device-status { border-radius:14px; padding:5px 10px; align-self:center; margin:0; }
    .wa-linked-device { display:flex; align-items:center; gap:12px; padding:18px 0 8px; }
    .wa-linked-device>span { display:flex; align-items:center; justify-content:center; width:40px; height:40px; border-radius:8px; border:1px solid var(--wa-line); color:var(--wa-muted); }
    .wa-linked-device>div { flex:1; }
    .wa-linked-device h4 { font-size:13px; font-weight:600; }
    .wa-device-window .wa-linked-device p { font-size:12px; margin-top:2px; }
    .wa-linked-device>svg { width:18px; height:18px; color:var(--wa-green); }
    .wa-device-actions { margin-top:6px; }
    .wa-device-action { padding:16px 0; }
    .wa-device-button { min-height:40px; font-weight:500; border-radius:8px; }
    .wa-device-auto-note { display:flex; align-items:center; gap:6px; }
    .wa-device-auto-note svg { width:14px; height:14px; }
    .wa-device-pairing { display:grid; grid-template-columns:minmax(0,1fr) 232px; align-items:center; gap:28px; }
    .wa-device-window .wa-pairing-instructions h3 { font-size:22px; letter-spacing:-.3px; font-weight:500; }
    .wa-device-window .wa-pairing-instructions .wa-device-steps { margin-top:24px; gap:16px; }
    .wa-device-steps li { font-size:13px; }
    .wa-device-steps li::before { background:var(--wa-bg); width:24px; height:24px; border-color:var(--wa-muted); color:var(--wa-text); }
    .wa-pairing-code { text-align:center; }
    .wa-device-qr-frame { width:232px; margin:0; border-radius:10px; padding:10px; }
    .wa-pairing-code>span { display:block; color:var(--wa-muted); font-size:11px; margin-top:10px; }
    .wa-device-qr-note { display:flex; gap:6px; align-items:center; }
    .wa-device-qr-note svg { width:13px; height:13px; }
    @media (max-width:639px) {
        .wa-device-window .fi-modal-header { padding:20px 18px 16px; }
        .wa-device-window .fi-modal-content { padding:20px 18px; }
        .wa-device-window .fi-modal-footer { padding:14px 18px; }
        .wa-device-title { gap:10px; }
        .wa-device-brand-icon { width:32px; height:36px; }
        .wa-device-header h2 { font-size:16px; }
        .wa-device-header p { max-width:210px; }
        .wa-device-pairing { grid-template-columns:1fr; gap:20px; }
        .wa-device-window .wa-pairing-instructions h3 { font-size:19px; }
        .wa-device-window .wa-pairing-instructions .wa-device-steps { margin-top:18px; gap:12px; }
        .wa-pairing-code { justify-self:center; }
        .wa-device-qr-frame { width:210px; }
        .wa-device-button,.wa-device-close { min-height:44px; }
        .wa-device-window .wa-device-summary { padding-bottom:18px; }
    }
    /* Conversation surfaces and controls match the compact rhythm of WhatsApp Web. */
    .wa-workspace { border-radius:10px; }
    .wa-list-heading { padding:16px 18px 12px; }
    .wa-search { border-radius:8px; }
    .wa-filters { display:flex; flex-wrap:wrap; gap:6px; padding:12px 16px; }
    .wa-filter { min-height:30px; border:1px solid var(--wa-line); border-radius:18px; padding:5px 10px; font-size:11px; white-space:nowrap; }
    .wa-filter.is-active { border-color:transparent; }
    .wa-conversation { align-items:center; padding:14px 16px; }
    .wa-conversation.is-selected::before { width:2px; }
    .wa-avatar { width:44px; height:44px; overflow:hidden; position:relative; }
    .wa-avatar-fallback { display:flex; width:100%; height:100%; align-items:center; justify-content:center; }
    .wa-avatar img { position:absolute; inset:0; width:100%; height:100%; object-fit:cover; opacity:0; transition:opacity 160ms; }
    .wa-avatar img.is-loaded { opacity:1; }
    .wa-avatar-large { width:88px; height:88px; font-size:30px; }
    .wa-avatar-large svg { width:34px; height:34px; }
    .wa-chat-header { padding:10px 18px; }
    .wa-chat-header .wa-avatar { width:38px; height:38px; }
    .wa-transcript { background:#efece6; }
    .dark .wa-transcript { background:#171c1b; }
    .wa-day span { border:0; box-shadow:0 1px 2px #0000000a; }
    .wa-bubble { box-shadow:0 1px 1px #00000008; border-color:transparent; }
    .wa-message-row { margin-bottom:9px; }
    .wa-bubble p { line-height:1.55; }
    .wa-composer { padding:8px 12px; background:var(--wa-soft); }
    .wa-composer-tools { justify-content:flex-end; margin-bottom:4px; }
    .wa-composer-tools .wa-link-button { min-height:20px; font-size:11px; }
    .wa-compose-form { position:relative; align-items:center; gap:4px; padding:4px 6px; min-height:48px; border:1px solid transparent; border-radius:26px; background:var(--wa-bg); }
    .wa-compose-form:focus-within { border-color:var(--wa-line); box-shadow:none; }
    .wa-compose-form textarea { padding:2px 6px; height:24px; min-height:24px; max-height:120px; line-height:20px; font-size:14px; flex:1; }
    .wa-compose-form textarea:focus-visible { outline:none; }
    .wa-compose-form .wa-icon-button { border-radius:50%; width:36px; height:36px; color:var(--wa-muted); }
    .wa-compose-form .wa-attach-button svg { width:24px; height:24px; }
    .wa-send-button { width:36px; height:36px; border-radius:50%; }
    .wa-composer.is-locked .wa-composer-lock { display:none; }
    .wa-composer.is-locked .wa-compose-form { display:flex; }
    .wa-composer.is-locked .wa-quick-replies { display:block; }
    .wa-compose-hint { padding:5px 6px 0; }
    .wa-attach-control { position:relative; flex-shrink:0; }
    .wa-attachment-menu { position:absolute; bottom:48px; left:0; width:292px; max-width:calc(100vw - 32px); border:1px solid var(--wa-line); border-radius:14px; padding:7px; background:var(--wa-bg); box-shadow:0 4px 24px #00000018; z-index:30; transform-origin:bottom left; }
    .wa-attachment-menu button { display:flex; align-items:center; gap:12px; width:100%; padding:12px 10px; text-align:left; border-radius:8px; font-size:13px; }
    .wa-attachment-menu button>span:not(.wa-menu-hd) { flex:1; }
    .wa-attachment-menu small { display:block; color:var(--wa-muted); font-size:11px; font-weight:400; margin-top:2px; }
    .wa-attachment-menu svg { width:22px; height:22px; }
    .wa-attachment-menu .is-document { color:#8662df; }
    .wa-attachment-menu .is-gallery { color:#3388da; }
    .wa-attachment-menu .is-audio { color:#dc7840; }
    .wa-menu-hd,.wa-original-quality>span { border:1px solid currentColor; padding:0 3px; font-size:9px; font-weight:600; border-radius:3px; color:var(--wa-muted); }
    .wa-file-input { display:none; }
    .wa-attachment-preview { position:relative; display:flex; gap:12px; align-items:center; border:1px solid var(--wa-line); border-radius:10px; padding:12px 48px 12px 12px; margin-bottom:8px; background:var(--wa-bg); flex-wrap:wrap; }
    .wa-preview-close { position:absolute; right:7px; top:7px; }
    .wa-preview-visual { min-width:0; max-width:100%; }
    .wa-preview-visual img,.wa-preview-visual video { display:block; max-width:220px; max-height:160px; width:auto; border-radius:6px; object-fit:contain; }
    .wa-preview-visual audio { width:260px; max-width:100%; height:40px; }
    .wa-preview-document { display:flex; align-items:center; justify-content:center; width:48px; height:56px; background:var(--wa-soft); border-radius:6px; color:#8662df; }
    .wa-preview-document svg { width:28px; height:28px; }
    .wa-preview-info { display:flex; flex-direction:column; gap:3px; min-width:0; flex:1; }
    .wa-preview-info strong { font-size:13px; font-weight:500; overflow-wrap:anywhere; }
    .wa-preview-info>span { color:var(--wa-muted); font-size:11px; }
    .wa-original-quality { display:flex; align-items:center; gap:6px; }
    .wa-upload-progress { display:flex; flex-direction:column; gap:4px; width:100%; font-size:11px; color:var(--wa-muted); }
    .wa-upload-progress progress { height:4px; width:100%; accent-color:var(--wa-green); }
    .wa-recording-controls { display:flex; flex:1; align-items:center; gap:10px; min-width:0; }
    .wa-recording-controls time { font-size:13px; font-variant-numeric:tabular-nums; }
    .wa-record-dot { width:8px; height:8px; border-radius:50%; background:#d94a4a; flex-shrink:0; animation:wa-record-pulse 1.4s ease-in-out infinite; }
    .wa-record-label { color:var(--wa-muted); font-size:12px; flex:1; }
    .wa-stop-recording { margin-left:auto; }
    .wa-recording-controls .wa-stop-recording { color:var(--wa-danger); }
    .wa-photo-button { position:relative; display:block; max-width:100%; text-align:left; }
    .wa-message-image,.wa-message-video { display:block; max-width:100%; width:340px; max-height:380px; object-fit:contain; border-radius:6px; }
    .wa-message-image.is-sticker { width:140px; height:140px; object-fit:contain; }
    .wa-message-video { background:#111; }
    .wa-hd-badge { position:absolute; bottom:8px; left:8px; background:#0008; color:#fff; border:1px solid #fff9; padding:1px 4px; border-radius:3px; font-size:10px; font-weight:600; }
    .wa-media-download { display:flex; gap:6px; align-items:center; font-size:12px; color:var(--wa-green); padding:6px 0; }
    .wa-media-download svg { width:15px; height:15px; }
    .wa-media-viewer img { display:block; max-width:100%; max-height:70dvh; margin:auto; object-fit:contain; }
    .wa-document { display:flex; align-items:center; gap:12px; padding:10px; border-radius:7px; background:var(--wa-soft); min-width:200px; max-width:340px; }
    .wa-document>span:nth-child(2) { flex:1; min-width:0; }
    .wa-document strong { display:block; font-size:13px; font-weight:500; overflow-wrap:anywhere; }
    .wa-document small { display:block; font-size:11px; color:var(--wa-muted); margin-top:4px; }
    .wa-document-icon { color:#8662df; }
    .wa-document-icon svg { width:28px; height:28px; }
    .wa-document>svg { color:var(--wa-muted); width:17px; height:17px; }
    .wa-media-pending { display:flex; gap:8px; align-items:center; font-size:13px; color:var(--wa-muted); padding:6px 0; }
    .wa-media-pending small { display:block; font-size:11px; overflow-wrap:anywhere; }
    .wa-media-note { font-size:12px!important; color:var(--wa-muted); }
    .wa-audio { display:flex; gap:10px; align-items:center; width:280px; max-width:100%; padding:5px 0; flex-wrap:wrap; }
    .wa-audio audio { display:none; }
    .wa-audio-play { width:32px; height:36px; display:flex; align-items:center; justify-content:center; color:var(--wa-muted); }
    .wa-audio-play svg { width:19px; height:19px; }
    .wa-audio-main { flex:1; min-width:0; }
    .wa-audio-label { font-size:11px; color:var(--wa-muted); }
    .wa-audio-track { position:relative; height:28px; display:flex; align-items:center; }
    .wa-audio-track input { position:relative; width:100%; height:26px; background:transparent; padding:0; margin:0; accent-color:var(--wa-green); cursor:pointer; }
    .wa-waveform { position:absolute; inset:0; display:flex; gap:2px; align-items:center; justify-content:space-between; pointer-events:none; }
    .wa-waveform span { flex:1; max-width:3px; border-radius:1px; background:var(--wa-muted); opacity:.4; }
    .wa-waveform .is-played { background:var(--wa-green); opacity:1; }
    .wa-audio-track:has(.wa-waveform) input { opacity:.5; }
    .wa-audio-time { display:block; font-size:10px; font-variant-numeric:tabular-nums; color:var(--wa-muted); }
    .wa-audio-speed { font-size:11px; font-weight:500; padding:4px 7px; border:1px solid var(--wa-line); border-radius:12px; color:var(--wa-muted); }
    .wa-audio .wa-error { width:100%; }
    .wa-slide-enter { transition:transform 220ms cubic-bezier(.2,.7,.2,1),opacity 220ms; }
    .wa-slide-leave { transition:transform 170ms ease,opacity 170ms; }
    .wa-slide-hidden { transform:translateX(24px); opacity:0; }
    .wa-slide-visible { transform:translateX(0); opacity:1; }
    .wa button,.wa a { transition:background-color 140ms,color 140ms,border-color 140ms; }
    @keyframes wa-record-pulse { 50% { opacity:.35; } }
    @media (hover:hover) { .wa-attachment-menu button:hover { background:var(--wa-soft); } }
    @media (max-width:767px), (max-width:1023px) and (pointer:coarse) {
        .wa-filters { padding:10px 16px; gap:6px; }
        .wa-filter { min-height:36px; padding:6px 12px; font-size:12px; }
        .wa-handoff { flex-wrap:nowrap; }
        .wa-handoff-toggle { display:flex; align-items:center; gap:6px; font-size:11px; color:var(--wa-muted); min-height:44px; padding:4px 8px; border:1px solid var(--wa-line); border-radius:6px; white-space:nowrap; }
        .wa-handoff-toggle svg { width:12px; height:12px; }
        .wa-handoff .wa-handoff-actions { position:absolute; top:calc(100% + 6px); right:0; flex-direction:column; align-items:stretch; gap:2px; width:230px; max-width:calc(100vw - 24px); padding:6px; border:1px solid var(--wa-line); border-radius:10px; box-shadow:0 4px 20px #0002; background:var(--wa-bg); z-index:35; }
        .wa-handoff-actions .wa-extend,.wa-handoff-actions .wa-text-action { max-width:none; min-height:44px; width:100%; justify-content:flex-start; text-align:left; border:0; padding:10px; white-space:nowrap; }
        .wa-handoff-actions button:hover { background:var(--wa-soft); border-radius:6px; }
        .wa-composer { padding:6px 8px calc(6px + env(safe-area-inset-bottom,0px)); }
        .wa-composer-tools .wa-link-button { min-height:28px; }
        .wa-compose-form { min-height:52px; gap:0; padding:3px 4px; }
        .wa-compose-form textarea { font-size:16px; line-height:24px; padding:0 4px; }
        .wa-compose-form .wa-icon-button,.wa-send-button { width:42px; height:44px; min-width:42px; min-height:44px; }
        .wa-composer.is-locked .wa-compose-form { display:flex; }
        .wa-composer.is-locked .wa-quick-replies { display:none; }
        .wa-composer.is-locked .wa-composer-lock { display:none; }
        .wa-attachment-menu { left:0; bottom:54px; }
        .wa-replies-menu { left:-44px; bottom:54px; }
        .wa-attachment-menu button { min-height:52px; }
        .wa-attachment-preview { padding:10px 42px 10px 10px; gap:8px; }
        .wa-preview-visual img,.wa-preview-visual video { max-height:130px; max-width:170px; }
        .wa-preview-visual audio { width:230px; }
        .wa-message-image,.wa-message-video { width:280px; max-height:300px; }
        .wa-record-label { font-size:11px; }
        .wa-document { min-width:0; }
        .wa-audio { width:245px; }
        .wa-audio-play,.wa-audio-speed { min-height:44px; }
        .wa-audio-track input { height:36px; }
    }
    @media (prefers-reduced-motion:reduce) {
        .wa *, .wa *::before,.wa *::after { animation-duration:.01ms!important; animation-iteration-count:1!important; transition-duration:.01ms!important; }
    }
</style>
@include('filament.pages.whatsapp-interactions-styles')
@include('filament.pages.whatsapp-web-polish')
